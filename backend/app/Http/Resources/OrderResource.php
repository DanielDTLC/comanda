<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        // El repartidor ve los datos de contacto solo cuando la entrega ya es suya.
        $canSeeContact = $user->role !== UserRole::Driver || $this->driver_id === $user->id;

        $canSeeBilling = ! in_array($user->role, [UserRole::Driver, UserRole::Kitchen], true);

        return [
            'id' => $this->public_id,
            'number' => $this->number(),
            'branch_id' => $this->branch_id,
            'type' => $this->type,
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'customer' => $this->whenLoaded('customer', fn () => $canSeeContact ? $this->customer->only(['name', 'phone']) : null),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver?->only(['id', 'name', 'phone'])),
            'delivery_address' => $canSeeContact ? $this->delivery_address : null,
            'distance_km' => $this->distance_km,
            'subtotal_cents' => $this->subtotal_cents,
            'discount_cents' => $this->discount_cents,
            'delivery_fee_cents' => $this->delivery_fee_cents,
            'tax_cents' => $this->tax_cents,
            'total_cents' => $this->total_cents,
            'notes' => $this->notes,
            'billing' => $canSeeBilling ? $this->billing : null,
            'invoice' => $this->whenLoaded('invoice', fn () => $canSeeBilling ? $this->invoice?->summary() : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map->only(['product_id', 'name', 'quantity', 'unit_price_cents', 'total_cents', 'options'])),
            'history' => $this->whenLoaded('history', fn () => $this->history->map->only(['from_status', 'to_status', 'reason', 'created_at'])),
            'expires_at' => $this->expires_at,
            'delivered_at' => $this->delivered_at,
            'created_at' => $this->created_at,
        ];
    }
}
