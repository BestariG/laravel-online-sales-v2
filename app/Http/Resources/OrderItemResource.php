<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $unitPrice = (float) ($this->price ?? $this->unit_price ?? 0);
        $quantity = (int) ($this->quantity ?? $this->qty ?? 1);
        $subtotal = (float) ($this->subtotal ?? ($unitPrice * $quantity));

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product_name' => $this->product_name ?? $this->name ?? $this->whenLoaded('product', fn () => $this->product?->name),
            'sku' => $this->sku ?? $this->whenLoaded('product', fn () => $this->product?->sku),
            'price' => $unitPrice,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'product' => new ProductResource($this->whenLoaded('product')),
        ];
    }
}