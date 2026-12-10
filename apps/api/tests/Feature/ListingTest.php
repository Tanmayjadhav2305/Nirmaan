<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Enquiry;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::query()->create(['code' => 'p1', 'name' => 'Project One', 'is_active' => true]);
        $role = Role::query()->firstOrCreate(['code' => Role::MC], ['name' => 'Owner']);
        $this->owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@test.local',
            'password' => 'Secret123',
            'is_active' => true,
            'role_id' => $role->id,
        ]);
        $this->owner->projects()->sync([$this->project->id]);
    }

    private function fetch(string $uri)
    {
        return $this->withHeaders([
            'Authorization' => 'Bearer '.$this->owner->createToken('t')->plainTextToken,
            'X-Project-Id' => (string) $this->project->id,
            'Accept' => 'application/json',
        ])->getJson($uri);
    }

    private function complaint(int $n, string $name, string $status, string $fixBy): void
    {
        Complaint::query()->create([
            'project_id' => $this->project->id,
            'number' => 'C-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'customer_name' => $name,
            'type' => 'Leakage',
            'description' => 'Water near window',
            'status' => $status,
            'fix_by' => $fixBy,
            'created_by' => $this->owner->id,
        ]);
    }

    public function test_complaints_page_search_case_insensitively_and_count_overdue_in_sql(): void
    {
        $this->complaint(1, 'Ravi Patil', Complaint::STATUS_NEW, now()->subDays(2)->toDateString());
        $this->complaint(2, 'Sunita Rao', Complaint::STATUS_NEW, now()->addDays(2)->toDateString());
        $this->complaint(3, 'Ravindra Joshi', Complaint::STATUS_CLOSED, now()->subDays(5)->toDateString());

        $this->fetch('/api/complaints?q=RAVI&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('counts.overdue', 1)
            ->assertJsonPath('counts.closed', 1);

        $this->fetch('/api/complaints?tab=overdue')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.customer_name', 'Ravi Patil');
    }

    public function test_enquiries_are_paged_and_counts_follow_the_search(): void
    {
        foreach (['Amit Shah', 'Amita Desai', 'Neha Kulkarni'] as $i => $name) {
            Enquiry::query()->create([
                'project_id' => $this->project->id,
                'name' => $name,
                'mobile' => '98765'.str_pad((string) $i, 5, '0'),
                'came_through' => $i === 2 ? 'Website' : 'Walk-in',
                'status' => Enquiry::STATUSES[0],
                'logged_by' => $this->owner->id,
            ]);
        }

        $this->fetch('/api/enquiries?q=amit&per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('counts.all', 2)
            ->assertJsonPath('sources', ['Walk-in', 'Website']);

        $this->fetch('/api/enquiries?came_through=Website')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_list_endpoints_return_paging_meta(): void
    {
        foreach (['/api/supplier-bills', '/api/bookings', '/api/agreed-rates', '/api/whatsapp/unmatched', '/api/customer-money?section=pending_payments'] as $uri) {
            $this->fetch($uri.(str_contains($uri, '?') ? '&' : '?').'q=x')
                ->assertOk()
                ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
        }

        $this->fetch('/api/customer-money')->assertOk()->assertJsonPath('summary.pending_refunds', 0);
    }
}
