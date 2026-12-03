<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/** Regla de negocio incumplida: respuesta JSON uniforme con un codigo estable para el cliente. */
class BusinessException extends Exception
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->errorCode], $this->status);
    }

    /** Es un resultado esperado, no un fallo: no ensucia el log de errores. */
    public function report(): void {}
}
