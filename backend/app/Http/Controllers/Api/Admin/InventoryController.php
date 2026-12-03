<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\BranchProduct;
use App\Models\StockMovement;
use App\Support\BranchScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    /** Existencias de la sucursal; low=1 muestra solo lo que llegó al mínimo. */
    public function index(Request $request): JsonResponse
    {
        $rows = BranchProduct::query()->with('product:id,name')
            ->where('branch_id', BranchScope::resolve($request))
            ->when($request->boolean('low'), fn ($q) => $q->whereColumn('stock', '<=', 'min_stock'))
            ->orderBy('id')->cursorPaginate(100);

        return response()->json($rows);
    }

    /** Entrada (positiva) o salida (negativa) manual. Queda en el kardex con su motivo. */
    public function adjust(Request $request): JsonResponse
    {
        $branchId = BranchScope::resolve($request);
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'not_in:0', 'between:-10000,10000'],
            'reason' => ['required', 'string', 'max:255'],
            'min_stock' => ['sometimes', 'integer', 'min:0'],
            'is_available' => ['sometimes', 'boolean'],
        ]);

        $row = DB::transaction(function () use ($data, $branchId, $request) {
            $row = BranchProduct::firstOrCreate(['branch_id' => $branchId, 'product_id' => $data['product_id']]);
            $updated = BranchProduct::query()->whereKey($row->id)
                ->when($data['quantity'] < 0, fn ($q) => $q->where('stock', '>=', -$data['quantity']))
                ->increment('stock', $data['quantity'], array_intersect_key($data, ['min_stock' => 1, 'is_available' => 1]));
            if (! $updated) {
                throw new BusinessException('INSUFFICIENT_STOCK', 'La salida supera las existencias', 409);
            }
            StockMovement::create([
                'branch_id' => $branchId, 'product_id' => $data['product_id'], 'user_id' => $request->user()->id,
                'quantity' => $data['quantity'], 'reason' => $data['reason'],
            ]);

            return $row->refresh();
        });

        return response()->json(['data' => $row]);
    }

    /** Kardex: movimientos de la sucursal, del más reciente al más antiguo. */
    public function movements(Request $request): JsonResponse
    {
        return response()->json(StockMovement::query()
            ->where('branch_id', BranchScope::resolve($request))
            ->when($request->integer('product_id'), fn ($q, $id) => $q->where('product_id', $id))
            ->orderByDesc('id')->cursorPaginate(50));
    }
}
