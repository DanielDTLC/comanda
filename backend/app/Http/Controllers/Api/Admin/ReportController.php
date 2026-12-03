<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /** Ventas entregadas entre dos fechas locales (AAAA-MM-DD), máximo un año. */
    public function sales(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $tz = config('delivery.timezone');
        $from = Carbon::createFromFormat('Y-m-d', $data['from'], $tz)->startOfDay()->utc();
        $to = Carbon::createFromFormat('Y-m-d', $data['to'], $tz)->endOfDay()->utc();
        abort_if($from->diffInDays($to) > 366, 422, 'El rango máximo es de un año');

        $delivered = fn () => Order::query()->toBase()
            ->where('orders.status', OrderStatus::Delivered->value)
            ->whereBetween('orders.delivered_at', [$from, $to])
            ->when($data['branch_id'] ?? null, fn ($q, $id) => $q->where('orders.branch_id', $id));

        $minutes = DB::getDriverName() === 'pgsql'
            ? 'avg(extract(epoch from (delivered_at - created_at)) / 60)'
            : 'avg((julianday(delivered_at) - julianday(created_at)) * 1440)';

        $summary = $delivered()->selectRaw("count(*) as orders, coalesce(sum(total_cents), 0) as total_cents, coalesce(sum(tax_cents), 0) as tax_cents, {$minutes} as avg_minutes")->first();

        return response()->json(['data' => [
            'orders' => (int) $summary->orders,
            'total_cents' => (int) $summary->total_cents,
            'tax_cents' => (int) $summary->tax_cents,
            'average_minutes_to_deliver' => $summary->avg_minutes === null ? null : round((float) $summary->avg_minutes, 1),
            'by_payment_method' => $delivered()->groupBy('payment_method')
                ->selectRaw('payment_method, count(*) as orders, sum(total_cents) as total_cents')->get(),
            'top_products' => $delivered()->join('order_items', 'order_items.order_id', '=', 'orders.id')
                ->groupBy('order_items.product_id')
                ->selectRaw('order_items.product_id, max(order_items.name) as name, sum(order_items.quantity) as units, sum(order_items.total_cents) as total_cents')
                ->orderByDesc('units')->limit(10)->get(),
        ]]);
    }

    public function audit(Request $request): JsonResponse
    {
        return response()->json(AuditLog::query()
            ->when($request->integer('user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->orderByDesc('id')->cursorPaginate(50));
    }
}
