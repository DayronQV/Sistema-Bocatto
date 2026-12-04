<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    /**
     * Comprueba los permisos en el servidor, aunque se intente abrir una URL manualmente.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if ($request->user() === null || ! in_array($request->user()->role, $roles, true)) {
            abort(403, 'No tienes permisos para realizar esta operación.');
        }

        return $next($request);
    }
}
