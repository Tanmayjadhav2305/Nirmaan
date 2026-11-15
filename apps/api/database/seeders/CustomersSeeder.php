<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\Flat;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

class CustomersSeeder extends Seeder
{
    public function run(): void
    {
        $project = Project::query()->where('code', 'demo')->first();
        if (! $project) {
            return;
        }

        // Seed Wing A/B floors 8-11, 4 flats each — enough for availability map
        foreach (['A', 'B'] as $wing) {
            for ($floor = 8; $floor <= 11; $floor++) {
                foreach ([1, 2, 3, 4] as $unit) {
                    $number = (string) ($floor * 100 + $unit);
                    Flat::query()->updateOrCreate(
                        [
                            'project_id' => $project->id,
                            'wing' => $wing,
                            'number' => $number,
                        ],
                        [
                            'floor' => $floor,
                            'configuration' => $unit <= 2 ? '2 BHK' : '3 BHK',
                            'carpet_area' => $unit <= 2 ? 742 : 980,
                            'status' => Flat::STATUS_AVAILABLE,
                        ],
                    );
                }
            }
        }

        $sales = User::query()->where('email', 'sales@nirmaan.local')->first();
        if (! $sales) {
            return;
        }

        $samples = [
            [
                'wing' => 'B',
                'number' => '1101',
                'customer_name' => 'Ravi Deshmukh',
                'customer_mobile' => '9876500001',
                'stage' => Booking::STAGE_BOOKED,
                'agreement_value' => 7850000,
                'booking_amount' => 200000,
                'follow_up_days' => -1,
                'task' => 'Call for token balance',
                'note' => 'Asked for parking confirmation.',
            ],
            [
                'wing' => 'B',
                'number' => '1002',
                'customer_name' => 'Meera Kulkarni',
                'customer_mobile' => '9876500002',
                'stage' => Booking::STAGE_AGREEMENT_PENDING,
                'agreement_value' => 9200000,
                'booking_amount' => 500000,
                'follow_up_days' => 0,
                'task' => 'Share draft agreement',
                'note' => 'Wants stamp duty estimate today.',
            ],
            [
                'wing' => 'A',
                'number' => '903',
                'customer_name' => 'Suresh Patil',
                'customer_mobile' => '9876500003',
                'stage' => Booking::STAGE_AGREEMENT_REGISTERED,
                'agreement_value' => 8100000,
                'booking_amount' => 1200000,
                'follow_up_days' => 3,
                'task' => 'Possession checklist walkthrough',
                'note' => 'Registration done at registrar.',
            ],
        ];

        foreach ($samples as $sample) {
            $flat = Flat::query()
                ->where('project_id', $project->id)
                ->where('wing', $sample['wing'])
                ->where('number', $sample['number'])
                ->first();

            if (! $flat) {
                continue;
            }

            $followAt = now()->startOfDay()->addDays($sample['follow_up_days'])->setTime(10, 0);

            $booking = Booking::query()->updateOrCreate(
                [
                    'project_id' => $project->id,
                    'flat_id' => $flat->id,
                ],
                [
                    'customer_name' => $sample['customer_name'],
                    'customer_mobile' => $sample['customer_mobile'],
                    'agreement_value' => $sample['agreement_value'],
                    'parking' => '1 covered',
                    'booking_amount' => $sample['booking_amount'],
                    'paid_by' => 'Cheque',
                    'booking_date' => now()->subDays(12)->toDateString(),
                    'stage' => $sample['stage'],
                    'next_follow_up_at' => $followAt,
                    'next_follow_up_task' => $sample['task'],
                    'created_by' => $sales->id,
                ],
            );

            $flat->update(['status' => Flat::STATUS_BOOKED]);

            if (! $booking->notes()->exists()) {
                BookingNote::query()->create([
                    'booking_id' => $booking->id,
                    'user_id' => $sales->id,
                    'body' => $sample['note'],
                    'next_follow_up_at' => $followAt,
                    'task' => $sample['task'],
                ]);
            }
        }
    }
}
