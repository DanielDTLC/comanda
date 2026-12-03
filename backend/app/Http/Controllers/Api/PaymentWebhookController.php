<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    /**
     * Aviso de pago aprobado de la pasarela.
     * Cabeceras: X-Timestamp (segundos Unix) y X-Signature = HMAC-SHA256 de "timestamp.cuerpo".
     */
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        $this->verify($request);

        $data = $request->validate([
            'order_id' => ['required', 'string'],
            'reference' => ['required', 'string', 'max:100'],
            'amount_cents' => ['required', 'integer', 'min:1'],
        ]);
        $order = $payments->confirmCard($data['order_id'], $data['reference'], (int) $data['amount_cents']);

        return response()->json(['payment_status' => $order->payment_status]);
    }

    private function verify(Request $request): void
    {
        $secret = (string) config('delivery.payment_webhook_secret');
        $timestamp = (string) $request->header('X-Timestamp');
        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        // Sin secreto configurado se rechaza todo; un aviso viejo tampoco vale (evita que lo reenvien).
        if ($secret === '' || abs(time() - (int) $timestamp) > 300 || ! hash_equals($expected, (string) $request->header('X-Signature'))) {
            throw new BusinessException('INVALID_SIGNATURE', 'Firma inválida', 401);
        }
    }
}
