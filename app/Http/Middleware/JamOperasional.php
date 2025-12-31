<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\OperasionalToko;

class JamOperasional
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $tipeToko): Response
    {
        // Validasi parameter tipe toko
        if (!in_array($tipeToko, ['online', 'offline'])) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter tipe toko tidak valid.',
                'error_code' => 'INVALID_TOKO_TYPE'
            ], 400);
        }
        
        // Ambil data operasional toko
        $operasional = OperasionalToko::where('tipe_toko', $tipeToko)->first();
        
        if (!$operasional) {
            return response()->json([
                'success' => false,
                'message' => 'Data operasional toko tidak ditemukan.',
                'error_code' => 'OPERASIONAL_NOT_FOUND'
            ], 500);
        }
        
        // Cek status buka/tutup
        if (!$operasional->isOpen()) {
            return response()->json([
                'success' => false,
                'message' => "Toko $tipeToko sedang tutup.",
                'error_code' => 'TOKO_CLOSED',
                'data' => [
                    'jam_buka' => $operasional->jam_buka,
                    'jam_tutup' => $operasional->jam_tutup,
                    'status' => $operasional->status,
                    'hari_libur' => $operasional->hari_libur
                ]
            ], 403);
        }
        
        // Cek jam operasional (opsional, bisa di-comment jika tidak perlu)
        if (!$operasional->isOpenNow()) {
            $now = now();
            $jamBuka = \Carbon\Carbon::parse($operasional->jam_buka)->format('H:i');
            $jamTutup = \Carbon\Carbon::parse($operasional->jam_tutup)->format('H:i');
            
            return response()->json([
                'success' => false,
                'message' => "Toko $tipeToko hanya buka pukul $jamBuka - $jamTutup.",
                'error_code' => 'OUT_OF_OPERATIONAL_HOURS',
                'data' => [
                    'current_time' => $now->format('H:i'),
                    'jam_buka' => $jamBuka,
                    'jam_tutup' => $jamTutup
                ]
            ], 403);
        }
        
        return $next($request);
    }

    
}