<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/** Comprueba el numero segun su tipo (tabla 6 del SRI): 04 RUC, 05 cedula, 06 pasaporte. */
class EcuadorianId implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ok = match ($this->data['billing']['id_type'] ?? null) {
            // El digito de control del RUC no se exige: los de sociedades recientes ya no lo cumplen.
            '04' => (bool) preg_match('/^\d{10}\d{2}[1-9]$/', (string) $value),
            '05' => self::isCedula((string) $value),
            '06' => (bool) preg_match('/^[A-Za-z0-9]{3,20}$/', (string) $value),
            default => false,
        };
        if (! $ok) {
            $fail('El número de identificación no es válido. Revisa el tipo y los dígitos.');
        }
    }

    /** Modulo 10: provincia 01 a 24 (o 30), tercer digito menor que 6 y digito verificador. */
    public static function isCedula(string $value): bool
    {
        if (! preg_match('/^(0[1-9]|1\d|2[0-4]|30)[0-5]\d{7}$/', $value)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $n = (int) $value[$i] * ($i % 2 === 0 ? 2 : 1);
            $sum += $n > 9 ? $n - 9 : $n;
        }

        return (10 - $sum % 10) % 10 === (int) $value[9];
    }
}
