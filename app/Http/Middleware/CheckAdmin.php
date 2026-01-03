<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            // Cek user dari Sanctum
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 401);
            }
            
            // Cek jika user adalah Admin
            if ($user instanceof \App\Models\Admin) {
                $request->attributes->set('is_admin', true);
                return $next($request);
            }
            
            // Cek jika user adalah Karyawan dengan role admin
            if ($user instanceof \App\Models\Karyawan && $user->role === 'admin') {
                $request->attributes->set('is_admin', true);
                return $next($request);
            }
            
            // Cek token abilities
            if (method_exists($user, 'currentAccessToken')) {
                $token = $user->currentAccessToken();
                if ($token && in_array('admin', $token->abilities ?? [])) {
                    $request->attributes->set('is_admin', true);
                    return $next($request);
                }
            }
            
            return response()->json([
                'success' => false,
                'message' => 'Akses hanya untuk admin'
            ], 403);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication error: ' . $e->getMessage()
            ], 500);
        }
    }
}