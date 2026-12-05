<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak terautentikasi atau akun dinonaktifkan.',
            ], 401);
        }

        if ($user->hasRole('super_admin')) {
            return $next($request);
        }

        if (! $user->hasAnyRole($roles)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses peran untuk tindakan ini.',
            ], 403);
        }

        return $next($request);
    }
}
