<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\InvoicePdf;
use App\Services\InvoiceService;
use App\Support\BranchScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InvoiceController extends Controller
{
    /** Facturas de una sucursal, con la más reciente primero. */
    public function index(Request $request): JsonResponse
    {
        $page = Invoice::query()->where('branch_id', BranchScope::resolve($request))->with('order')->orderByDesc('issued_at')->orderByDesc('id')->cursorPaginate(50);

        return response()->json($page->through(fn (Invoice $i) => $i->summary() + [
            'id' => $i->id, 'buyer_name' => $i->buyer_name, 'buyer_id' => $i->buyer_id,
            'order_id' => $i->order->public_id, 'order_number' => $i->order->number(), 'total_cents' => $i->order->total_cents,
        ]));
    }

    /** Descarga la factura de un pedido: ?format=pdf (para leer o imprimir) o ?format=xml (firmada). */
    public function show(Request $request, string $order, InvoicePdf $pdf): Response
    {
        $format = $request->validate(['format' => ['nullable', 'in:pdf,xml']])['format'] ?? 'pdf';
        abort_if(in_array($request->user()->role, [UserRole::Driver, UserRole::Kitchen], true), 403);

        $order = Order::query()->visibleTo($request->user())->where('public_id', $order)->firstOrFail();
        $invoice = Invoice::query()->where('order_id', $order->id)->whereNotNull('xml')->firstOrFail();

        return $format === 'xml'
            ? response($invoice->xml, 200, ['Content-Type' => 'application/xml', 'Content-Disposition' => "attachment; filename=\"{$invoice->access_key}.xml\""])
            : response($pdf->render($invoice), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.InvoicePdf::filename($invoice).'"']);
    }

    /** Vuelve a generar y enviar una factura rechazada, con el mismo número. */
    public function retry(Invoice $invoice, InvoiceService $invoices): JsonResponse
    {
        return response()->json(['data' => $invoices->retry($invoice)->summary()]);
    }
}
