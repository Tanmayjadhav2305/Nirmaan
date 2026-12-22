<?php

namespace App\Http\Controllers;

use App\Models\DeliveryAttachment;
use App\Models\ProjectExpense;
use App\Models\ProjectExpenseAttachment;
use App\Models\Role;
use App\Models\SupplierBill;
use App\Models\SupplierBillDocument;
use App\Models\User;
use App\Support\Listing;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One register of everything the project spent: approved supplier bills and verified
 * additional site expenses side by side, across any of the caller's projects.
 * Read-only; accounts and the owner only.
 */
class ExpenseRegisterController extends Controller
{
    private const EXPORT_CHUNK = 500;

    public function index(Request $request): JsonResponse
    {
        [$user, $projects, $projectIds] = $this->scope($request);
        $filters = $this->filters($request);
        $filtered = $this->applyFilters($this->register($projectIds), $filters);

        $totals = (clone $filtered)->selectRaw(
            "COUNT(*) as row_count,
             COALESCE(SUM(r.claimed_amount), 0) as claimed,
             COALESCE(SUM(CASE WHEN r.status = 'counted' THEN r.counted_amount ELSE 0 END), 0) as counted,
             COALESCE(SUM(CASE WHEN r.status = 'counted' AND r.kind IN ('bill', 'delivery') THEN r.counted_amount ELSE 0 END), 0) as bills,
             COALESCE(SUM(CASE WHEN r.status = 'counted' AND r.kind = 'expense' THEN r.counted_amount ELSE 0 END), 0) as additional,
             COALESCE(SUM(CASE WHEN r.status = 'waiting' THEN r.claimed_amount ELSE 0 END), 0) as waiting"
        )->first();

        $byProject = (clone $filtered)
            ->where('r.status', 'counted')
            ->select('r.project_id')
            ->selectRaw("COALESCE(SUM(CASE WHEN r.kind IN ('bill', 'delivery') THEN r.counted_amount ELSE 0 END), 0) as bills")
            ->selectRaw("COALESCE(SUM(CASE WHEN r.kind = 'expense' THEN r.counted_amount ELSE 0 END), 0) as additional")
            ->groupBy('r.project_id')
            ->get()
            ->keyBy('project_id');

        $byCategory = (clone $filtered)
            ->where('r.status', 'counted')
            ->select('r.category')
            ->selectRaw('COALESCE(SUM(r.counted_amount), 0) as amount')
            ->groupBy('r.category')
            ->orderByDesc('amount')
            ->limit(20)
            ->get();

        $page = $this->listQuery($filtered)->paginate(Listing::perPage($request, 25, 100));
        $rows = $this->present(collect($page->items()));

        return response()->json([
            'data' => $rows,
            'meta' => Listing::meta($page),
            'totals' => [
                'rows' => (int) $totals->row_count,
                'claimed' => round((float) $totals->claimed, 2),
                'counted' => round((float) $totals->counted, 2),
                'bills' => round((float) $totals->bills, 2),
                'additional' => round((float) $totals->additional, 2),
                'waiting' => round((float) $totals->waiting, 2),
            ],
            'by_project' => $projects
                ->filter(fn ($p) => in_array($p->id, $projectIds, true) && $byProject->has($p->id))
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'bills' => round((float) $byProject[$p->id]->bills, 2),
                    'additional' => round((float) $byProject[$p->id]->additional, 2),
                    'total' => round((float) $byProject[$p->id]->bills + (float) $byProject[$p->id]->additional, 2),
                ])
                ->sortByDesc('total')
                ->values(),
            'by_category' => $byCategory->map(fn ($c) => [
                'name' => $c->category,
                'amount' => round((float) $c->amount, 2),
            ])->values(),
            'filters' => [
                'projects' => $projects->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'code' => $p->code])->values(),
                'categories' => $this->categoryNames($projectIds),
                'suppliers' => DB::table('suppliers')->orderBy('name')->get(['id', 'name']),
                'people' => $this->people($projectIds),
            ],
        ]);
    }

    /** CSV of exactly what the filters show, every row (not just the current page). */
    public function export(Request $request): StreamedResponse
    {
        [, $projects, $projectIds] = $this->scope($request);
        $filters = $this->filters($request);
        $filtered = $this->applyFilters($this->register($projectIds), $filters);
        $names = $projects->pluck('name', 'id');

        $totals = (clone $filtered)->selectRaw(
            "COALESCE(SUM(CASE WHEN r.status = 'counted' AND r.kind IN ('bill', 'delivery') THEN r.counted_amount ELSE 0 END), 0) as bills,
             COALESCE(SUM(CASE WHEN r.status = 'counted' AND r.kind = 'expense' THEN r.counted_amount ELSE 0 END), 0) as additional"
        )->first();

        $file = 'expense-register-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($filtered, $names, $totals) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel opens UTF-8 (₹, names) correctly with a BOM.

            fputcsv($out, [
                'Project', 'Type', 'Reference', 'Date', 'Title', 'Supplier / paid to', 'Category', 'Status',
                'Claimed amount', 'Counted amount', 'Added by', 'Added by role', 'Verified by', 'Verified on', 'Receipts',
            ]);

            $page = 1;
            do {
                $rows = $this->present($this->listQuery(clone $filtered)->forPage($page, self::EXPORT_CHUNK)->get());
                foreach ($rows as $row) {
                    fputcsv($out, array_map([$this, 'safeCell'], [
                        $names[$row['project']['id']] ?? '',
                        match ($row['kind']) {
                            'bill' => 'Supplier bill',
                            'delivery' => 'Billed delivery',
                            default => 'Additional expense',
                        },
                        $row['reference'],
                        $row['date'],
                        $row['title'],
                        $row['party'],
                        $row['category'],
                        $row['status_label'],
                        number_format((float) $row['claimed_amount'], 2, '.', ''),
                        $row['counted_amount'] === null ? '' : number_format((float) $row['counted_amount'], 2, '.', ''),
                        $row['added_by']['name'],
                        $row['added_by']['role_label'],
                        $row['verified_by'],
                        $row['verified_at'] ? substr($row['verified_at'], 0, 10) : '',
                        implode(' ', array_map(fn ($r) => $this->absolute($r), $row['receipts'])),
                    ]));
                }
                $page++;
            } while ($rows->count() === self::EXPORT_CHUNK);

            fputcsv($out, []);
            fputcsv($out, ['Counted total: supplier bills', '', '', '', '', '', '', '', '', number_format((float) $totals->bills, 2, '.', '')]);
            fputcsv($out, ['Counted total: additional expenses', '', '', '', '', '', '', '', '', number_format((float) $totals->additional, 2, '.', '')]);
            fputcsv($out, ['Counted total', '', '', '', '', '', '', '', '', number_format((float) $totals->bills + (float) $totals->additional, 2, '.', '')]);
            fclose($out);
        }, $file, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array{0: User, 1: Collection, 2: list<int>} */
    private function scope(Request $request): array
    {
        $user = $request->user();
        if (! $user->hasRole(Role::MC, Role::KS)) {
            abort(response()->json(['message' => 'Only accounts and the owner can open the expense register.'], 403));
        }

        $projects = $user->projects()->orderBy('projects.name')->get(['projects.id', 'projects.name', 'projects.code']);
        $allowed = $projects->pluck('id')->map(fn ($id) => (int) $id)->all();

        $requested = collect(explode(',', (string) $request->query('project_ids', '')))
            ->map(fn ($id) => (int) trim($id))
            ->filter()
            ->all();

        // Asking for a project you are not on narrows to nothing rather than leaking it.
        $ids = $requested === [] ? $allowed : array_values(array_intersect($requested, $allowed));

        return [$user, $projects, $ids];
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return $request->validate([
            'kind' => ['nullable', Rule::in(['bill', 'expense', 'delivery'])],
            'status' => ['nullable', Rule::in(['counted', 'waiting', 'rejected', 'closed', 'all'])],
            'category' => ['nullable', 'string', 'max:80'],
            'supplier_id' => ['nullable', 'integer'],
            'added_by' => ['nullable', 'integer'],
            'added_by_role' => ['nullable', Rule::in(['gj', 'rm', 'ks'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /**
     * Supplier bills and site expenses in one shape. Waiting / rejected / withdrawn
     * items are included but carry no counted amount.
     */
    private function register(array $projectIds): Builder
    {
        $bills = DB::table('supplier_bills as sb')
            ->join('suppliers as s', 's.id', '=', 'sb.supplier_id')
            ->whereIn('sb.project_id', $projectIds)
            ->selectRaw("
                'bill' as kind, sb.id as id, sb.project_id as project_id, sb.bill_date as entry_date,
                sb.bill_no as reference, s.name as title, s.name as party, 'Supplier bills' as category,
                sb.supplier_id as supplier_id, CAST(NULL AS INTEGER) as category_id,
                sb.entered_by as added_by_id, sb.billed_amount as claimed_amount,
                CASE WHEN sb.status = 'approved' THEN COALESCE(sb.approved_amount, sb.billed_amount) ELSE NULL END as counted_amount,
                CASE sb.status WHEN 'approved' THEN 'counted' WHEN 'pending' THEN 'waiting' WHEN 'sent_back' THEN 'rejected' ELSE 'closed' END as status,
                sb.status as raw_status,
                COALESCE(sb.approved_by, sb.checked_by) as verified_by_id,
                COALESCE(sb.approved_at, sb.checked_at) as verified_at,
                sb.created_at as submitted_at
            ");

        $expenses = DB::table('project_expenses as pe')
            ->join('expense_categories as ec', 'ec.id', '=', 'pe.expense_category_id')
            ->whereIn('pe.project_id', $projectIds)
            ->selectRaw("
                'expense' as kind, pe.id as id, pe.project_id as project_id, pe.expense_date as entry_date,
                pe.number as reference, pe.title as title, pe.vendor_name as party, ec.name as category,
                CAST(NULL AS INTEGER) as supplier_id, pe.expense_category_id as category_id,
                pe.submitted_by as added_by_id, pe.amount as claimed_amount,
                CASE WHEN pe.status = 'approved' THEN COALESCE(pe.approved_amount, pe.amount) ELSE NULL END as counted_amount,
                CASE pe.status WHEN 'approved' THEN 'counted' WHEN 'pending' THEN 'waiting' WHEN 'rejected' THEN 'rejected' ELSE 'closed' END as status,
                pe.status as raw_status,
                pe.reviewed_by as verified_by_id, pe.reviewed_at as verified_at, pe.submitted_at as submitted_at
            ");

        // Ticked delivery lines become counted spend. Old bill-approved deliveries stay
        // on their supplier bill so amounts are not counted twice.
        $deliveries = DB::table('delivery_lines as dl')
            ->join('deliveries as d', 'd.id', '=', 'dl.delivery_id')
            ->join('materials as m', 'm.id', '=', 'dl.material_id')
            ->join('suppliers as s', 's.id', '=', 'd.supplier_id')
            ->whereIn('d.project_id', $projectIds)
            ->where('dl.status', 'billed')
            ->where('dl.billed_via', 'tick')
            ->whereNotNull('dl.amount')
            ->selectRaw("
                'delivery' as kind, dl.id as id, d.project_id as project_id, DATE(dl.billed_at) as entry_date,
                d.number as reference, m.name as title, s.name as party, m.name as category,
                d.supplier_id as supplier_id, CAST(NULL AS INTEGER) as category_id,
                d.logged_by as added_by_id, dl.amount as claimed_amount, dl.amount as counted_amount,
                'counted' as status, 'billed' as raw_status,
                dl.billed_by as verified_by_id, dl.billed_at as verified_at, d.created_at as submitted_at
            ");

        return DB::query()
            ->fromSub($bills->unionAll($expenses)->unionAll($deliveries), 'r')
            ->leftJoin('users as u', 'u.id', '=', 'r.added_by_id')
            ->leftJoin('roles as ro', 'ro.id', '=', 'u.role_id');
    }

    /** @param  array<string, mixed>  $f */
    private function applyFilters(Builder $query, array $f): Builder
    {
        // Default view is what actually counts as expense; "all" brings in the rest.
        $status = $f['status'] ?? 'counted';
        if ($status !== 'all') {
            $query->where('r.status', $status);
        }

        $query
            ->when($f['kind'] ?? null, fn ($q, $v) => $q->where('r.kind', $v))
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('r.category', $v))
            ->when($f['supplier_id'] ?? null, fn ($q, $v) => $q->where('r.supplier_id', $v))
            ->when($f['added_by'] ?? null, fn ($q, $v) => $q->where('r.added_by_id', $v))
            ->when($f['added_by_role'] ?? null, fn ($q, $v) => $q->where('ro.code', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('r.entry_date', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('r.entry_date', '<=', $v));

        if (! empty($f['q'])) {
            $like = '%'.addcslashes(trim($f['q']), '%_\\').'%';
            $query->where(function (Builder $q) use ($like) {
                $q->whereLike('r.reference', $like)
                    ->orWhereLike('r.title', $like)
                    ->orWhereLike('r.party', $like)
                    ->orWhereLike('u.name', $like);
            });
        }

        return $query;
    }

    private function listQuery(Builder $filtered): Builder
    {
        return $filtered
            ->leftJoin('users as v', 'v.id', '=', 'r.verified_by_id')
            ->select('r.*', 'u.name as added_by_name', 'ro.code as added_by_role', 'v.name as verified_by_name')
            ->orderByDesc('r.entry_date')
            ->orderByDesc('r.submitted_at')
            ->orderBy('r.kind')
            ->orderByDesc('r.id');
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function present(Collection $rows): Collection
    {
        $expenseIds = $rows->where('kind', 'expense')->pluck('id')->all();
        $receipts = $expenseIds === []
            ? collect()
            : ProjectExpenseAttachment::query()
                ->whereIn('project_expense_id', $expenseIds)
                ->orderBy('id')
                ->get()
                ->groupBy('project_expense_id');

        $billPhotos = $rows->where('kind', 'bill')->isEmpty()
            ? collect()
            : SupplierBillDocument::query()
                ->whereIn('supplier_bill_id', $rows->where('kind', 'bill')->pluck('id'))
                ->orderBy('id')
                ->get()
                ->groupBy('supplier_bill_id');

        $deliveryIds = $rows->where('kind', 'delivery')->isEmpty()
            ? []
            : DB::table('delivery_lines')->whereIn('id', $rows->where('kind', 'delivery')->pluck('id'))->pluck('delivery_id', 'id');

        $deliveryPhotos = $deliveryIds === [] || $deliveryIds->isEmpty()
            ? collect()
            : DeliveryAttachment::query()
                ->whereIn('delivery_id', $deliveryIds->values())
                ->orderBy('id')
                ->get()
                ->groupBy('delivery_id');

        return $rows->map(function ($row) use ($receipts, $billPhotos, $deliveryIds, $deliveryPhotos) {
            $urls = match ($row->kind) {
                'expense' => ($receipts[$row->id] ?? collect())->map(fn ($a) => $a->url)->filter()->values()->all(),
                'bill' => ($billPhotos[$row->id] ?? collect())->map(fn ($d) => $d->url)->filter()->values()->all(),
                default => ($deliveryPhotos[$deliveryIds[$row->id] ?? 0] ?? collect())->map(fn ($a) => $a->url)->filter()->values()->all(),
            };

            return [
                'kind' => $row->kind,
                'id' => (int) $row->id,
                'project' => ['id' => (int) $row->project_id],
                'date' => substr((string) $row->entry_date, 0, 10),
                'reference' => $row->reference,
                'title' => $row->title,
                'party' => $row->party,
                'category' => $row->category,
                'status' => $row->status,
                'status_label' => $this->statusLabel($row->kind, $row->raw_status),
                'claimed_amount' => round((float) $row->claimed_amount, 2),
                'counted_amount' => $row->counted_amount === null ? null : round((float) $row->counted_amount, 2),
                'added_by' => [
                    'id' => $row->added_by_id ? (int) $row->added_by_id : null,
                    'name' => $row->added_by_name,
                    'role' => $row->added_by_role,
                    'role_label' => $this->roleLabel($row->added_by_role),
                ],
                'verified_by' => $row->verified_by_name,
                'verified_at' => $row->verified_at ? (string) $row->verified_at : null,
                'receipts' => $urls,
                'history_module' => match ($row->kind) {
                    'bill' => 'supplier_bill',
                    'delivery' => 'delivery',
                    default => 'project_expense',
                },
                'delivery_id' => $row->kind === 'delivery' ? (int) ($deliveryIds[$row->id] ?? 0) : null,
            ];
        });
    }

    private function statusLabel(string $kind, ?string $raw): string
    {
        if ($kind === 'bill') {
            return match ($raw) {
                SupplierBill::STATUS_APPROVED => 'Approved',
                SupplierBill::STATUS_PENDING => 'Waiting',
                SupplierBill::STATUS_SENT_BACK => 'Sent back',
                SupplierBill::STATUS_CANCELLED => 'Cancelled',
                default => (string) $raw,
            };
        }

        if ($kind === 'delivery') {
            return 'Billed';
        }

        return match ($raw) {
            ProjectExpense::STATUS_APPROVED => 'Verified',
            ProjectExpense::STATUS_PENDING => 'Waiting',
            ProjectExpense::STATUS_REJECTED => 'Rejected',
            ProjectExpense::STATUS_WITHDRAWN => 'Withdrawn',
            default => (string) $raw,
        };
    }

    private function roleLabel(?string $code): string
    {
        return match ($code) {
            Role::GJ => 'Supervisor',
            Role::RM => 'Engineer',
            Role::KS => 'Accounts',
            Role::MC => 'Owner',
            default => '',
        };
    }

    /** People who added something in scope, for the "added by" filter. */
    private function people(array $projectIds)
    {
        $ids = DB::table('project_expenses')->whereIn('project_id', $projectIds)->select('submitted_by as id')
            ->union(DB::table('supplier_bills')->whereIn('project_id', $projectIds)->select('entered_by as id'))
            ->union(
                DB::table('deliveries')
                    ->whereIn('project_id', $projectIds)
                    ->whereExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('delivery_lines')
                            ->whereColumn('delivery_lines.delivery_id', 'deliveries.id')
                            ->where('delivery_lines.billed_via', 'tick');
                    })
                    ->select('logged_by as id')
            );

        return DB::table('users')
            ->whereIn('id', DB::query()->fromSub($ids, 'p')->select('p.id'))
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name']);
    }

    private function categoryNames(array $projectIds)
    {
        $expenses = DB::table('expense_categories')
            ->whereIn('project_id', $projectIds)
            ->select('name');

        $materials = DB::table('delivery_lines as dl')
            ->join('deliveries as d', 'd.id', '=', 'dl.delivery_id')
            ->join('materials as m', 'm.id', '=', 'dl.material_id')
            ->whereIn('d.project_id', $projectIds)
            ->where('dl.billed_via', 'tick')
            ->select('m.name');

        return DB::query()
            ->fromSub($expenses->union($materials), 'c')
            ->orderBy('name')
            ->pluck('name');
    }

    private function absolute(string $url): string
    {
        return str_starts_with($url, 'http') ? $url : URL::to($url);
    }

    /** Stops spreadsheet formulas ("=…", "@…") in user-entered text from running. */
    private function safeCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
