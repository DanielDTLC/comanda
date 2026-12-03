<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    /** Registro de clientes. El personal lo crea el administrador. */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
        ]);

        return $this->session(User::create($data), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::query()->where('email', $data['email'])->first();

        // Se compara siempre contra un hash: el tiempo de respuesta no revela si el correo existe.
        static $dummy;
        $valid = Hash::check($data['password'], $user->password ?? $dummy ??= Hash::make('sin-usuario'));

        if (! $user || ! $valid || ! $user->is_active) {
            throw new BusinessException('INVALID_CREDENTIALS', 'Correo o clave incorrectos', 401);
        }

        return $this->session($user, 200);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($request->user())]);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function session(User $user, int $status): JsonResponse
    {
        return response()->json([
            'token' => $user->createToken('api')->plainTextToken,
            'expires_in_minutes' => config('sanctum.expiration'),
            'user' => $this->present($user),
        ], $status);
    }

    private function present(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'phone', 'role', 'branch_id']);
    }
}
