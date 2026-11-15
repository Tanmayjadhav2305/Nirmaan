<?php

namespace App\Services\WhatsApp;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintEvent;
use App\Models\Project;
use App\Models\WhatsappContact;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class InboundWhatsAppHandler
{
    public function __construct(private WhatsAppCloudClient $client) {}

    public function handlePayload(array $payload): void
    {
        $entries = $payload['entry'] ?? [];
        foreach ($entries as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                foreach ($value['messages'] ?? [] as $message) {
                    $this->ingestMessage($value, $message);
                }
                foreach ($value['statuses'] ?? [] as $status) {
                    $this->ingestStatus($status);
                }
            }
        }
    }

    private function ingestMessage(array $value, array $message): void
    {
        $waId = (string) ($message['from'] ?? '');
        if ($waId === '') {
            return;
        }

        $profileName = $value['contacts'][0]['profile']['name'] ?? null;
        $project = Project::query()->where('is_active', true)->orderBy('id')->first();

        $contact = WhatsappContact::query()->firstOrCreate(
            ['wa_id' => $waId],
            [
                'project_id' => $project?->id,
                'display_phone' => $waId,
                'profile_name' => $profileName,
            ],
        );

        if ($profileName && ! $contact->profile_name) {
            $contact->update(['profile_name' => $profileName]);
        }

        $type = $message['type'] ?? 'text';
        $body = null;
        $mediaId = null;

        if ($type === 'text') {
            $body = $message['text']['body'] ?? null;
        } elseif ($type === 'image') {
            $mediaId = $message['image']['id'] ?? null;
            $body = $message['image']['caption'] ?? '[image]';
        } else {
            $body = '['.$type.']';
        }

        $booking = $this->matchBooking($waId, $project?->id);
        $matched = (bool) $booking;
        $complaint = null;

        if ($matched && $project) {
            $complaint = Complaint::query()->create([
                'project_id' => $project->id,
                'number' => $this->nextComplaintNumber($project->id),
                'booking_id' => $booking->id,
                'flat_id' => $booking->flat_id,
                'customer_name' => $booking->customer_name,
                'customer_mobile' => $booking->customer_mobile,
                'received_by' => 'WhatsApp',
                'type' => 'Other',
                'location' => null,
                'priority' => 'medium',
                'description' => $body ?: 'WhatsApp complaint (draft — review needed)',
                'status' => Complaint::STATUS_NEW,
                'fix_by' => now()->addDays(3)->toDateString(),
                'created_by' => $booking->created_by,
            ]);

            ComplaintEvent::query()->create([
                'complaint_id' => $complaint->id,
                'user_id' => null,
                'type' => 'created',
                'body' => 'Draft complaint from WhatsApp inbound.',
                'meta' => ['source' => 'whatsapp', 'wa_id' => $waId],
            ]);

            if ($mediaId && $this->client->enabled()) {
                $path = $this->downloadMedia($mediaId, $complaint->id);
                if ($path) {
                    ComplaintAttachment::query()->create([
                        'complaint_id' => $complaint->id,
                        'kind' => ComplaintAttachment::KIND_CUSTOMER,
                        'path' => $path,
                        'disk' => 'public',
                    ]);
                }
            }
        }

        WhatsappMessage::query()->create([
            'project_id' => $project?->id,
            'whatsapp_contact_id' => $contact->id,
            'direction' => 'inbound',
            'wa_message_id' => $message['id'] ?? null,
            'type' => $type,
            'body' => $body,
            'media_id' => $mediaId,
            'status' => 'received',
            'complaint_id' => $complaint?->id,
            'booking_id' => $booking?->id,
            'matched' => $matched,
            'raw' => $message,
        ]);

        if ($booking && ! $contact->booking_id) {
            $contact->update([
                'booking_id' => $booking->id,
                'project_id' => $project?->id,
                'opted_in' => true,
                'opted_in_at' => $contact->opted_in_at ?? now(),
            ]);
        }
    }

    private function ingestStatus(array $status): void
    {
        $id = $status['id'] ?? null;
        if (! $id) {
            return;
        }

        WhatsappMessage::query()
            ->where('wa_message_id', $id)
            ->update(['status' => $status['status'] ?? 'unknown']);
    }

    private function matchBooking(string $waId, ?int $projectId): ?Booking
    {
        $digits = preg_replace('/\D+/', '', $waId) ?? '';
        $last10 = substr($digits, -10);

        return Booking::query()
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->where(function ($q) use ($digits, $last10) {
                $q->where('customer_mobile', $digits)
                    ->orWhere('customer_mobile', 'like', '%'.$last10);
            })
            ->orderByDesc('id')
            ->first();
    }

    private function nextComplaintNumber(int $projectId): string
    {
        $last = Complaint::query()
            ->where('project_id', $projectId)
            ->orderByDesc('id')
            ->value('number');

        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return 'C-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private function downloadMedia(string $mediaId, int $complaintId): ?string
    {
        $meta = Http::withToken(config('whatsapp.token'))
            ->get('https://graph.facebook.com/'.config('whatsapp.graph_version').'/'.$mediaId);

        if (! $meta->successful()) {
            return null;
        }

        $url = $meta->json('url');
        if (! $url) {
            return null;
        }

        $bin = Http::withToken(config('whatsapp.token'))->get($url);
        if (! $bin->successful()) {
            return null;
        }

        $path = "complaints/{$complaintId}/wa_{$mediaId}.jpg";
        Storage::disk('public')->put($path, $bin->body());

        return $path;
    }
}
