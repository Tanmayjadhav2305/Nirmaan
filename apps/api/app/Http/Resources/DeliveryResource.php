<?php

namespace App\Http\Resources;

use App\Models\Delivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Delivery */
class DeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'quantity' => (float) $this->quantity,
            'unit' => $this->unit,
            'vehicle_no' => $this->vehicle_no,
            'challan_no' => $this->challan_no,
            'remarks' => $this->remarks,
            'received_at' => $this->received_at?->toIso8601String(),
            'gps_inside_boundary' => $this->gps_inside_boundary,
            'gps_meta' => $this->gps_meta,
            'supplier' => $this->whenLoaded('supplier', fn () => [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
            ]),
            'material' => $this->whenLoaded('material', fn () => $this->material ? [
                'id' => $this->material->id,
                'name' => $this->material->name,
            ] : null),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line) => [
                'id' => $line->id,
                'material_id' => $line->material_id,
                'material' => $line->material ? ['id' => $line->material->id, 'name' => $line->material->name] : null,
                'quantity' => (float) $line->quantity,
                'unit' => $line->unit,
                'status' => $line->status,
                'rate' => $line->rate !== null ? (float) $line->rate : null,
                'amount' => $line->amount !== null ? (float) $line->amount : null,
                'suggested_rate' => isset($line->suggested_rate) ? (float) $line->suggested_rate : null,
                'billed_at' => $line->billed_at?->toIso8601String(),
            ])->values()),
            'unload_location' => $this->whenLoaded('unloadLocation', fn () => $this->unloadLocation ? [
                'id' => $this->unloadLocation->id,
                'name' => $this->unloadLocation->name,
            ] : null),
            'logger' => $this->whenLoaded('logger', fn () => [
                'id' => $this->logger->id,
                'name' => $this->logger->name,
            ]),
            'bill' => $this->whenLoaded('bills', fn () => ($bill = $this->bills->first()) ? [
                'id' => $bill->id,
                'bill_no' => $bill->bill_no,
                'status' => $bill->status,
            ] : null),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($a) => [
                'id' => $a->id,
                'type' => $a->type,
                'url' => $a->url,
                'meta' => $a->meta,
            ])->values()),
            'proof_count' => $this->whenCounted('attachments', $this->attachments_count ?? $this->attachments?->count()),
        ];
    }
}
