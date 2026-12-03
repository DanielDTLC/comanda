<?php

namespace App\Services;

use App\Models\BranchProduct;
use App\Models\Category;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * El menu cambia poco y se lee mucho: va en cache. La disponibilidad cambia con cada pedido: se lee en vivo.
 * Separarlos evita invalidar todo el menu cada vez que se vende algo.
 */
class CatalogService
{
    private const VERSION_KEY = 'catalog:version';

    /** @return list<array<string, mixed>> */
    public function menuForBranch(int $branchId): array
    {
        $available = BranchProduct::query()
            ->where('branch_id', $branchId)->where('is_available', true)->where('stock', '>', 0)
            ->pluck('product_id')->flip();

        return array_map(function (array $category) use ($available) {
            $category['products'] = array_map(
                fn (array $p) => $p + ['available' => $available->has($p['id'])],
                $category['products'],
            );

            return $category;
        }, $this->menu());
    }

    /**
     * flexible(): pasado el tiempo "fresco" responde con el dato anterior y lo recalcula despues de enviar
     * la respuesta, asi ningun cliente paga el costo de regenerar el menu.
     */
    public function menu(): array
    {
        return Cache::flexible(
            'catalog:menu:'.Cache::get(self::VERSION_KEY, '0'),
            [config('delivery.catalog_fresh_seconds'), config('delivery.catalog_stale_seconds')],
            fn () => Category::query()
                ->where('is_active', true)
                ->with(['products' => fn ($q) => $q->where('is_active', true)->orderBy('name')->with(
                    ['options' => fn ($o) => $o->where('is_active', true)->orderBy('id')]
                )])
                ->orderBy('position')->orderBy('id')->get()
                ->map(fn (Category $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'products' => $c->products->map(fn ($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'description' => $p->description,
                        'price_cents' => $p->price_cents,
                        'image_url' => $p->image_url,
                        'options' => $p->options->map->only(['id', 'name', 'price_cents'])->all(),
                    ])->all(),
                ])->all(),
        );
    }

    /** Cambiar la version deja inservibles todas las copias anteriores sin borrar claves una por una. */
    public function invalidate(): void
    {
        Cache::forever(self::VERSION_KEY, (string) Str::ulid());
    }
}
