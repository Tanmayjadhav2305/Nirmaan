<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ComplaintPhotosTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_can_attach_customer_photos_when_creating_a_complaint(): void
    {
        Storage::fake('public');

        $project = Project::query()->create(['code' => 'p1', 'name' => 'Project One', 'is_active' => true]);
        $role = Role::query()->firstOrCreate(['code' => Role::PS], ['name' => 'Sales']);
        $sales = User::query()->create([
            'name' => 'Sales',
            'email' => 'sales@test.local',
            'password' => 'password',
            'is_active' => true,
            'role_id' => $role->id,
        ]);
        $sales->projects()->sync([$project->id]);
        $token = $sales->createToken('t')->plainTextToken;

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $res = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Project-Id' => (string) $project->id,
            'Accept' => 'application/json',
        ])->post('/api/complaints', [
            'customer_name' => 'Ravi Kumar',
            'type' => 'Leakage',
            'priority' => 'medium',
            'description' => 'Water leaking from the bathroom ceiling',
            'fix_by' => now()->addDays(2)->toDateString(),
            'photos' => [
                UploadedFile::fake()->createWithContent('ceiling.png', $png),
                UploadedFile::fake()->createWithContent('wall.png', $png),
            ],
        ]);

        $res->assertSuccessful();
        $complaint = Complaint::query()->findOrFail($res->json('data.id'));

        $attachments = ComplaintAttachment::query()->where('complaint_id', $complaint->id)->get();
        $this->assertCount(2, $attachments);
        $this->assertSame(ComplaintAttachment::KIND_CUSTOMER, $attachments->first()->kind);
        Storage::disk('public')->assertExists($attachments->first()->path);
    }
}
