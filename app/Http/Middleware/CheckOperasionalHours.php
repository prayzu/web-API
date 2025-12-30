<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Carbon\Carbon;

class CheckOperasionalHours
{
    public function handle(Request $request, Closure $next, $type = 'offline')
    {
        $now = Carbon::now();
        $hour = $now->hour;
        $dayOfWeek = $now->dayOfWeek; // 0=Minggu, 1=Senin, dst
        
        if ($type === 'offline') {
            // Offline: 10:00-20:00, libur Senin (1)
            $isOperational = ($dayOfWeek != 1) && ($hour >= 10 && $hour < 20);
            
            if (!$isOperational) {
                return response()->json([
                    'success' => false,
                    'message' => 'Toko sedang tutup. Jam operasional offline: 10:00 - 20:00 (Selasa-Minggu)'
                ], 403);
            }
        } elseif ($type === 'online') {
            // Online: 10:00-17:00 setiap hari
            $isOperational = ($hour >= 10 && $hour < 17);
            
            if (!$isOperational) {
                return response()->json([
                    'success' => false,
                    'message' => 'Layanan online sedang tutup. Jam operasional online: 10:00 - 17:00 (Setiap hari)'
                ], 403);
            }
        }
        
        return $next($request);
    }
}