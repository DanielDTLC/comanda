<?php

namespace App\Support;

/**
 * Inquilino (tenant) de la petición en curso: la sucursal a la que pertenece el usuario.
 * Vacío significa sin límite de sucursal: administración, auditoría, clientes, consola y cola.
 */
class Tenant
{
    public ?int $branchId = null;
}
