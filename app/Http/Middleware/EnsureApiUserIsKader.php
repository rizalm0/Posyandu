<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiUserIsKader
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isKader()) {
            return response()->json([
                'message' => 'Akses ditolak. API ini hanya untuk akun kader.',
            ], 403);
        }

        if (! $user->isActive()) {
            return response()->json([
                'message' => 'Akun Anda sedang tidak aktif. Hubungi kader Posyandu.',
            ], 403);
        }

        return $next($request);
    }
}
