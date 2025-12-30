<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;

class CheckCustomer
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Method 1: Using Auth::guard('customer')
        $user = Auth::guard('customer')->user();
        
        // Method 2: Using $request->user('customer')
        // $user = $request->user('customer');
        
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
        
        // Attach customer info to request
        $request->attributes->set('customer_id', $user->id_customer);
        $request->attributes->set('customer_name', $user->nama_lengkap);
        
        return $next($request);
    }
}