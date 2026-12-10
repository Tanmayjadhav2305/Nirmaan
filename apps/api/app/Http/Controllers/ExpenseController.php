<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\ProjectExpense;
use App\Models\ProjectExpenseAttachment;
use App\Models\Role;
use App\Models\User;
use App\Services\Expenses\ExpenseWorkflow;
use App\Support\Listing;
use App\Support\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Additional site expenses. Supervisors and engineers submit and track their own;
 * accounts and the owner see everything in the project and decide.
 */
class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseWorkflow $workflow) {}

    /** Active categories for the add form. */
    public function categories(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertCanUse($user);

        return response()->json([
            'data' => ExpenseCategory::query()
                ->where('project_id', $project->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertCanUse($user);

        $filtered = ProjectExpense::query()->where('project_id', $project->id);
        if (! $this->isReviewer($user)) {
            $filtered->where('submitted_by', $user->id);
        }

        Listing::search($filtered, $request->string('q')->toString(), ['number', 'title', 'vendor_name', 'description', 'submitter.name']);
        if ($request->filled('category_id')) {
            $filtered->where('expense_category_id', $request->integer('category_id'));
        }
        if ($request->filled('added_by')) {
            $filtered->where('submitted_by', $request->integer('added_by'));
        }
        if (in_array($request->string('added_by_role')->toString(), [Role::GJ, Role::RM], true)) {
            $role = $request->string('added_by_role')->toString();
            $filtered->whereHas('submitter.role', fn ($q) => $q->where('code', $role));
        }
        $tz = config('app.timezone');
        if ($request->filled('from')) {
            $filtered->whereDate('expense_date', '>=', Carbon::parse($request->string('from')->toString(), $tz)->toDateString());
        }
        if ($request->filled('to')) {
            $filtered->whereDate('expense_date', '<=', Carbon::parse($request->string('to')->toString(), $tz)->toDateString());
        }

        $query = (clone $filtered)
            ->with(['category:id,name', 'submitter:id,name,role_id', 'submitter.role:id,code,name', 'attachments'])
            ->orderByDesc('expense_date')
            ->orderByDesc('id');
        if (in_array($request->string('status')->toString(), ProjectExpense::STATUSES, true)) {
            $query->where('status', $request->string('status')->toString());
        }
        $page = $query->paginate(Listing::perPage($request));

        $statusCounts = (clone $filtered)->selectRaw('status, COUNT(*) as c, SUM(amount) as claimed, SUM(COALESCE(approved_amount, amount)) as counted')
            ->groupBy('status')
            ->get()
            ->keyBy('status');
        $counts = ['all' => (int) $statusCounts->sum('c')];
        foreach (ProjectExpense::STATUSES as $status) {
            $counts[$status] = (int) ($statusCounts[$status]->c ?? 0);
        }

        $payload = [
            'data' => collect($page->items())->map(fn (ProjectExpense $e) => $this->serialize($e, $user))->values(),
            'meta' => Listing::meta($page),
            'counts' => $counts,
            'totals' => [
                'pending_amount' => round((float) ($statusCounts[ProjectExpense::STATUS_PENDING]->claimed ?? 0), 2),
                'approved_amount' => round((float) ($statusCounts[ProjectExpense::STATUS_APPROVED]->counted ?? 0), 2),
            ],
        ];

        if ($this->isReviewer($user)) {
            $payload['filters'] = [
                'categories' => ExpenseCategory::query()->where('project_id', $project->id)->orderBy('name')->get(['id', 'name', 'is_active']),
                'submitters' => User::query()
                    ->whereIn('id', ProjectExpense::query()->where('project_id', $project->id)->select('submitted_by'))
                    ->orderBy('name')
                    ->limit(200)
                    ->get(['id', 'name']),
            ];
        }

        return response()->json($payload);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if (! $user->hasRole(Role::GJ, Role::RM)) {
            return response()->json(['message' => 'Only site supervisors and engineers can add expenses.'], 403);
        }

        $data = $this->validated($request, $project->id);
        $expense = $this->workflow->submit($project, $user, $data, $this->photos($request));

        return response()->json(['data' => $this->detail($expense, $user)], 201);
    }

    public function show(Request $request, ProjectExpense $expense): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if (! $this->canSee($user, $expense, $project->id)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        return response()->json(['data' => $this->detail($expense, $user)]);
    }

    /** Edit a pending expense or correct and resubmit a rejected one (POST so photos can be sent). */
    public function update(Request $request, ProjectExpense $expense): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if ($expense->project_id !== $project->id || $expense->submitted_by !== $user->id) {
            return response()->json(['message' => 'You can only change expenses you added.'], 403);
        }

        $data = $this->validated($request, $project->id);
        $this->workflow->revise($expense, $user, $data, $this->photos($request));

        return response()->json(['data' => $this->detail($expense, $user)]);
    }

    public function withdraw(Request $request, ProjectExpense $expense): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if ($expense->project_id !== $project->id || $expense->submitted_by !== $user->id) {
            return response()->json(['message' => 'You can only withdraw expenses you added.'], 403);
        }

        $this->workflow->withdraw($expense, $user);

        return response()->json(['data' => $this->detail($expense, $user)]);
    }

    public function approve(Request $request, ProjectExpense $expense): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if ($expense->project_id !== $project->id || ! $this->isReviewer($user)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'approved_amount' => ['nullable', 'numeric', 'gt:0'],
            'adjustment_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->workflow->approve(
            $expense,
            $user,
            isset($data['approved_amount']) ? (float) $data['approved_amount'] : null,
            $data['adjustment_reason'] ?? null,
        );

        return response()->json(['data' => $this->detail($expense, $user)]);
    }

    public function reject(Request $request, ProjectExpense $expense): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if ($expense->project_id !== $project->id || ! $this->isReviewer($user)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $this->workflow->reject($expense, $user, $data['reason']);

        return response()->json(['data' => $this->detail($expense, $user)]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, int $projectId): array
    {
        return $request->validate([
            'expense_category_id' => [
                'required',
                Rule::exists('expense_categories', 'id')->where(fn ($q) => $q->where('project_id', $projectId)->where('is_active', true)),
            ],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'vendor_name' => ['nullable', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'no_receipt' => ['sometimes', 'boolean'],
            'no_receipt_reason' => ['nullable', 'string', 'max:255'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['image', 'max:10240'],
        ]);
    }

    /** @return list<UploadedFile> */
    private function photos(Request $request): array
    {
        return array_values(array_filter((array) $request->file('photos')));
    }

    private function assertCanUse(User $user): void
    {
        abort_unless($user->hasRole(Role::GJ, Role::RM, Role::KS, Role::MC), 403, 'Your role cannot perform this action.');
    }

    private function isReviewer(User $user): bool
    {
        return $user->hasRole(Role::KS, Role::MC);
    }

    private function canSee(User $user, ProjectExpense $expense, int $projectId): bool
    {
        if ($expense->project_id !== $projectId) {
            return false;
        }

        return $this->isReviewer($user) || ($user->hasRole(Role::GJ, Role::RM) && $expense->submitted_by === $user->id);
    }

    private function detail(ProjectExpense $expense, User $viewer): array
    {
        $expense->refresh()->load(['category:id,name', 'submitter:id,name,role_id', 'submitter.role:id,code,name', 'reviewer:id,name', 'attachments']);

        return $this->serialize($expense, $viewer, detailed: true);
    }

    private function serialize(ProjectExpense $e, User $viewer, bool $detailed = false): array
    {
        $role = $e->submitter?->role;
        $mine = $e->submitted_by === $viewer->id;

        $payload = [
            'id' => $e->id,
            'number' => $e->number,
            'title' => $e->title,
            'vendor_name' => $e->vendor_name,
            'amount' => (float) $e->amount,
            'approved_amount' => $e->approved_amount !== null ? (float) $e->approved_amount : null,
            'counted_amount' => $e->status === ProjectExpense::STATUS_APPROVED ? $e->countedAmount() : null,
            'expense_date' => $e->expense_date?->toDateString(),
            'status' => $e->status,
            'category' => $e->category ? ['id' => $e->category->id, 'name' => $e->category->name] : null,
            'added_by' => [
                'id' => $e->submitted_by,
                'name' => $e->submitter?->name,
                'role' => $role?->code,
                'role_label' => match ($role?->code) {
                    Role::GJ => 'Supervisor',
                    Role::RM => 'Engineer',
                    default => $role?->name,
                },
            ],
            'submitted_at' => $e->submitted_at?->toIso8601String(),
            'no_receipt' => $e->no_receipt,
            'no_receipt_reason' => $e->no_receipt_reason,
            'receipt_count' => $e->attachments->count(),
            'receipts' => $e->attachments->map(fn (ProjectExpenseAttachment $a) => ['id' => $a->id, 'url' => $a->url])->values(),
            'rejection_reason' => $e->rejection_reason,
            'adjustment_reason' => $e->adjustment_reason,
            'reviewed_at' => $e->reviewed_at?->toIso8601String(),
            'can_edit' => $mine && $e->isEditable(),
        ];

        if ($detailed) {
            $payload['description'] = $e->description;
            $payload['reviewed_by'] = $e->reviewer?->name;
            if ($this->isReviewer($viewer)) {
                $payload['possible_duplicates'] = $this->duplicates($e);
            }
        }

        return $payload;
    }

    /** Other live expenses in the project with the same amount and date (and vendor, when given). */
    private function duplicates(ProjectExpense $e): array
    {
        return ProjectExpense::query()
            ->with('submitter:id,name')
            ->where('project_id', $e->project_id)
            ->whereKeyNot($e->id)
            ->whereIn('status', [ProjectExpense::STATUS_PENDING, ProjectExpense::STATUS_APPROVED])
            ->where('amount', $e->amount)
            ->whereDate('expense_date', $e->expense_date)
            ->when($e->vendor_name, fn (Builder $q) => $q->whereLike('vendor_name', addcslashes($e->vendor_name, '%_\\')))
            ->orderBy('id')
            ->limit(3)
            ->get()
            ->map(fn (ProjectExpense $d) => [
                'id' => $d->id,
                'number' => $d->number,
                'title' => $d->title,
                'status' => $d->status,
                'added_by' => $d->submitter?->name,
            ])
            ->all();
    }
}
