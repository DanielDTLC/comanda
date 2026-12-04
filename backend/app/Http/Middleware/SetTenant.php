<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessException;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aislamiento multitenant: todas las sucursales comparten la base y cada fila lleva su branch_id.
 * Fija la sucursal del personal después de autenticar y antes de buscar los modelos de la ruta;
 * desde ahí el trait BelongsToBranch filtra cada consulta. La sucursal sale del usuario, nunca de lo que envía el cliente.
 */
class SetTenant
{
    public function __construct(private Tenant $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user->role->isBranchStaff()) {
            // Sin sucursal no hay aislamiento posible: se niega el acceso en lugar de mostrar todo
            $this->tenant->branchId = $user->branch_id
                ?? throw new BusinessException('NO_BRANCH', 'Tu cuenta no tiene una sucursal asignada', 403);
        }

        try {
            return $next($request);
        } finally {
            $this->tenant->branchId = null;
        }
    }
}
