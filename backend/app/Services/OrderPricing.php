<?php

namespace App\Services;

use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Exceptions\BusinessException;
use App\Models\Address;
use App\Models\Branch;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;

/** Calcula el pedido en el servidor (RN-01). El cliente solo envia que quiere, nunca cuanto cuesta. */
class OrderPricing
{
    /**
     * @param  array<string, mixed>  $data  datos ya validados por OrderRequest
     * @return array{branch: Branch, coupon: ?Coupon, address: ?array<string, mixed>, items: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function calculate(User $customer, array $data): array
    {
        $branch = Branch::query()->where('is_active', true)->find($data['branch_id'])
            ?? throw new BusinessException('BRANCH_UNAVAILABLE', 'La sucursal no está disponible');

        if (! $branch->isOpenAt(now())) {
            throw new BusinessException('BRANCH_CLOSED', "La sucursal atiende de {$branch->opens_at} a {$branch->closes_at}", 409);
        }

        if ($data['payment_method'] === PaymentMethod::Card->value && ! self::acceptsCards()) {
            throw new BusinessException('CARD_UNAVAILABLE', 'Por ahora no recibimos pagos con tarjeta');
        }

        $items = $this->items($data['items']);
        $subtotal = array_sum(array_column($items, 'total_cents'));

        [$address, $distance, $fee] = $data['type'] === OrderType::Delivery->value
            ? $this->delivery($branch, $customer, (int) $data['address_id'])
            : [null, null, 0];

        $coupon = $this->coupon($data['coupon_code'] ?? null, $subtotal);
        $discount = $coupon?->discountFor($subtotal) ?? 0;

        // RN-03: IVA sobre (subtotal - descuento + envio), todo en centavos enteros
        $taxable = $subtotal - $discount + $fee;
        $rate = config('delivery.tax_rate');
        $tax = (int) round($taxable * $rate / 100);

        $limit = config('services.sri.final_consumer_limit_cents');
        if (empty($data['billing']) && $taxable + $tax > $limit) {
            throw new BusinessException('BILLING_REQUIRED', 'Las compras de más de $'.intdiv($limit, 100).' necesitan tus datos para la factura');
        }

        return [
            'branch' => $branch,
            'coupon' => $coupon,
            'address' => $address,
            'items' => $items,
            'totals' => [
                'distance_km' => $distance,
                'subtotal_cents' => $subtotal,
                'discount_cents' => $discount,
                'delivery_fee_cents' => $fee,
                'tax_cents' => $tax,
                'tax_rate' => $rate,
                'total_cents' => $taxable + $tax,
            ],
        ];
    }

    /** Con tarjeta se paga por PayPhone, por una pasarela propia que avise firmado o, en local, simulado. */
    public static function acceptsCards(): bool
    {
        return PayphoneGateway::isConfigured() || config('delivery.payment_webhook_secret') || app()->environment('local', 'testing');
    }

    private function items(array $requested): array
    {
        $products = Product::query()
            ->whereIn('id', array_column($requested, 'product_id'))->where('is_active', true)
            ->with(['options' => fn ($q) => $q->where('is_active', true)])
            ->get()->keyBy('id');

        return array_map(function (array $row) use ($products) {
            $product = $products->get($row['product_id'])
                ?? throw new BusinessException('PRODUCT_UNAVAILABLE', "El producto {$row['product_id']} no está disponible");

            $optionIds = $row['option_ids'] ?? [];
            $options = $product->options->whereIn('id', $optionIds)->values();
            if ($options->count() !== count($optionIds)) {
                throw new BusinessException('OPTION_UNAVAILABLE', "Un extra elegido no está disponible para {$product->name}");
            }

            $unit = $product->price_cents + $options->sum('price_cents');

            return [
                'product_id' => $product->id,
                'name' => $product->name,
                'unit_price_cents' => $unit,
                'quantity' => (int) $row['quantity'],
                'options' => $options->map->only(['id', 'name', 'price_cents'])->all(),
                'total_cents' => $unit * (int) $row['quantity'],
            ];
        }, $requested);
    }

    private function delivery(Branch $branch, User $customer, int $addressId): array
    {
        $address = Address::query()->where('user_id', $customer->id)->find($addressId)
            ?? throw new BusinessException('ADDRESS_NOT_FOUND', 'La dirección no existe en tu cuenta');

        $km = $branch->distanceKmTo($address->lat, $address->lng);
        if ($km > $branch->delivery_radius_km) {
            throw new BusinessException('OUT_OF_COVERAGE', "La dirección está a {$km} km; la sucursal cubre hasta {$branch->delivery_radius_km} km");
        }

        return [$address->only(['label', 'line', 'reference', 'lat', 'lng']), $km, $branch->deliveryFeeCents($km)];
    }

    private function coupon(?string $code, int $subtotal): ?Coupon
    {
        if (! $code) {
            return null;
        }

        $coupon = Coupon::query()->where('code', strtoupper($code))->where('is_active', true)->first();
        if (! $coupon || $coupon->starts_at?->isFuture() || $coupon->ends_at?->isPast()) {
            throw new BusinessException('COUPON_INVALID', 'El cupón no existe o no está vigente');
        }
        if ($subtotal < $coupon->min_subtotal_cents) {
            throw new BusinessException('COUPON_MINIMUM', 'El pedido no alcanza el mínimo del cupón');
        }

        return $coupon;
    }
}
