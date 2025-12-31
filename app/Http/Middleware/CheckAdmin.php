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
                'message' => 'Tidak terautentikasi'
            ], 401);
        }
        
        // Cek token abilities atau user role
        $token = $user->currentAccessToken();
        $abilities = $token->abilities ?? [];
        
        $isAdmin = in_array('admin', $abilities) || 
                   (isset($user->role) && $user->role === 'admin');
        
        if (!$isAdmin) {
            return response()->json([
                'success' => false,
                'message' => 'Akses hanya untuk admin'
            ], 403);
        }
        
        return $next($request);
    }
}