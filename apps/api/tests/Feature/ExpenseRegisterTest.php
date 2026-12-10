<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectExpenseAttachment;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpenseRegisterTest extends TestCase
{
    use RefreshDatabase;

    private Project $alpha;

    private Project $beta;

    private User $owner;

    private User $accounts;

    private User $supervisor;

    private User $engineer;

    private Supplier $acc;

    private Supplier $ultra;

    private ExpenseCategory $fuelAlpha;

    private ExpenseCategory $labourBeta;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['gj' => 'Site supervisor', 'ks' => 'Accounts', 'ps' => 'Sales', 'rm' => 'Engineer', 'mc' => 'Owner'] as $code => $name) {
            Role::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }

        $this->alpha = Project::query()->create(['name' => 'Alpha Heights', 'code' => 'AH', 'is_active' => true]);
        $this->beta = Project::query()->create(['name' => 'Beta Towers', 'code' => 'BT', 'is_active' => true]);

        $this->owner = $this->makeUser('mc', [$this->alpha, $this->beta]);
        $this->accounts = $this->makeUser('ks', [$this->alpha]);
        $this->supervisor = $this->makeUser('gj', [$this->alpha, $this->beta]);
        $this->engineer = $this->makeUser('rm', [$this->alpha, $this->beta]);

        $this->acc = Supplier::query()->create(['name' => 'ACC Cement']);
        $this->ultra = Supplier::query()->create(['name' => 'Ultra Steel']);
        $this->fuelAlpha = ExpenseCategory::query()->create(['project_id' => $this->alpha->id, 'name' => 'Fuel', 'is_active' => true]);
        $this->labourBeta = ExpenseCategory::query()->create(['project_id' => $this->beta->id, 'name' => 'Labour', 'is_active' => true]);

        // Alpha: approved bill 95k (billed 100k), pending bill 5k, verified fuel 4k (claimed 4.5k), waiting fuel 700.
        $this->bill($this->alpha, $this->acc, 'A-1', 100000, SupplierBill::STATUS_APPROVED, 95000, '2026-11-10');
        $this->bill($this->alpha, $this->ultra, 'A-2', 5000, SupplierBill::STATUS_PENDING, null, '2026-11-12');
        $this->expense($this->alpha, $this->fuelAlpha, $this->supervisor, 'EX-0001', 'Diesel for DG', 4500, 'approved', 4000, '2026-11-15');
        $this->expense($this->alpha, $this->fuelAlpha, $this->engineer, 'EX-0002', 'Petrol', 700, 'pending', null, '2026-11-20');
        // Beta: approved bill 20k, verified labour 1.5k, rejected labour 300.
        $this->bill($this->beta, $this->acc, 'B-1', 20000, SupplierBill::STATUS_APPROVED, null, '2026-12-01');
        $this->expense($this->beta, $this->labourBeta, $this->engineer, 'EX-0001', '=cmd|calc', 1500, 'approved', null, '2026-12-02');
        $this->expense($this->beta, $this->labourBeta, $this->supervisor, 'EX-0002', 'Helpers', 300, 'rejected', null, '2026-12-03');
    }

    private function makeUser(string $role, array $projects): User
    {
        $user = User::query()->create([
            'name' => strtoupper($role).' user',
            'email' => $role.uniqid().'@test.local',
            'password' => 'password',
            'role_id' => Role::query()->where('code', $role)->value('id'),
            'is_active' => true,
        ]);
        $user->projects()->attach(collect($projects)->pluck('id'));

        return $user;
    }

    private function bill(Project $p, Supplier $s, string $no, float $billed, string $status, ?float $approved, string $date): SupplierBill
    {
        return SupplierBill::query()->create([
            'project_id' => $p->id, 'supplier_id' => $s->id, 'bill_no' => $no,
            'bill_date' => $date, 'period_from' => $date, 'period_to' => $date,
            'billed_amount' => $billed, 'approved_amount' => $approved, 'status' => $status,
            'entered_by' => $this->accounts->id,
            'approved_by' => $status === SupplierBill::STATUS_APPROVED ? $this->owner->id : null,
            'approved_at' => $status === SupplierBill::STATUS_APPROVED ? $date.' 10:00:00' : null,
        ]);
    }

    private function expense(Project $p, ExpenseCategory $c, User $by, string $number, string $title, float $amount, string $status, ?float $approved, string $date): ProjectExpense
    {
        $expense = ProjectExpense::query()->create([
            'project_id' => $p->id, 'number' => $number, 'expense_category_id' => $c->id,
            'title' => $title, 'vendor_name' => 'Vendor '.(++$this->seq), 'amount' => $amount, 'expense_date' => $date,
            'status' => $status, 'submitted_by' => $by->id, 'submitted_at' => $date.' 09:00:00',
            'approved_amount' => $approved,
            'reviewed_by' => $status === 'pending' ? null : $this->accounts->id,
            'reviewed_at' => $status === 'pending' ? null : $date.' 12:00:00',
            'rejection_reason' => $status === 'rejected' ? 'No' : null,
        ]);
        ProjectExpenseAttachment::query()->create([
            'project_expense_id' => $expense->id, 'path' => "expenses/{$p->id}/{$expense->id}/r.png", 'disk' => 'public',
        ]);

        return $expense;
    }

    private function as(User $user): void
    {
        Sanctum::actingAs($user);
    }

    private function register(string $qs = ''): TestResponse
    {
        return $this->getJson('/api/expense-register'.$qs);
    }

    public function test_owner_sees_everything_that_counts_across_projects(): void
    {
        $this->as($this->owner);
        $res = $this->register()->assertOk();

        $refs = collect($res->json('data'))->pluck('reference')->sort()->values()->all();
        $this->assertSame(['A-1', 'B-1', 'EX-0001', 'EX-0001'], $refs);

        $res->assertJsonPath('totals.bills', 115000)
            ->assertJsonPath('totals.additional', 5500)
            ->assertJsonPath('totals.counted', 120500)
            ->assertJsonPath('totals.waiting', 0)
            ->assertJsonPath('meta.total', 4);

        $byProject = collect($res->json('by_project'))->keyBy('name');
        $this->assertSame(99000, $byProject['Alpha Heights']['total']);
        $this->assertSame(21500, $byProject['Beta Towers']['total']);
        $this->assertEqualsCanonicalizing(['Supplier bills', 'Fuel', 'Labour'], collect($res->json('by_category'))->pluck('name')->all());
        $this->assertCount(2, $res->json('filters.projects'));
    }

    public function test_totals_match_dashboard_for_the_project(): void
    {
        $this->as($this->owner);
        $dash = $this->getJson('/api/dashboard', ['X-Project-Id' => (string) $this->alpha->id])->json('kpis.expenses');
        $reg = $this->register('?project_ids='.$this->alpha->id)->json('totals');

        $this->assertSame($dash['total'], $reg['counted']);
        $this->assertSame($dash['supplier_bills']['amount'], $reg['bills']);
        $this->assertSame($dash['additional']['amount'], $reg['additional']);
    }

    public function test_all_statuses_are_listed_but_only_counted_money_is_totalled(): void
    {
        $this->as($this->owner);
        $res = $this->register('?status=all')->assertOk();

        $this->assertSame(7, $res->json('meta.total'));
        $res->assertJsonPath('totals.counted', 120500)->assertJsonPath('totals.waiting', 5700);

        $this->assertSame(['A-2', 'EX-0002'], collect($this->register('?status=waiting&project_ids='.$this->alpha->id)->json('data'))->pluck('reference')->sort()->values()->all());
        $rejected = $this->register('?status=rejected')->json('data');
        $this->assertSame('Helpers', $rejected[0]['title']);
        $this->assertNull($rejected[0]['counted_amount']);
    }

    public function test_project_filter_and_access_scope(): void
    {
        $this->as($this->owner);
        $beta = $this->register('?project_ids='.$this->beta->id)->assertOk();
        $this->assertSame(['B-1', 'EX-0001'], collect($beta->json('data'))->pluck('reference')->sort()->values()->all());

        $both = $this->register('?project_ids='.$this->alpha->id.','.$this->beta->id);
        $this->assertSame(4, $both->json('meta.total'));

        // Accounts is only on Alpha: Beta is invisible even when asked for by id.
        $this->as($this->accounts);
        $this->assertSame(['Alpha Heights'], collect($this->register()->json('filters.projects'))->pluck('name')->all());
        $this->assertSame(0, $this->register('?project_ids='.$this->beta->id)->json('meta.total'));
        $this->assertSame(['A-1', 'EX-0001'], collect($this->register()->json('data'))->pluck('reference')->sort()->values()->all());
    }

    public function test_other_filters(): void
    {
        $this->as($this->owner);
        $refs = fn (string $qs) => collect($this->register($qs)->assertOk()->json('data'))->pluck('reference')->sort()->values()->all();

        $this->assertSame(['A-1', 'B-1'], $refs('?kind=bill'));
        $this->assertSame(['EX-0001', 'EX-0001'], $refs('?kind=expense'));
        $this->assertSame(['EX-0001'], $refs('?category=Fuel'));
        $this->assertSame(['A-1', 'B-1'], $refs('?supplier_id='.$this->acc->id));
        $this->assertSame(['EX-0001'], $refs('?added_by_role=gj'));
        $this->assertSame(['EX-0001'], $refs('?added_by_role=rm&from=2026-12-01'));
        $this->assertSame(['A-1', 'B-1'], $refs('?added_by_role=ks'));
        $this->assertSame(['A-1', 'EX-0001'], $refs('?from=2026-11-01&to=2026-11-30'));
        $this->assertSame(['A-1'], $refs('?q=ACC&project_ids='.$this->alpha->id));
        $this->assertSame(['EX-0001'], $refs('?q=diesel'));
        $this->assertSame(['A-1', 'B-1'], $refs('?added_by='.$this->accounts->id));
    }

    public function test_paging(): void
    {
        $this->as($this->owner);
        $page = $this->register('?per_page=3&page=2')->assertOk();
        $this->assertCount(1, $page->json('data'));
        $page->assertJsonPath('meta.last_page', 2);
    }

    public function test_rows_carry_receipts_and_who_decided(): void
    {
        $this->as($this->owner);
        $row = collect($this->register('?kind=expense&q=Diesel')->json('data'))->first();

        $this->assertSame('Supervisor', $row['added_by']['role_label']);
        $this->assertSame('KS user', $row['verified_by']);
        $this->assertSame(4000.0, (float) $row['counted_amount']);
        $this->assertSame(4500.0, (float) $row['claimed_amount']);
        $this->assertSame('project_expense', $row['history_module']);
        $this->assertCount(1, $row['receipts']);
    }

    public function test_only_accounts_and_owner_may_open_it(): void
    {
        foreach ([$this->supervisor, $this->engineer, $this->makeUser('ps', [$this->alpha])] as $user) {
            $this->as($user);
            $this->register()->assertForbidden();
            $this->get('/api/expense-register/export')->assertForbidden();
        }
    }

    public function test_csv_export_matches_filters_and_includes_links_and_totals(): void
    {
        $this->as($this->owner);
        $response = $this->get('/api/expense-register/export?status=all');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('expense-register-', $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(preg_split('/\r?\n/', substr($csv, 3))));

        $this->assertStringStartsWith('Project,Type,Reference', $lines[0]);
        $this->assertCount(1 + 7 + 3, $lines); // header + all rows + three total lines
        $this->assertStringContainsString('"Alpha Heights","Supplier bill",A-1,2026-11-10', $csv);
        $this->assertStringContainsString('/storage/expenses/', $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv); // formula text is neutralised
        $this->assertStringContainsString('"Counted total",,,,,,,,,120500.00', $csv);

        $filtered = $this->get('/api/expense-register/export?kind=expense&project_ids='.$this->beta->id)->streamedContent();
        $this->assertStringContainsString('EX-0001', $filtered);
        $this->assertStringNotContainsString('A-1', $filtered);
        $this->assertStringContainsString('"Counted total",,,,,,,,,1500.00', $filtered);
    }
}
