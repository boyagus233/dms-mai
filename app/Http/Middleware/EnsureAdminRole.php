<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminRole
{
    /**
     * Restrict access to authenticated users who hold the ADM role.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('login');
        }

        $user->loadMissing('roles');
        if (!$user->hasRole('ADM')) {
            abort(403, 'Akses ditolak. Halaman ini khusus Administrator (ADM).');
        }

        return $next($request);
    }
}
