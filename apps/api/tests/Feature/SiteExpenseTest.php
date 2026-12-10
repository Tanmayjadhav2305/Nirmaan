<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\Expenses\ExpenseWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SiteExpenseTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $supervisor;

    private User $engineer;

    private User $accounts;

    private User $owner;

    private User $sales;

    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        foreach (['gj' => 'Site supervisor', 'ks' => 'Accounts', 'ps' => 'Sales', 'rm' => 'Engineer', 'mc' => 'Owner'] as $code => $name) {
            Role::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }

        $this->project = Project::query()->create(['name' => 'Test Project', 'code' => 'TP', 'is_active' => true]);
        $this->supervisor = $this->makeUser('gj');
        $this->engineer = $this->makeUser('rm');
        $this->accounts = $this->makeUser('ks');
        $this->owner = $this->makeUser('mc');
        $this->sales = $this->makeUser('ps');
        $this->category = ExpenseCategory::query()->create(['project_id' => $this->project->id, 'name' => 'Transport', 'is_active' => true]);
    }

    private function makeUser(string $role, ?Project $project = null): User
    {
        $user = User::query()->create([
            'name' => strtoupper($role).uniqid(),
            'email' => $role.uniqid().'@test.local',
            'password' => 'password',
            'role_id' => Role::query()->where('code', $role)->value('id'),
            'is_active' => true,
        ]);
        $user->projects()->attach(($project ?? $this->project)->id);

        return $user;
    }

    private function as(User $user, ?Project $project = null): array
    {
        Sanctum::actingAs($user);

        return ['X-Project-Id' => (string) ($project ?? $this->project)->id];
    }

    private function photo(string $name = 'receipt.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    }

    private function payload(array $extra = []): array
    {
        return [
            'expense_category_id' => $this->category->id,
            'title' => 'Tempo for cement',
            'amount' => 2500,
            'expense_date' => now()->toDateString(),
            'vendor_name' => 'Shree Transport',
            'photos' => [$this->photo()],
            ...$extra,
        ];
    }

    private function submit(User $by, array $extra = []): array
    {
        return $this->postJson('/api/expenses', $this->payload($extra), $this->as($by))->assertCreated()->json('data');
    }

    // --- Submitting ----------------------------------------------------------

    public function test_supervisor_and_engineer_submit_and_see_only_their_own(): void
    {
        $mine = $this->submit($this->supervisor);
        $theirs = $this->submit($this->engineer, ['title' => 'Drill bits', 'amount' => 900]);

        $this->assertSame('EX-0001', $mine['number']);
        $this->assertSame('EX-0002', $theirs['number']);
        $this->assertSame('pending', $mine['status']);
        $this->assertSame(['Supervisor', 'gj'], [$mine['added_by']['role_label'], $mine['added_by']['role']]);
        $this->assertSame(1, $mine['receipt_count']);
        $this->assertStringContainsString('/storage/expenses/', $mine['receipts'][0]['url']);

        $list = $this->getJson('/api/expenses', $this->as($this->supervisor))->assertOk();
        $this->assertSame([$mine['id']], array_column($list->json('data'), 'id'));
        $this->getJson("/api/expenses/{$theirs['id']}", $this->as($this->supervisor))->assertForbidden();

        $all = $this->getJson('/api/expenses', $this->as($this->accounts))->assertOk();
        $this->assertCount(2, $all->json('data'));
        $this->assertSame(['Engineer', 'Supervisor'], collect($all->json('data'))->pluck('added_by.role_label')->sort()->values()->all());
        $all->assertJsonPath('counts.pending', 2)->assertJsonPath('totals.pending_amount', 3400);
    }

    public function test_only_site_roles_can_submit_and_others_cannot_view(): void
    {
        $this->postJson('/api/expenses', $this->payload(), $this->as($this->accounts))->assertForbidden();
        $this->postJson('/api/expenses', $this->payload(), $this->as($this->owner))->assertForbidden();
        $this->getJson('/api/expenses', $this->as($this->sales))->assertForbidden();
        $this->getJson('/api/expenses/categories', $this->as($this->sales))->assertForbidden();
    }

    public function test_receipt_photo_or_a_stated_reason_is_required(): void
    {
        $headers = $this->as($this->supervisor);
        $bare = $this->payload();
        unset($bare['photos']);

        $this->postJson('/api/expenses', $bare, $headers)->assertStatus(422)->assertJsonValidationErrors(['photos']);
        $this->postJson('/api/expenses', [...$bare, 'no_receipt' => true], $headers)->assertStatus(422)->assertJsonValidationErrors(['no_receipt_reason']);

        $ok = $this->postJson('/api/expenses', [...$bare, 'no_receipt' => true, 'no_receipt_reason' => 'Tea stall, no bill'], $headers)
            ->assertCreated()
            ->assertJsonPath('data.no_receipt', true);
        $this->assertSame(0, $ok->json('data.receipt_count'));

        // A photo wins over a stale "no receipt" flag.
        $withPhoto = $this->postJson('/api/expenses', $this->payload(['no_receipt' => true, 'no_receipt_reason' => 'x']), $headers)->assertCreated();
        $this->assertFalse($withPhoto->json('data.no_receipt'));
        $this->assertNull($withPhoto->json('data.no_receipt_reason'));
    }

    public function test_field_validation(): void
    {
        $headers = $this->as($this->supervisor);

        $this->postJson('/api/expenses', $this->payload(['expense_date' => now()->addDay()->toDateString()]), $headers)->assertStatus(422)->assertJsonValidationErrors(['expense_date']);
        $this->postJson('/api/expenses', $this->payload(['amount' => 0]), $headers)->assertStatus(422)->assertJsonValidationErrors(['amount']);
        $this->postJson('/api/expenses', $this->payload(['title' => '']), $headers)->assertStatus(422)->assertJsonValidationErrors(['title']);
        $this->postJson('/api/expenses', $this->payload(['photos' => array_fill(0, 6, $this->photo())]), $headers)->assertStatus(422)->assertJsonValidationErrors(['photos']);

        $inactive = ExpenseCategory::query()->create(['project_id' => $this->project->id, 'name' => 'Retired', 'is_active' => false]);
        $other = Project::query()->create(['name' => 'Other', 'code' => 'OT', 'is_active' => true]);
        $foreign = ExpenseCategory::query()->create(['project_id' => $other->id, 'name' => 'Foreign', 'is_active' => true]);
        foreach ([$inactive, $foreign] as $bad) {
            $this->postJson('/api/expenses', $this->payload(['expense_category_id' => $bad->id]), $headers)->assertStatus(422)->assertJsonValidationErrors(['expense_category_id']);
        }
    }

    // --- Verifying -----------------------------------------------------------

    public function test_only_approved_expenses_count_on_the_dashboard(): void
    {
        $supplier = Supplier::query()->create(['name' => 'ACC Cement']);
        SupplierBill::query()->create([
            'project_id' => $this->project->id, 'supplier_id' => $supplier->id, 'bill_no' => 'B-1',
            'bill_date' => now()->toDateString(), 'period_from' => now()->toDateString(), 'period_to' => now()->toDateString(),
            'billed_amount' => 100000, 'approved_amount' => 95000, 'status' => SupplierBill::STATUS_APPROVED, 'entered_by' => $this->accounts->id,
        ]);
        SupplierBill::query()->create([
            'project_id' => $this->project->id, 'supplier_id' => $supplier->id, 'bill_no' => 'B-2',
            'bill_date' => now()->toDateString(), 'period_from' => now()->toDateString(), 'period_to' => now()->toDateString(),
            'billed_amount' => 50000, 'status' => SupplierBill::STATUS_PENDING, 'entered_by' => $this->accounts->id,
        ]);

        $approved = $this->submit($this->supervisor, ['amount' => 4000]);
        $rejected = $this->submit($this->engineer, ['amount' => 700]);
        $pending = $this->submit($this->engineer, ['amount' => 300]);
        $withdrawn = $this->submit($this->engineer, ['amount' => 111]);

        $this->postJson("/api/expenses/{$withdrawn['id']}/withdraw", [], $this->as($this->engineer))->assertOk();
        $this->postJson("/api/expenses/{$rejected['id']}/reject", ['reason' => 'Not a site cost'], $this->as($this->accounts))->assertOk();

        $kpi = fn () => $this->getJson('/api/dashboard', $this->as($this->owner))->assertOk()->json('kpis.expenses');

        $before = $kpi();
        $this->assertSame(95000, $before['supplier_bills']['amount']);
        $this->assertSame(0, $before['additional']['amount']);
        $this->assertSame([2, 4300], [$before['waiting']['count'], $before['waiting']['amount']]);

        $this->postJson("/api/expenses/{$approved['id']}/approve", [], $this->as($this->accounts))->assertOk();

        $after = $kpi();
        $this->assertSame(4000, $after['additional']['amount']);
        $this->assertSame(4000, $after['additional']['month_amount']);
        $this->assertSame(99000, $after['total']);
        $this->assertSame([1, 300], [$after['waiting']['count'], $after['waiting']['amount']]);

        $this->assertNull($this->getJson('/api/dashboard', $this->as($this->sales))->assertOk()->json('kpis.expenses'));
        $this->assertSame($pending['id'], ProjectExpense::query()->where('status', 'pending')->value('id'));
    }

    public function test_approval_can_reduce_the_amount_only_with_a_reason(): void
    {
        $expense = $this->submit($this->supervisor, ['amount' => 1000]);
        $url = "/api/expenses/{$expense['id']}/approve";
        $headers = $this->as($this->accounts);

        $this->postJson($url, ['approved_amount' => 800], $headers)->assertStatus(422)->assertJsonValidationErrors(['adjustment_reason']);
        $this->postJson($url, ['approved_amount' => 1200], $headers)->assertStatus(422)->assertJsonValidationErrors(['approved_amount']);

        $this->postJson($url, ['approved_amount' => 800, 'adjustment_reason' => 'Fuel part is personal'], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.amount', 1000)
            ->assertJsonPath('data.counted_amount', 800)
            ->assertJsonPath('data.reviewed_by', $this->accounts->name);

        $this->getJson('/api/expenses', $this->as($this->owner))->assertJsonPath('totals.approved_amount', 800);
    }

    public function test_only_reviewers_decide_and_only_once(): void
    {
        $expense = $this->submit($this->supervisor);
        $id = $expense['id'];

        $this->postJson("/api/expenses/{$id}/approve", [], $this->as($this->supervisor))->assertForbidden();
        $this->postJson("/api/expenses/{$id}/approve", [], $this->as($this->sales))->assertForbidden();
        $this->postJson("/api/expenses/{$id}/reject", ['reason' => 'x'], $this->as($this->supervisor))->assertForbidden();
        $this->postJson("/api/expenses/{$id}/reject", [], $this->as($this->accounts))->assertStatus(422)->assertJsonValidationErrors(['reason']);

        $other = Project::query()->create(['name' => 'Other', 'code' => 'OT', 'is_active' => true]);
        $outsider = $this->makeUser('ks', $other);
        $this->postJson("/api/expenses/{$id}/approve", [], $this->as($outsider, $other))->assertForbidden();

        $this->postJson("/api/expenses/{$id}/approve", [], $this->as($this->owner))->assertOk();
        $this->postJson("/api/expenses/{$id}/approve", [], $this->as($this->accounts))->assertStatus(422);
        $this->postJson("/api/expenses/{$id}/reject", ['reason' => 'late'], $this->as($this->accounts))->assertStatus(422);
    }

    public function test_a_stale_second_decision_is_refused(): void
    {
        $expense = $this->submit($this->supervisor);
        $first = ProjectExpense::query()->findOrFail($expense['id']);
        $second = ProjectExpense::query()->findOrFail($expense['id']);
        $workflow = app(ExpenseWorkflow::class);

        $workflow->approve($first, $this->accounts);

        try {
            $workflow->reject($second, $this->owner, 'Too late');
            $this->fail('A second decision must be refused.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('not waiting for approval', $e->getMessage());
        }
        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame($this->accounts->id, $first->fresh()->reviewed_by);
    }

    // --- Correcting ----------------------------------------------------------

    public function test_rejected_expense_can_be_corrected_and_resubmitted_with_history_kept(): void
    {
        $expense = $this->submit($this->supervisor, ['amount' => 5000]);
        $this->postJson("/api/expenses/{$expense['id']}/reject", ['reason' => 'Wrong amount on receipt'], $this->as($this->accounts))
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Wrong amount on receipt');

        $this->postJson("/api/expenses/{$expense['id']}/update", $this->payload(['amount' => 4500, 'photos' => [$this->photo('new.png')]]), $this->as($this->engineer))->assertForbidden();

        $fixed = $this->postJson("/api/expenses/{$expense['id']}/update", $this->payload(['amount' => 4500, 'photos' => [$this->photo('new.png')]]), $this->as($this->supervisor))
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.amount', 4500)
            ->assertJsonPath('data.rejection_reason', null);
        $this->assertSame(2, $fixed->json('data.receipt_count'));

        $trail = AuditLog::query()
            ->where('subject_type', 'project_expense')
            ->where('subject_id', $expense['id'])
            ->get();
        $this->assertTrue($trail->contains(fn (AuditLog $l) => ($l->old_values['rejection_reason'] ?? null) === 'Wrong amount on receipt'));
        $this->assertTrue($trail->contains(fn (AuditLog $l) => ($l->new_values['status'] ?? null) === 'rejected'));

        $history = $this->getJson("/api/history/project_expense/{$expense['id']}", $this->as($this->accounts))->assertOk();
        $this->assertNotEmpty($history->json('data'));
        $this->getJson("/api/history/project_expense/{$expense['id']}", $this->as($this->supervisor))->assertForbidden();
    }

    public function test_pending_expense_can_be_edited_and_withdrawn_but_approved_is_final(): void
    {
        $expense = $this->submit($this->supervisor);
        $id = $expense['id'];
        $headers = $this->as($this->supervisor);

        $this->postJson("/api/expenses/{$id}/update", $this->payload(['title' => 'Tempo, corrected', 'photos' => []]), $headers)
            ->assertOk()
            ->assertJsonPath('data.title', 'Tempo, corrected')
            ->assertJsonPath('data.receipt_count', 1);

        $this->postJson("/api/expenses/{$id}/approve", [], $this->as($this->accounts))->assertOk();
        $this->postJson("/api/expenses/{$id}/update", $this->payload(), $this->as($this->supervisor))->assertStatus(422);
        $this->postJson("/api/expenses/{$id}/withdraw", [], $this->as($this->supervisor))->assertStatus(422);

        $this->expectException(\LogicException::class);
        ProjectExpense::query()->findOrFail($id)->update(['amount' => 1]);
    }

    public function test_withdrawn_expense_is_closed(): void
    {
        $expense = $this->submit($this->engineer);
        $this->postJson("/api/expenses/{$expense['id']}/withdraw", [], $this->as($this->supervisor))->assertForbidden();
        $this->postJson("/api/expenses/{$expense['id']}/withdraw", [], $this->as($this->engineer))->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->postJson("/api/expenses/{$expense['id']}/approve", [], $this->as($this->accounts))->assertStatus(422);
        $this->postJson("/api/expenses/{$expense['id']}/update", $this->payload(), $this->as($this->engineer))->assertStatus(422);
    }

    // --- Lists, filters, duplicates -----------------------------------------

    public function test_list_filters_search_and_paging(): void
    {
        $fuel = ExpenseCategory::query()->create(['project_id' => $this->project->id, 'name' => 'Fuel', 'is_active' => true]);
        $this->submit($this->supervisor, ['title' => 'Diesel for DG', 'expense_category_id' => $fuel->id, 'amount' => 3000, 'expense_date' => '2026-11-10']);
        $this->submit($this->engineer, ['title' => 'Tempo', 'amount' => 1500, 'expense_date' => '2026-11-20']);
        $approved = $this->submit($this->engineer, ['title' => 'Chisel set', 'amount' => 600, 'expense_date' => '2026-12-01']);
        $this->postJson("/api/expenses/{$approved['id']}/approve", [], $this->as($this->accounts))->assertOk();

        $headers = $this->as($this->accounts);
        $ids = fn (string $qs) => collect($this->getJson("/api/expenses{$qs}", $headers)->assertOk()->json('data'))->pluck('title')->sort()->values()->all();

        $this->assertSame(['Chisel set'], $ids('?status=approved'));
        $this->assertSame(['Diesel for DG'], $ids('?category_id='.$fuel->id));
        $this->assertSame(['Chisel set', 'Tempo'], $ids('?added_by_role=rm'));
        $this->assertSame(['Diesel for DG'], $ids('?added_by_role=gj'));
        $this->assertSame(['Diesel for DG'], $ids('?q=diesel'));
        $this->assertSame(['Diesel for DG', 'Tempo'], $ids('?from=2026-11-01&to=2026-11-30'));
        $this->assertSame(['Chisel set', 'Tempo'], $ids('?q=Shree&from=2026-11-15'));
        $this->assertSame(['Tempo'], $ids('?q=Shree&from=2026-11-15&to=2026-11-30'));

        $page = $this->getJson('/api/expenses?per_page=2&page=2', $headers)->assertOk();
        $page->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2)->assertJsonCount(1, 'data');
        $page->assertJsonPath('counts.all', 3)->assertJsonPath('counts.pending', 2)->assertJsonPath('counts.approved', 1);
        $this->assertCount(2, $page->json('filters.categories'));
        $this->assertCount(2, $page->json('filters.submitters'));
    }

    public function test_reviewers_are_warned_about_possible_duplicates(): void
    {
        $first = $this->submit($this->supervisor, ['amount' => 1234, 'vendor_name' => 'Shree Transport']);
        $second = $this->submit($this->engineer, ['amount' => 1234, 'vendor_name' => 'shree transport']);
        $this->submit($this->engineer, ['amount' => 1234, 'vendor_name' => 'Someone else']);

        $dupes = $this->getJson("/api/expenses/{$second['id']}", $this->as($this->accounts))->json('data.possible_duplicates');
        $this->assertSame([$first['id']], array_column($dupes, 'id'));

        $this->assertArrayNotHasKey('possible_duplicates', $this->getJson("/api/expenses/{$second['id']}", $this->as($this->engineer))->json('data'));
    }

    // --- Categories ----------------------------------------------------------

    public function test_categories_start_empty_and_owner_manages_them(): void
    {
        $fresh = Project::query()->create(['name' => 'Fresh', 'code' => 'FR', 'is_active' => true]);
        $worker = $this->makeUser('gj', $fresh);
        $owner = $this->makeUser('mc', $fresh);

        $names = collect($this->getJson('/api/expenses/categories', $this->as($worker, $fresh))->assertOk()->json('data'))->pluck('name');
        $this->assertCount(0, $names);

        $this->postJson('/api/settings/expense-categories', ['name' => 'Scaffolding'], $this->as($this->accounts))->assertForbidden();
        $created = $this->postJson('/api/settings/expense-categories', ['name' => 'Scaffolding'], $this->as($owner, $fresh))->assertCreated()->json('data');
        $this->postJson('/api/settings/expense-categories', ['name' => 'Scaffolding'], $this->as($owner, $fresh))->assertStatus(422);

        $this->patchJson("/api/settings/expense-categories/{$created['id']}", ['is_active' => false], $this->as($owner, $fresh))->assertOk();
        $after = collect($this->getJson('/api/expenses/categories', $this->as($worker, $fresh))->json('data'))->pluck('name');
        $this->assertFalse($after->contains('Scaffolding'));

        $this->patchJson("/api/settings/expense-categories/{$this->category->id}", ['name' => 'Hacked'], $this->as($owner, $fresh))->assertForbidden();
    }
}
