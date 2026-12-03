<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Sucursal sobre la que opera la peticion. El personal queda atado a la suya aunque envie otra. */
class BranchScope
{
    public static function resolve(Request $request): int
    {
        $user = $request->user();

        return $user->role->isBranchStaff()
            ? $user->branch_id
            : (int) $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id']])['branch_id'];
    }
}
