<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashClose;
use App\Services\PaymentService;
use App\Support\BranchScope;
use App\Support\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CashCloseController extends Controller
{
    /** Cierres de una sucursal, con el más reciente primero. Caja solo ve los de la suya. */
    public function index(Request $request): JsonResponse
    {
        $page = CashClose::query()->where('branch_id', BranchScope::resolve($request))
            ->with('user')->withCount('payments')->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(20);

        return response()->json($page->through(fn (CashClose $c) => $c->summary()));
    }

    /** Documento del cierre en PDF, con los cobros que incluyó y espacio para firmas. */
    public function pdf(Request $request, CashClose $close): Response
    {
        $user = $request->user();
        abort_if($user->role->isBranchStaff() && $user->branch_id !== $close->branch_id, 404);

        $close->load(['branch', 'user', 'payments' => fn ($q) => $q->orderBy('id'), 'payments.order', 'payments.user']);
        $previous = CashClose::query()->where('branch_id', $close->branch_id)->where('created_at', '<', $close->created_at)->latest()->first();

        return response(Pdf::render('pdf.cash-close', compact('close', 'previous'), "Cierre de caja {$close->number()}"), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"Cierre-{$close->number()}.pdf\"",
        ]);
    }

    /** Cierre ciego: se envía el efectivo contado y la respuesta revela lo esperado y la diferencia. */
    public function store(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'counted_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $close = $payments->closeCash($request->user(), BranchScope::resolve($request), $data['counted_cents'], $data['notes'] ?? null);

        return response()->json(['data' => $close->loadCount('payments')->summary()], 201);
    }
}
