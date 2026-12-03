<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ConfirmCardAttempt;
use App\Models\CardAttempt;
use App\Models\Order;
use App\Services\PayphoneGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CardPaymentController extends Controller
{
    public function __construct(private PayphoneGateway $gateway) {}

    /** Devuelve la página de PayPhone donde el cliente paga su pedido. */
    public function start(Request $request, string $order): JsonResponse
    {
        $order = Order::query()->visibleTo($request->user())->where('public_id', $order)->firstOrFail();

        return response()->json(['url' => $this->gateway->start($order)]);
    }

    /** Regreso desde PayPhone. Funciona aunque la sesión del cliente haya vencido: el pago se verifica con PayPhone. */
    public function return(Request $request): RedirectResponse
    {
        $attempt = CardAttempt::query()->with('order')->where('client_tx_id', (string) $request->query('clientTransactionId'))->firstOrFail();

        if ($attempt->status === 'PREPARED' && ctype_digit((string) $request->query('id')) && (int) $request->query('id') > 0) {
            $attempt->update(['transaction_id' => (string) $request->query('id')]);
            try {
                $this->gateway->confirm($attempt);
            } catch (ConnectionException|RequestException $e) {
                report($e);
                ConfirmCardAttempt::dispatch($attempt->id);

                return redirect("/pedidos/{$attempt->order->public_id}?pago=verificando");
            }
        }

        $result = match ($attempt->status) {
            'APPROVED' => 'aprobado',
            'DECLINED' => 'rechazado',
            default => 'cancelado',
        };

        return redirect("/pedidos/{$attempt->order->public_id}?pago={$result}");
    }
}
