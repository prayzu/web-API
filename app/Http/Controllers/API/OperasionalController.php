<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\OperasionalToko;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;

class OperasionalController extends Controller
{
    // Get semua operasional
    public function index()
    {
        $operasional = OperasionalToko::with('admin')->get();
        
        // Format response
        $formatted = $operasional->map(function($item) {
            return [
                'tipe_toko' => $item->tipe_toko,
                'jam_buka' => $item->jam_buka,
                'jam_tutup' => $item->jam_tutup,
                'hari_libur' => $item->hari_libur ? explode(',', $item->hari_libur) : [],
                'status' => $item->status,
                'is_open_now' => $item->isOpenNow(),
                'updated_at' => $item->updated_at,
                'updated_by' => $item->admin ? $item->admin->nama_lengkap : null
            ];
        });
        
        return response()->json([
            'success' => true,
            'data' => $formatted
        ]);
    }
    
    // Update operasional
    public function update(Request $request, $tipe)
    {
        if (!in_array($tipe, ['offline', 'online'])) {
            return response()->json([
                'success' => false,
                'message' => 'Tipe toko tidak valid. Pilih: offline atau online'
            ], 400);
        }
        
        $request->validate([
            'jam_buka' => 'required|date_format:H:i',
            'jam_tutup' => 'required|date_format:H:i|after:jam_buka',
            'hari_libur' => 'nullable|string',
            'status' => 'required|in:buka,tutup'
        ]);
        
        $admin = $request->user();
        
        $operasional = OperasionalToko::where('tipe_toko', $tipe)->first();
        
        if (!$operasional) {
            // Buat baru jika tidak ada
            $operasional = OperasionalToko::create([
                'tipe_toko' => $tipe,
                'jam_buka' => $request->jam_buka,
                'jam_tutup' => $request->jam_tutup,
                'hari_libur' => $request->hari_libur,
                'status' => $request->status,
                'updated_by' => $admin->id_admin
            ]);
            
            $message = 'Data operasional berhasil dibuat';
        } else {
            // Update yang sudah ada
            $operasional->update([
                'jam_buka' => $request->jam_buka,
                'jam_tutup' => $request->jam_tutup,
                'hari_libur' => $request->hari_libur,
                'status' => $request->status,
                'updated_by' => $admin->id_admin
            ]);
            
            $message = 'Data operasional berhasil diupdate';
        }
        
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'tipe_toko' => $tipe,
                'jam_buka' => $operasional->jam_buka,
                'jam_tutup' => $operasional->jam_tutup,
                'hari_libur' => $operasional->hari_libur ? explode(',', $operasional->hari_libur) : [],
                'status' => $operasional->status,
                'is_open_now' => $operasional->isOpenNow(),
                'updated_at' => $operasional->updated_at
            ]
        ]);
    }
    
    // Cek status operasional
    public function status($tipe)
    {
        if (!in_array($tipe, ['offline', 'online'])) {
            return response()->json([
                'success' => false,
                'message' => 'Tipe toko tidak valid'
            ], 400);
        }
        
        $operasional = OperasionalToko::where('tipe_toko', $tipe)->first();
        
        if (!$operasional) {
            return response()->json([
                'success' => false,
                'message' => 'Data operasional tidak ditemukan'
            ], 404);
        }
        
        $isOpenNow = $operasional->isOpenNow();
        
        return response()->json([
            'success' => true,
            'data' => [
                'tipe_toko' => $tipe,
                'jam_buka' => $operasional->jam_buka,
                'jam_tutup' => $operasional->jam_tutup,
                'hari_libur' => $operasional->hari_libur ? explode(',', $operasional->hari_libur) : [],
                'status_operasional' => $operasional->status,
                'status_sekarang' => $isOpenNow ? 'buka' : 'tutup',
                'is_open_now' => $isOpenNow,
                'message' => $isOpenNow ? 
                    "Toko {$tipe} sedang buka. Jam operasional: {$operasional->jam_buka} - {$operasional->jam_tutup}" :
                    "Toko {$tipe} sedang tutup. " . ($operasional->isOpen() ? 
                        "Jam operasional: {$operasional->jam_buka} - {$operasional->jam_tutup}" :
                        "Toko dalam status tutup")
            ]
        ]);
    }
    
    // Toggle status buka/tutup
    public function toggleStatus(Request $request, $tipe)
    {
        if (!in_array($tipe, ['offline', 'online'])) {
            return response()->json([
                'success' => false,
                'message' => 'Tipe toko tidak valid'
            ], 400);
        }
        
        $admin = $request->user();
        
        $operasional = OperasionalToko::where('tipe_toko', $tipe)->first();
        
        if (!$operasional) {
            return response()->json([
                'success' => false,
                'message' => 'Data operasional tidak ditemukan'
            ], 404);
        }
        
        $statusBaru = $operasional->status === 'buka' ? 'tutup' : 'buka';
        $operasional->update([
            'status' => $statusBaru,
            'updated_by' => $admin->id_admin
        ]);
        
        return response()->json([
            'success' => true,
            'message' => "Status toko {$tipe} diubah menjadi {$statusBaru}",
            'data' => [
                'tipe_toko' => $tipe,
                'status_lama' => $operasional->status === 'buka' ? 'tutup' : 'buka',
                'status_baru' => $statusBaru,
                'updated_at' => $operasional->updated_at
            ]
        ]);
    }

    public function jamOperasional()
{
    $offline = OperasionalToko::where('tipe_toko', 'offline')->first();
    $online = OperasionalToko::where('tipe_toko', 'online')->first();
    
    return response()->json([
        'success' => true,
        'data' => [
            'offline' => [
                'jam_buka' => $offline->jam_buka ?? '10:00',
                'jam_tutup' => $offline->jam_tutup ?? '20:00',
                'hari_libur' => $offline->hari_libur ?? 'Monday',
                'status' => $offline->status ?? 'buka'
            ],
            'online' => [
                'jam_buka' => $online->jam_buka ?? '10:00',
                'jam_tutup' => $online->jam_tutup ?? '17:00',
                'hari_libur' => $online->hari_libur ?? '',
                'status' => $online->status ?? 'buka'
            ]
        ]
    ]);
}

public function currentStatus()
{
    $currentTime = now();
    $currentDay = $currentTime->format('l');
    
    $offline = OperasionalToko::where('tipe_toko', 'offline')->first();
    $online = OperasionalToko::where('tipe_toko', 'online')->first();
    
    return response()->json([
        'success' => true,
        'data' => [
            'current_time' => $currentTime->format('H:i:s'),
            'current_day' => $currentDay,
            'offline' => [
                'is_open' => $offline ? $offline->isOpenNow() : false,
                'next_open' => '10:00', // Logic untuk next open time
                'message' => $currentDay === 'Monday' ? 'Hari ini libur (Senin)' : 'Sedang buka'
            ],
            'online' => [
                'is_open' => $online ? $online->isOpenNow() : true, // Online selalu buka kecuali weekend?
                'next_open' => '10:00'
            ]
        ]
    ]);
}
}