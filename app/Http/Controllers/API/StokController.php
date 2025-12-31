<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Stok;
use App\Models\Kaos;
use Illuminate\Support\Facades\DB;

class StokController extends Controller
{
    // List semua stok
    public function index(Request $request)
    {
        $query = Stok::with('kaos')
            ->join('kaos', 'stok.id_kaos', '=', 'kaos.id_kaos')
            ->where('kaos.status', 'aktif')
            ->select('stok.*');
        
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
        
        return response()->json([
            'success' => true,
            'data' => $stok
        ]);
    }
    
    // Detail stok by ID kaos
    public function show($id_kaos)
    {
        $stok = Stok::with('kaos')
            ->where('id_kaos', $id_kaos)
            ->first();
            
        if (!$stok) {
            return response()->json([
                'success' => false,
                'message' => 'Stok tidak ditemukan'
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'data' => $stok
        ]);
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