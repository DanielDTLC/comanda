<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessException;
use App\Models\CardAttempt;
use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Boton de pago de PayPhone por redireccion. El cliente paga en la pagina de PayPhone: los datos de la tarjeta
 * nunca pasan por aqui. Si no confirmamos en 5 minutos, PayPhone devuelve el dinero solo.
 */
class PayphoneGateway
{
    public function __construct(private PaymentService $payments) {}

    public static function isConfigured(): bool
    {
        return config('services.payphone.token') && config('services.payphone.store_id');
    }

    /** Prepara el cobro y devuelve la pagina de PayPhone a la que se envia al cliente. */
    public function start(Order $order): string
    {
        if (! self::isConfigured()) {
            throw new BusinessException('GATEWAY_UNAVAILABLE', 'El pago con tarjeta no está disponible en este momento', 503);
        }
        if (! $this->isPayable($order)) {
            throw new BusinessException('NOT_PAYABLE', 'Este pedido ya no espera un pago con tarjeta', 409);
        }

        $attempt = CardAttempt::create(['order_id' => $order->id, 'client_tx_id' => Str::upper(Str::random(15))]);

        try {
            $response = $this->http()->post('/api/button/Prepare', [
                'amount' => $order->total_cents,
                'amountWithTax' => $order->total_cents - $order->tax_cents,
                'tax' => $order->tax_cents,
                'currency' => 'USD',
                'storeId' => config('services.payphone.store_id'),
                'clientTransactionId' => $attempt->client_tx_id,
                'reference' => 'Pedido '.$order->number(),
                'responseUrl' => route('payments.payphone.return'),
                'cancellationUrl' => url("/pedidos/{$order->public_id}?pago=cancelado"),
                'timeZone' => -5,
            ])->throw();
        } catch (ConnectionException|RequestException $e) {
            report($e);
            throw new BusinessException('GATEWAY_ERROR', 'No pudimos abrir la página de pago. Inténtalo de nuevo en un momento.', 502);
        }

        return $response->json('payWithCard') ?? throw new BusinessException('GATEWAY_ERROR', 'PayPhone no devolvió la página de pago', 502);
    }

    /**
     * El cliente vuelve de PayPhone. No se confia en la URL: el resultado se pregunta a PayPhone.
     * Lanza una excepcion de red si no responde, para reintentarlo en la cola.
     */
    public function confirm(CardAttempt $attempt): CardAttempt
    {
        // Pedido cancelado o ya pagado con otro intento: al no confirmar, PayPhone devuelve el dinero solo.
        if ($attempt->status !== 'PREPARED' || ! $attempt->transaction_id || ! $this->isPayable($attempt->order()->sole())) {
            return $attempt;
        }

        $response = $this->http()->post('/api/button/V2/Confirm', ['id' => (int) $attempt->transaction_id, 'clientTxId' => $attempt->client_tx_id]);
        if ($response->serverError()) {
            $response->throw();
        }

        $isOurs = $response->json('clientTransactionId') === $attempt->client_tx_id;
        if (! $response->ok() || ! $isOurs || $response->json('statusCode') !== 3) {
            $attempt->update(['status' => 'DECLINED']);

            return $attempt;
        }

        $this->payments->confirmCard($attempt->order->public_id, 'PP-'.$attempt->transaction_id, (int) $response->json('amount'), $response->json('cardType'));
        $attempt->update(['status' => 'APPROVED']);

        return $attempt;
    }

    private function isPayable(Order $order): bool
    {
        return $order->payment_method === PaymentMethod::Card && $order->status === OrderStatus::Pending && $order->payment_status === PaymentStatus::Pending;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.payphone.url'))->withToken(config('services.payphone.token'))->acceptJson()->connectTimeout(5)->timeout(15);
    }
}
