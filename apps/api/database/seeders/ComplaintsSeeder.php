<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\ComplaintEvent;
use App\Models\LabourContractor;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

class ComplaintsSeeder extends Seeder
{
    public function run(): void
    {
        $project = Project::query()->where('code', 'demo')->first();
        if (! $project) {
            return;
        }

        $sales = User::query()->where('email', 'sales@nirmaan.local')->first();
        $engineer = User::query()->where('email', 'engineer@nirmaan.local')->first();
        if (! $sales || ! $engineer) {
            return;
        }

        $labour = [
            ['name' => 'Vikas Plumbing Works', 'trade' => 'Plumbing', 'mobile' => '9876511001'],
            ['name' => 'Ideal Electricals', 'trade' => 'Electrical', 'mobile' => '9876511002'],
            ['name' => 'DoorFix Carpentry', 'trade' => 'Carpentry', 'mobile' => '9876511003'],
        ];

        foreach ($labour as $row) {
            LabourContractor::query()->updateOrCreate(
                [
                    'project_id' => $project->id,
                    'name' => $row['name'],
                ],
                [
                    'trade' => $row['trade'],
                    'mobile' => $row['mobile'],
                    'is_active' => true,
                ],
            );
        }

        $booking = Booking::query()->where('project_id', $project->id)->first();
        if (! $booking) {
            return;
        }

        $existing = Complaint::query()
            ->where('project_id', $project->id)
            ->where('number', 'C-0001')
            ->first();

        if ($existing) {
            return;
        }

        $complaint = Complaint::query()->create([
            'project_id' => $project->id,
            'number' => 'C-0001',
            'booking_id' => $booking->id,
            'flat_id' => $booking->flat_id,
            'customer_name' => $booking->customer_name,
            'customer_mobile' => $booking->customer_mobile,
            'received_by' => 'WhatsApp',
            'type' => 'Leakage',
            'location' => 'Master bathroom ceiling',
            'priority' => 'high',
            'description' => 'Water seepage after rains near exhaust fan.',
            'status' => Complaint::STATUS_ASSIGNED,
            'assigned_engineer_id' => $engineer->id,
            'fix_by' => now()->addDays(2)->toDateString(),
            'created_by' => $sales->id,
        ]);

        ComplaintEvent::query()->create([
            'complaint_id' => $complaint->id,
            'user_id' => $sales->id,
            'type' => 'created',
            'body' => 'Complaint created.',
            'meta' => ['status' => Complaint::STATUS_ASSIGNED],
        ]);

        ComplaintEvent::query()->create([
            'complaint_id' => $complaint->id,
            'user_id' => $sales->id,
            'type' => 'assigned',
            'body' => 'Assigned to engineer.',
            'meta' => ['engineer_id' => $engineer->id],
        ]);
    }
}
