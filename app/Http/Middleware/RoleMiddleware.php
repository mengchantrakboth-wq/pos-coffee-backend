<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Allow the request only when the authenticated user's role_id is in the given list.
     * Usage: ->middleware('role:1,2')
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $user = $request->user() ?? auth('api')->user();
        $allowed = array_map('intval', $roles);

        if (! $user || ! in_array((int) $user->role_id, $allowed, true)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Forbidden',
                    'error'   => 'You do not have permission to perform this action',
                ], 403);
            }

            abort(403);
        }

        return $next($request);
    }
}
