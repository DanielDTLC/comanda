<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $guarded = ['id'];

    /** Si no se indica el establecimiento del SRI, se numera como la sucursal: 001, 002... */
    protected static function booted(): void
    {
        static::created(function (Branch $branch) {
            if (! $branch->sri_establishment) {
                $branch->update(['sri_establishment' => str_pad((string) $branch->id, 3, '0', STR_PAD_LEFT)]);
            }
        });
    }

    protected $attributes = ['sri_establishment' => null, 'sri_emission_point' => '001'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'delivery_radius_km' => 'float', 'is_active' => 'boolean'];
    }

    /** Admite horarios que cruzan la medianoche (18:00 a 02:00). */
    public function isOpenAt(CarbonInterface $moment): bool
    {
        $time = $moment->copy()->setTimezone(config('delivery.timezone'))->format('H:i');

        return $this->opens_at <= $this->closes_at
            ? $time >= $this->opens_at && $time < $this->closes_at
            : $time >= $this->opens_at || $time < $this->closes_at;
    }

    /** Distancia en linea recta (Haversine). */
    public function distanceKmTo(float $lat, float $lng): float
    {
        $dLat = deg2rad($lat - $this->lat);
        $dLng = deg2rad($lng - $this->lng);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($this->lat)) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;

        return round(6371 * 2 * asin(min(1, sqrt($a))), 2);
    }

    public function deliveryFeeCents(float $km): int
    {
        return $this->delivery_base_cents + (int) round($km * $this->delivery_per_km_cents);
    }
}
