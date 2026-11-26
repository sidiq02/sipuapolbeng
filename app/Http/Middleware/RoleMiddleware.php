<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batasi route ke peran tertentu.
 *
 * Contoh: ->middleware('role:admin') atau ->middleware('role:perencanaan,wadir').
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        // Daftar peran yang diizinkan datang dari middleware route (mis.
        // role:perencanaan,wadir,spi,direktur). Pengguna tanpa peran yang
        // cocok diarahkan ke 403 dengan pesan seragam; peran yang terdaftar
        // (termasuk Perencanaan) tetap diteruskan.
        $diizinkan = $user !== null
            && $roles !== []
            && $user->hasRole(...$roles);

        if (! $diizinkan) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
