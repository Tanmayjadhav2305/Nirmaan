<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\Enquiry;
use App\Models\EnquiryActivity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One set of follow-up rules for enquiries and bookings: notes never touch the
 * schedule, every schedule change is written to the record's timeline, and
 * clearing is always an explicit action.
 */
class FollowUps
{
    public function addNote(Booking|Enquiry $record, User $user, string $body, ?string $at = null, ?string $task = null): Booking|Enquiry
    {
        return $this->locked($record, function (Booking|Enquiry $row) use ($user, $body, $at, $task) {
            $this->log($row, $user, $body, 'note');

            if ($at !== null && $at !== '') {
                $this->applySchedule($row, $user, $this->parse($at), $task);
            } elseif ($task !== null && $task !== '') {
                if (! $row->next_follow_up_at) {
                    throw new BusinessRuleException('Choose a follow-up date for this task.');
                }
                $this->applySchedule($row, $user, $row->next_follow_up_at, $task);
            }
        });
    }

    public function schedule(Booking|Enquiry $record, User $user, string $at, ?string $task = null): Booking|Enquiry
    {
        return $this->locked($record, fn ($row) => $this->applySchedule($row, $user, $this->parse($at), $task));
    }

    public function complete(Booking|Enquiry $record, User $user): Booking|Enquiry
    {
        return $this->locked($record, function (Booking|Enquiry $row) use ($user) {
            if (! $row->next_follow_up_at) {
                throw new BusinessRuleException('No follow-up is scheduled.');
            }
            $this->log($row, $user, 'Follow-up done: '.$this->describe($row->next_follow_up_at, $row->next_follow_up_task).'.', 'follow_up');
            $row->update(['next_follow_up_at' => null, 'next_follow_up_task' => null]);
        });
    }

    public function clear(Booking|Enquiry $record, User $user, ?string $reason = null): Booking|Enquiry
    {
        return $this->locked($record, function (Booking|Enquiry $row) use ($user, $reason) {
            if (! $row->next_follow_up_at) {
                throw new BusinessRuleException('No follow-up is scheduled.');
            }
            $body = 'Follow-up cleared (was '.$this->describe($row->next_follow_up_at, $row->next_follow_up_task).')';
            $this->log($row, $user, $reason ? "{$body}. Reason: {$reason}" : "{$body}.", 'follow_up');
            $row->update(['next_follow_up_at' => null, 'next_follow_up_task' => null]);
        });
    }

    /** For callers already inside a transaction holding the row lock. */
    public function clearSilently(Booking|Enquiry $row): void
    {
        $row->update(['next_follow_up_at' => null, 'next_follow_up_task' => null]);
    }

    public function applySchedule(Booking|Enquiry $row, User $user, Carbon $at, ?string $task): void
    {
        $task = $task !== null && $task !== '' ? $task : null;
        $previous = $row->next_follow_up_at;

        if ($previous && $previous->equalTo($at) && $task === $row->next_follow_up_task) {
            return;
        }

        $body = match (true) {
            $previous === null => 'Follow-up scheduled for '.$this->describe($at, $task),
            $previous->equalTo($at) => 'Follow-up task updated: '.$this->describe($at, $task),
            default => 'Follow-up rescheduled from '.$this->formatDate($previous).' to '.$this->describe($at, $task),
        };

        $this->log($row, $user, $body.'.', 'follow_up', $at, $task);
        $row->update(['next_follow_up_at' => $at, 'next_follow_up_task' => $task]);
    }

    public function log(Booking|Enquiry $row, User $user, string $body, string $type, ?Carbon $at = null, ?string $task = null): void
    {
        if ($row instanceof Booking) {
            BookingNote::query()->create([
                'booking_id' => $row->id,
                'user_id' => $user->id,
                'body' => $body,
                'next_follow_up_at' => $at,
                'task' => $task,
            ]);

            return;
        }

        EnquiryActivity::query()->create([
            'enquiry_id' => $row->id,
            'user_id' => $user->id,
            'type' => $type,
            'body' => $body,
        ]);
    }

    public function parse(string $at): Carbon
    {
        return Carbon::parse($at, config('app.timezone'));
    }

    private function describe(Carbon $at, ?string $task): string
    {
        return $this->formatDate($at).($task ? " — {$task}" : '');
    }

    private function formatDate(Carbon $at): string
    {
        return $at->format('H:i') === '00:00' ? $at->format('d M Y') : $at->format('d M Y, h:i A');
    }

    /**
     * @template T of Booking|Enquiry
     *
     * @param  T  $record
     * @return T
     */
    private function locked(Booking|Enquiry $record, callable $work): Booking|Enquiry
    {
        DB::transaction(function () use ($record, $work) {
            $row = $record::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $work($row);
        });

        return $record->refresh();
    }
}
