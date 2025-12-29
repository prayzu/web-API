<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckKaryawan
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('karyawan'); // Specify guard
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya karyawan yang dapat mengakses.',
                'error_code' => 'ACCESS_DENIED_KARYAWAN'
            ], 403);
        }
        
        if ($user->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'message' => 'Akun karyawan tidak aktif.',
                'error_code' => 'KARYAWAN_INACTIVE'
            ], 403);
        }
        
        $request->attributes->set('karyawan_role', $user->role);
        $request->attributes->set('karyawan_id', $user->id_karyawan);
        
        return $next($request);
    }
}