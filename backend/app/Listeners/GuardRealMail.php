<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mime\Address;

/**
 * Cuida los envios reales (Gmail o Brevo): no escribe a las cuentas de prueba, que no existen y dañarian la reputacion
 * del remitente, y limita los correos al dia para que nadie use el sistema para llenar un buzon ajeno.
 */
class GuardRealMail
{
    /** Devolver false cancela el envio. */
    public function handle(MessageSending $event): ?false
    {
        if (! in_array(config('mail.default'), ['google', 'brevo'], true)) {
            return null;
        }

        $to = array_map(fn (Address $a) => strtolower($a->getAddress()), $event->message->getTo());
        foreach ($to as $address) {
            if (preg_match('/(\.test|\.example|\.invalid|\.localhost|@example\.(com|net|org))$/', $address)) {
                return false;
            }
        }

        $limits = ['mail:total' => config('services.mail_limits.daily')];
        foreach ($to as $address) {
            $limits["mail:{$address}"] = config('services.mail_limits.per_recipient');
        }
        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                Log::warning('Correo no enviado: se alcanzó el límite diario', ['limite' => $key === 'mail:total' ? 'total' : 'por destinatario']);

                return false;
            }
        }
        foreach (array_keys($limits) as $key) {
            RateLimiter::hit($key, 86400);
        }

        return null;
    }
}
