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
        $user = $request->user();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Tidak terautentikasi.',
                'error_code' => 'ACCESS_DENIED'
            ], 403);
        }
        
        // Check token abilities untuk admin
        $token = $user->currentAccessToken();
        $abilities = $token->abilities ?? [];
        
        if (!in_array('admin', $abilities)) {
            // Cek jika ini karyawan dengan role admin
            if (isset($user->role) && $user->role === 'admin') {
                // Karyawan dengan role admin diizinkan
                $request->attributes->set('karyawan_admin_id', $user->id_karyawan);
                return $next($request);
            }
            
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya admin yang dapat mengakses.',
                'error_code' => 'ACCESS_DENIED_ADMIN'
            ], 403);
        }
        
        $request->attributes->set('admin_id', $user->id_admin ?? null);
        
        return $next($request);
    }
}