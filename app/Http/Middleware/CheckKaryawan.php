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
        $user = $request->user();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Tidak terautentikasi.',
                'error_code' => 'ACCESS_DENIED'
            ], 403);
        }
        
        $token = $user->currentAccessToken();
        $abilities = $token->abilities ?? [];
        
        // Izinkan karyawan atau admin
        if (!in_array('karyawan', $abilities) && !in_array('admin', $abilities)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya karyawan atau admin yang dapat mengakses.',
                'error_code' => 'ACCESS_DENIED_KARYAWAN_ADMIN'
            ], 403);
        }
        
        // Untuk karyawan (bukan admin), cek status aktif
        if (in_array('karyawan', $abilities) && !in_array('admin', $abilities)) {
            if ($user->status !== 'aktif') {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun karyawan tidak aktif.',
                    'error_code' => 'KARYAWAN_INACTIVE'
                ], 403);
            }
        }
        
        // Set attributes
        if (in_array('karyawan', $abilities) && isset($user->id_karyawan)) {
            $request->attributes->set('karyawan_role', $user->role);
            $request->attributes->set('karyawan_id', $user->id_karyawan);
            $request->attributes->set('is_admin_role', $user->role === 'admin');
        } elseif (in_array('admin', $abilities)) {
            $request->attributes->set('admin_id', $user->id_admin ?? null);
            $request->attributes->set('is_admin_user', true);
        }
        
        return $next($request);
    }
}