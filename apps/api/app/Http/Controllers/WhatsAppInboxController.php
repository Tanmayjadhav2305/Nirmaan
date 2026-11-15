<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\NotificationLog;
use App\Models\Role;
use App\Models\WhatsappMessage;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WhatsAppInboxController extends Controller
{
    public function unmatched(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $rows = WhatsappMessage::query()
            ->with('contact')
            ->where('project_id', $project->id)
            ->where('direction', 'inbound')
            ->where('matched', false)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (WhatsappMessage $m) => [
                'id' => $m->id,
                'body' => $m->body,
                'type' => $m->type,
                'wa_id' => $m->contact?->wa_id,
                'profile_name' => $m->contact?->profile_name,
                'created_at' => $m->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function link(Request $request, WhatsappMessage $message): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($message->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'booking_id' => [
                'required',
                Rule::exists('bookings', 'id')->where('project_id', $project->id),
            ],
        ]);

        $booking = Booking::query()->findOrFail($data['booking_id']);

        $complaint = Complaint::query()->create([
            'project_id' => $project->id,
            'number' => $this->nextNumber($project->id),
            'booking_id' => $booking->id,
            'flat_id' => $booking->flat_id,
            'customer_name' => $booking->customer_name,
            'customer_mobile' => $booking->customer_mobile,
            'received_by' => 'WhatsApp',
            'type' => 'Other',
            'priority' => 'medium',
            'description' => $message->body ?: 'Linked from WhatsApp inbox',
            'status' => Complaint::STATUS_NEW,
            'fix_by' => now()->addDays(3)->toDateString(),
            'created_by' => $user->id,
        ]);

        $message->update([
            'matched' => true,
            'booking_id' => $booking->id,
            'complaint_id' => $complaint->id,
        ]);

        $message->contact?->update([
            'booking_id' => $booking->id,
            'opted_in' => true,
            'opted_in_at' => now(),
        ]);

        return response()->json([
            'data' => [
                'message_id' => $message->id,
                'complaint_id' => $complaint->id,
                'complaint_number' => $complaint->number,
            ],
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $rows = NotificationLog::query()
            ->where('project_id', $project->id)
            ->where('channel', 'whatsapp')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $rows]);
    }

    private function nextNumber(int $projectId): string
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
}
