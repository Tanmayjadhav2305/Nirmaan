<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Delivery */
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
            'received_at' => $this->received_at?->toIso8601String(),
            'gps_inside_boundary' => $this->gps_inside_boundary,
            'gps_meta' => $this->gps_meta,
            'supplier' => $this->whenLoaded('supplier', fn () => [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
            ]),
            'material' => $this->whenLoaded('material', fn () => [
                'id' => $this->material->id,
                'name' => $this->material->name,
            ]),
            'unload_location' => $this->whenLoaded('unloadLocation', fn () => $this->unloadLocation ? [
                'id' => $this->unloadLocation->id,
                'name' => $this->unloadLocation->name,
            ] : null),
            'logger' => $this->whenLoaded('logger', fn () => [
                'id' => $this->logger->id,
                'name' => $this->logger->name,
            ]),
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
