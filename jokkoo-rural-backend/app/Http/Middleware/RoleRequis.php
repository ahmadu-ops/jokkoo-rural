<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Usage : ->middleware(RoleRequis::class.':admin') ou ':admin,secretaire' */
class RoleRequis
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! $request->user() || ! in_array($request->user()->role, $roles, true)) {
            throw new AccessDeniedHttpException('Action non autorisée pour votre rôle');
        }

        return $next($request);
    }
}
