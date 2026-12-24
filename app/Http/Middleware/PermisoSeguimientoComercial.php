<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PermisoSeguimientoComercial
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        abort_unless($usuario && $usuario->puede('ventas', 'seguimiento_comercial', 'ver'), 403);

        if (!in_array($request->route()->getActionMethod(), ['index', 'show', 'anotaciones'], true)) {
            abort_unless($usuario->puede('ventas', 'seguimiento_comercial', 'crear'), 403);
        }

        return $next($request);
    }
}
