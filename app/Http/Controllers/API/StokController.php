<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Stok;
use App\Models\Kaos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StokController extends Controller
{
    // List semua stok - FIXED dengan debug
    public function index(Request $request)
    {
        try {
            // DEBUG: Log request
            Log::info('API /stok called', ['request' => $request->all()]);
            
            $query = DB::table('stok')
                ->join('kaos', 'stok.id_kaos', '=', 'kaos.id_kaos')
                ->where('kaos.status', 'aktif')
                ->select([
                    'kaos.id_kaos',
                    'kaos.merek_kaos as merek',
                    'kaos.type_kaos as tipe',
                    'kaos.warna_kaos as warna',
                    'kaos.size',
                    'kaos.harga_jual',
                    'kaos.harga_pokok',
                    'kaos.deskripsi',
                    'stok.qty_tersedia as stok_tersedia',
                    'stok.qty_hold as stok_hold',
                    'stok.min_stok'
                ]);
            
            // Filter berdasarkan low stock
            if ($request->has('low_stock') && $request->low_stock == 'true') {
                $query->whereRaw('stok.qty_tersedia <= stok.min_stok');
            }
            
            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('kaos.merek_kaos', 'like', "%$search%")
                      ->orWhere('kaos.id_kaos', 'like', "%$search%")
                      ->orWhere('kaos.warna_kaos', 'like', "%$search%");
                });
            }
            
            $stok = $query->orderBy('kaos.merek_kaos')->get();
            
            // DEBUG: Log result count
            Log::info('API /stok result', ['count' => $stok->count()]);
            
            // Convert decimal to float for JSON
            $stok->transform(function ($item) {
                $item->harga_jual = (float) $item->harga_jual;
                $item->harga_pokok = (float) $item->harga_pokok;
                return $item;
            });
            
            return response()->json([
                'success' => true,
                'count' => $stok->count(),
                'data' => $stok
            ]);
            
        } catch (\Exception $e) {
            Log::error('API /stok error', ['error' => $e->getMessage()]);
            
            return response()->json([
                'success' => false,
                'message' => 'Server error: ' . $e->getMessage()
            ], 500);
        }
    }
    
    // Detail stok by ID kaos
    public function show($id_kaos)
    {
        try {
            Log::info('API /stok/{id} called', ['id_kaos' => $id_kaos]);
            
            $stok = Stok::with('kaos')
                ->where('id_kaos', $id_kaos)
                ->first();
                
            if (!$stok) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stok tidak ditemukan'
                ], 404);
            }
            
            // Format response untuk API Java
            $formattedData = [
                'id_kaos' => $stok->kaos->id_kaos,
                'merek' => $stok->kaos->merek_kaos,
                'tipe' => $stok->kaos->type_kaos,
                'warna' => $stok->kaos->warna_kaos,
                'size' => $stok->kaos->size,
                'harga_jual' => (float) $stok->kaos->harga_jual,
                'harga_pokok' => (float) $stok->kaos->harga_pokok,
                'deskripsi' => $stok->kaos->deskripsi,
                'stok_tersedia' => $stok->qty_tersedia,
                'stok_hold' => $stok->qty_hold,
                'min_stok' => $stok->min_stok
            ];
            
            return response()->json([
                'success' => true,
                'data' => $formattedData
            ]);
            
        } catch (\Exception $e) {
            Log::error('API /stok/{id} error', ['error' => $e->getMessage()]);
            
            return response()->json([
                'success' => false,
                'message' => 'Server error: ' . $e->getMessage()
            ], 500);
        }
    }
    
    // Update stok manual
    public function update(Request $request)
    {
        $request->validate([
            'id_kaos' => 'required|exists:kaos,id_kaos',
            'qty_tersedia' => 'required|integer|min:0',
            'min_stok' => 'required|integer|min:1'
        ]);
        
        $stok = Stok::where('id_kaos', $request->id_kaos)->first();
        
        if (!$stok) {
            return response()->json([
                'success' => false,
                'message' => 'Stok tidak ditemukan'
            ], 404);
        }
        
        $stok->update([
            'qty_tersedia' => $request->qty_tersedia,
            'min_stok' => $request->min_stok
        ]);
        
        return response()->json([
            'success' => true,
            'message' => 'Stok berhasil diupdate',
            'data' => $stok->load('kaos')
        ]);
    }
    
    // Adjust stok (tambah/kurang)
    public function adjust(Request $request)
    {
        $request->validate([
            'id_kaos' => 'required|exists:kaos,id_kaos',
            'qty' => 'required|integer',
            'tipe' => 'required|in:tambah,kurang',
            'keterangan' => 'nullable|string'
        ]);
        
        DB::beginTransaction();
        try {
            $stok = Stok::where('id_kaos', $request->id_kaos)->first();
            
            if (!$stok) {
                throw new \Exception('Stok tidak ditemukan');
            }
            
            $qtySebelum = $stok->qty_tersedia;
            
            if ($request->tipe === 'tambah') {
                $stok->increment('qty_tersedia', $request->qty);
            } else {
                // Cek apakah stok cukup
                if ($stok->qty_tersedia < $request->qty) {
                    throw new \Exception('Stok tidak cukup untuk dikurangi');
                }
                $stok->decrement('qty_tersedia', $request->qty);
            }
            
            $qtySesudah = $stok->qty_tersedia;
            
            // Log aktivitas bisa ditambahkan di sini
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Stok berhasil disesuaikan',
                'data' => [
                    'sebelum' => $qtySebelum,
                    'sesudah' => $qtySesudah,
                    'perubahan' => $request->tipe === 'tambah' ? "+{$request->qty}" : "-{$request->qty}",
                    'stok' => $stok->load('kaos')
                ]
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // Alert stok menipis
    public function alert()
    {
        $stokAlert = Stok::with('kaos')
            ->join('kaos', 'stok.id_kaos', '=', 'kaos.id_kaos')
            ->where('kaos.status', 'aktif')
            ->whereRaw('stok.qty_tersedia <= stok.min_stok')
            ->select('stok.*')
            ->orderBy('stok.qty_tersedia', 'asc')
            ->get();
        
        $count = $stokAlert->count();
        
        return response()->json([
            'success' => true,
            'count' => $count,
            'data' => $stokAlert
        ]);
    }
public function check($id_kaos, Request $request)
{
    $request->validate(['qty' => 'required|integer|min:1']);
    
    $stok = Stok::where('id_kaos', $id_kaos)->first();
    
    if (!$stok) {
        return response()->json([
            'success' => false,
            'message' => 'Produk tidak ditemukan'
        ], 404);
    }
    
    $tersedia = $stok->qty_tersedia - $stok->qty_hold;
    
    return response()->json([
        'success' => true,
        'data' => [
            'tersedia' => $tersedia,
            'cukup' => $tersedia >= $request->qty,
            'stok' => $stok
        ]
    ]);
}

public function summary()
{
    $totalProduk = Kaos::where('status', 'aktif')->count();
    $totalStok = Stok::sum('qty_tersedia');
    $lowStock = Stok::whereRaw('qty_tersedia <= min_stok')->count();
    
    return response()->json([
        'success' => true,
        'data' => compact('totalProduk', 'totalStok', 'lowStock')
    ]);
}

}