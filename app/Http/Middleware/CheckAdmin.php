<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdmin
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Coba dulu dari admin guard
        $adminUser = $request->user('admin');
        
        // Jika admin langsung akses
        if ($adminUser) {
            return $next($request);
        }
        
        // Coba dari karyawan guard (karyawan dengan role admin)
        $karyawanUser = $request->user('karyawan');
        if ($karyawanUser && $karyawanUser->role === 'admin') {
            return $next($request);
        }
        
        return response()->json([
            'success' => false,
            'message' => 'Akses ditolak. Hanya admin yang dapat mengakses.',
            'error_code' => 'ACCESS_DENIED_ADMIN'
        ], 403);
    }
}