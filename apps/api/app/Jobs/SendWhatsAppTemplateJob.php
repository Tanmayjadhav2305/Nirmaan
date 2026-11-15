<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\WhatsappContact;
use App\Models\WhatsappMessage;
use App\Services\WhatsApp\WhatsAppCloudClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendWhatsAppTemplateJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $notificationLogId,
        public string $toWaId,
        public string $templateName,
        public array $bodyParams = [],
        public ?int $projectId = null,
        public ?int $complaintId = null,
        public ?int $bookingId = null,
    ) {}

    public function handle(WhatsAppCloudClient $client): void
    {
        $log = NotificationLog::query()->find($this->notificationLogId);
        if (! $log) {
            return;
        }

        try {
            $contact = WhatsappContact::query()->firstOrCreate(
                ['wa_id' => preg_replace('/\D+/', '', $this->toWaId)],
                [
                    'project_id' => $this->projectId,
                    'display_phone' => $this->toWaId,
                    'opted_in' => true,
                    'opted_in_at' => now(),
                    'booking_id' => $this->bookingId,
                ],
            );

            $result = $client->sendTemplate($contact->wa_id, $this->templateName, $this->bodyParams);
            $messageId = $result['messages'][0]['id'] ?? null;

            WhatsappMessage::query()->create([
                'project_id' => $this->projectId,
                'whatsapp_contact_id' => $contact->id,
                'direction' => 'outbound',
                'wa_message_id' => $messageId,
                'type' => 'template',
                'template_name' => $this->templateName,
                'body' => implode(' | ', $this->bodyParams),
                'status' => ($result['dry_run'] ?? false) ? 'queued' : 'sent',
                'complaint_id' => $this->complaintId,
                'booking_id' => $this->bookingId,
                'matched' => true,
                'raw' => $result,
            ]);

            $log->update([
                'status' => ($result['dry_run'] ?? false) ? 'dry_run' : 'sent',
                'provider_message_id' => $messageId,
                'sent_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('WhatsApp template send failed', ['error' => $e->getMessage()]);
            $log->update([
                'status' => 'failed',
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
