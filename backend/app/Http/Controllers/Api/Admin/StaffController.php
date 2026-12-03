<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StaffController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(User::query()->where('role', '!=', UserRole::Customer)->orderBy('id')->cursorPaginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
            'role' => ['required', Rule::enum(UserRole::class)->except([UserRole::Customer])],
            'branch_id' => ['required_if:role,CASHIER,KITCHEN,DRIVER', 'nullable', 'integer', 'exists:branches,id'],
        ]);

        return response()->json(['data' => User::create($data)], 201);
    }

    /** Activa o desactiva. Al desactivar se cierran todas sus sesiones al instante. */
    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        if ($user->is($request->user())) {
            throw new BusinessException('SELF_CHANGE', 'No puedes desactivar tu propia cuenta', 409);
        }

        $user->update($data);
        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        return response()->json(['data' => $user]);
    }
}
