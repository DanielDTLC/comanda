<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashClose;
use App\Services\PaymentService;
use App\Support\BranchScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashCloseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(CashClose::query()
            ->where('branch_id', BranchScope::resolve($request))->orderByDesc('id')->cursorPaginate(50));
    }

    /** Cierre ciego: se envía el efectivo contado y la respuesta revela lo esperado y la diferencia. */
    public function store(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'counted_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $close = $payments->closeCash($request->user(), BranchScope::resolve($request), $data['counted_cents'], $data['notes'] ?? null);

        return response()->json(['data' => $close], 201);
    }
}
