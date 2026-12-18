<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const DUREE_TOKEN_HEURES = 12;

    private function utilisateur(User $u): array
    {
        return ['id' => $u->id, 'nom' => $u->nom, 'email' => $u->email, 'role' => $u->role, 'id_responsable' => $u->id_responsable];
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $u = User::where('email', $request->validated('email'))->first();

        // Même message que l'email existe ou non : on ne révèle pas quels comptes existent
        if (! $u || ! Hash::check($request->validated('password'), $u->password)) {
            throw ValidationException::withMessages(['email' => ['Identifiants invalides.']]);
        }

        return response()->json([
            'token' => $u->createToken('tableau-de-bord', ['*'], now()->addHours(self::DUREE_TOKEN_HEURES))->plainTextToken,
            'token_type' => 'Bearer',
            'utilisateur' => $this->utilisateur($u),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function moi(Request $request): JsonResponse
    {
        $u = $request->user();

        return response()->json($this->utilisateur($u) + ['droits' => $u->droits()]);
    }
}
