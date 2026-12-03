<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\CatalogService;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function branches(): JsonResponse
    {
        return response()->json([
            'data' => Branch::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Branch $b) => $b->only(['id', 'name', 'address', 'phone', 'lat', 'lng', 'opens_at', 'closes_at', 'delivery_radius_km'])
                    + ['is_open' => $b->isOpenAt(now())]),
        ]);
    }

    /** Menú de la sucursal con la disponibilidad actual. Responde 304 si el cliente ya tiene la última versión (ETag). */
    public function menu(int $branch, CatalogService $catalog): JsonResponse
    {
        abort_unless(Branch::query()->whereKey($branch)->where('is_active', true)->exists(), 404);

        return response()->json(['data' => $catalog->menuForBranch($branch)]);
    }
}
