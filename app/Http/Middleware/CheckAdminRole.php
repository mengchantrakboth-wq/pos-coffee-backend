<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckAdminRole
{
    public function handle(Request $request, Closure $next)
    {
        // Only super_admin (role_id = 1) and manager (role_id = 2) can create accounts
        $allowedRoles = [1, 2];
        $user = $request->user() ?? auth('api')->user();

        if (! $user || ! in_array((int) $user->role_id, $allowedRoles, true)) {
            return response()->json([
                'message' => 'Forbidden',
                'error'   => 'Unauthorized - Only admins can create accounts',
            ], 403);
        }

        return $next($request);
    }
}
