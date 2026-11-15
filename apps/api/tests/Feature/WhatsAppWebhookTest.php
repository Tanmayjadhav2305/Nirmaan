<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Flat;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_verify_challenge(): void
    {
        config(['whatsapp.verify_token' => 'nirmaan-verify']);

        $this->get('/api/whatsapp/webhook?hub_mode=subscribe&hub_verify_token=nirmaan-verify&hub_challenge=12345')
            ->assertOk()
            ->assertSee('12345');
    }

    public function test_inbound_creates_draft_when_mobile_matches_booking(): void
    {
        config(['whatsapp.enabled' => false, 'whatsapp.app_secret' => null]);

        $role = Role::query()->create(['code' => Role::PS, 'name' => 'Sales']);
        $project = Project::query()->create(['name' => 'Demo', 'code' => 'demo', 'is_active' => true]);
        $user = User::query()->create([
            'name' => 'Sales',
            'email' => 'sales@nirmaan.local',
            'password' => 'password',
            'is_active' => true,
            'role_id' => $role->id,
        ]);
        $user->projects()->attach($project->id);

        $flat = Flat::query()->create([
            'project_id' => $project->id,
            'wing' => 'B',
            'number' => '1101',
            'status' => 'booked',
        ]);

        Booking::query()->create([
            'project_id' => $project->id,
            'flat_id' => $flat->id,
            'customer_name' => 'Ravi',
            'customer_mobile' => '9876500001',
            'agreement_value' => 1000000,
            'booking_amount' => 100000,
            'booking_date' => now()->toDateString(),
            'stage' => 'booked',
            'created_by' => $user->id,
        ]);

        $payload = [
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [['profile' => ['name' => 'Ravi']]],
                        'messages' => [[
                            'from' => '919876500001',
                            'id' => 'wamid.test',
                            'type' => 'text',
                            'text' => ['body' => 'Leakage in bathroom'],
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->postJson('/api/whatsapp/webhook', $payload)
            ->assertOk();

        $this->assertDatabaseHas('complaints', [
            'customer_name' => 'Ravi',
            'received_by' => 'WhatsApp',
            'status' => 'new',
        ]);

        $this->assertTrue(
            WhatsappMessage::query()->where('wa_message_id', 'wamid.test')->where('matched', true)->exists()
        );
    }
}
