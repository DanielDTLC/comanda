<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Coupon::query()->orderByDesc('id')->cursorPaginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['code' => strtoupper((string) $request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:30', 'unique:coupons'],
            'type' => ['required', 'in:PERCENT,FIXED'],
            'value' => ['required', 'integer', 'min:1', Rule::when($request->input('type') === 'PERCENT', 'max:100')],
            'min_subtotal_cents' => ['sometimes', 'integer', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        return response()->json(['data' => Coupon::create($data)], 201);
    }

    /** Solo se activa o desactiva: cambiar el valor alteraría promociones ya anunciadas. */
    public function update(Request $request, Coupon $coupon): JsonResponse
    {
        $coupon->update($request->validate(['is_active' => ['required', 'boolean']]));

        return response()->json(['data' => $coupon]);
    }
}
