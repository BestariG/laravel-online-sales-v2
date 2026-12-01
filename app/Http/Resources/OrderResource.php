<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $itemsRelation = $this->resource->relationLoaded('items')
            ? $this->items
            : ($this->resource->relationLoaded('orderItems') ? $this->orderItems : null);

        return [
            'id' => $this->id,
            'order_number' => $this->order_number ?? $this->code ?? $this->invoice_number ?? null,
            'status' => $this->status,
            'payment_status' => $this->payment_status ?? null,
            'payment_method' => $this->payment_method ?? null,
            'courier' => $this->courier ?? $this->shipping_courier ?? null,
            'shipping_service' => $this->shipping_service ?? null,
            'shipping_address' => $this->shipping_address ?? $this->address ?? null,
            'recipient_name' => $this->recipient_name ?? $this->whenLoaded('user', fn () => $this->user?->name),
            'recipient_phone' => $this->recipient_phone ?? $this->phone ?? null,
            'subtotal' => (float) ($this->subtotal ?? 0),
            'shipping_cost' => (float) ($this->shipping_cost ?? 0),
            'total_amount' => (float) ($this->total_amount ?? $this->total ?? 0),
            'notes' => $this->notes ?? null,
            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                ];
            }),
            'items' => $itemsRelation ? OrderItemResource::collection($itemsRelation) : [],
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}