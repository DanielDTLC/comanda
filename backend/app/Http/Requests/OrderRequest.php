<?php

namespace App\Http\Requests;

use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Rules\EcuadorianId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer'],
            'type' => ['required', Rule::enum(OrderType::class)],
            'address_id' => ['required_if:type,DELIVERY', 'nullable', 'integer'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'coupon_code' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
            'billing' => ['nullable', 'array:id_type,id_number,name,address,email'], // sin datos: consumidor final
            'billing.id_type' => ['required_with:billing', Rule::in(['04', '05', '06'])], // RUC, cédula, pasaporte
            'billing.id_number' => ['bail', 'required_with:billing', 'string', new EcuadorianId],
            'billing.name' => ['required_with:billing', 'string', 'max:300'],
            'billing.address' => ['nullable', 'string', 'max:300'],
            'billing.email' => ['nullable', 'email', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.option_ids' => ['nullable', 'array', 'max:20'],
            'items.*.option_ids.*' => ['integer', 'distinct'],
        ];
    }
}
