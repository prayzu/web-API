<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Laravel\Sanctum\Sanctum;

class CheckCustomer
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('customer'); // Specify guard
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya customer yang dapat mengakses.',
                'error_code' => 'ACCESS_DENIED_CUSTOMER'
            ], 403);
        }
        
        if ($user->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'message' => 'Akun customer tidak aktif.',
                'error_code' => 'CUSTOMER_INACTIVE'
            ], 403);
        }
        
        return $next($request);
    }
}