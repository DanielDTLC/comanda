<?php

namespace App\Sri;

use App\Models\Invoice;

/** Clave de acceso de 49 digitos (ficha tecnica, tabla 1). Tambien es el numero de autorizacion. */
class AccessKey
{
    public static function for(Invoice $invoice, string $ruc): string
    {
        $body = $invoice->issued_at->copy()->setTimezone(config('delivery.timezone'))->format('dmY')
            .'01' // factura
            .$ruc
            .($invoice->mode === 'produccion' ? '2' : '1')
            .$invoice->establishment.$invoice->emission_point
            .$invoice->paddedSequential()
            .$invoice->numeric_code
            .'1'; // emision normal

        return $body.self::checkDigit($body);
    }

    /** Modulo 11 con factores 2 a 7 de derecha a izquierda; 11 se escribe 0 y 10 se escribe 1. */
    public static function checkDigit(string $digits): int
    {
        $sum = 0;
        foreach (str_split(strrev($digits)) as $i => $digit) {
            $sum += (int) $digit * (2 + $i % 6);
        }

        return match ($check = 11 - $sum % 11) {
            11 => 0,
            10 => 1,
            default => $check,
        };
    }
}
