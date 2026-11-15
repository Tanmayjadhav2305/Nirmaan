<?php

namespace App\Services\WhatsApp;

use App\Jobs\SendWhatsAppTemplateJob;
use App\Models\Booking;
use App\Models\Complaint;
use App\Models\NotificationLog;

class WhatsAppNotifier
{
    public function complaintResolved(Complaint $complaint): void
    {
        $phone = preg_replace('/\D+/', '', (string) $complaint->customer_mobile);
        if (! $phone) {
            return;
        }

        $log = NotificationLog::query()->create([
            'project_id' => $complaint->project_id,
            'channel' => 'whatsapp',
            'event' => 'complaint_resolved',
            'to_phone' => $phone,
            'status' => 'queued',
            'payload' => [
                'complaint_id' => $complaint->id,
                'number' => $complaint->number,
            ],
        ]);

        $this->dispatchTemplate(
            $log->id,
            $phone,
            config('whatsapp.templates.complaint_resolved'),
            [
                $complaint->customer_name,
                $complaint->number,
                $complaint->type,
            ],
            $complaint->project_id,
            $complaint->id,
            $complaint->booking_id,
        );
    }

    public function followUpReminder(Booking $booking): void
    {
        $phone = preg_replace('/\D+/', '', (string) $booking->customer_mobile);
        if (! $phone) {
            return;
        }

        $log = NotificationLog::query()->create([
            'project_id' => $booking->project_id,
            'channel' => 'whatsapp',
            'event' => 'follow_up_reminder',
            'to_phone' => $phone,
            'status' => 'queued',
            'payload' => [
                'booking_id' => $booking->id,
                'task' => $booking->next_follow_up_task,
            ],
        ]);

        $this->dispatchTemplate(
            $log->id,
            $phone,
            config('whatsapp.templates.follow_up_reminder'),
            [
                $booking->customer_name,
                $booking->next_follow_up_task ?? 'Follow-up',
                optional($booking->next_follow_up_at)?->toDateString() ?? '',
            ],
            $booking->project_id,
            null,
            $booking->id,
        );
    }

    private function dispatchTemplate(
        int $logId,
        string $phone,
        string $template,
        array $params,
        ?int $projectId,
        ?int $complaintId,
        ?int $bookingId,
    ): void {
        $job = new SendWhatsAppTemplateJob(
            $logId,
            $phone,
            $template,
            $params,
            $projectId,
            $complaintId,
            $bookingId,
        );

        // Dry-run / local: run inline. Production with WHATSAPP_ENABLED uses queue.
        if (config('whatsapp.enabled')) {
            dispatch($job);
        } else {
            dispatch_sync($job);
        }
    }
}
