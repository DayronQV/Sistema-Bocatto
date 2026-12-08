<?php

namespace App\Http\Controllers;

use App\Http\Resources\PlatformAdminResource;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\AccessTokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Informa qué tipo de token hay en el dominio central y gestiona el cierre de sesión del superadministrador. */
class PlatformSessionController extends Controller
{
    /** Permite al frontend elegir la pantalla sin provocar errores 401 al visitante sin token. */
    public function scope(): JsonResponse
    {
        $account = Auth::guard('sanctum')->user();

        $scope = match (true) {
            $account instanceof PlatformAdmin && $account->is_active => 'platform',
            $account instanceof User && $account->is_active => 'business',
            default => null,
        };

        return response()->json(['data' => ['scope' => $scope]])->header('Cache-Control', 'no-store, private');
    }

    public function me(Request $request): PlatformAdminResource
    {
        return new PlatformAdminResource($request->user());
    }

    public function logout(Request $request, AccessTokens $tokens): JsonResponse
    {
        $tokens->revokeCurrent($request->user());

        return response()->json(['data' => ['message' => 'Sesión cerrada correctamente.']]);
    }
}
