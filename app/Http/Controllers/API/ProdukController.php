<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Kaos;
use App\Models\Stok;

class ProdukController extends Controller
{
    // Public access (tanpa login)
    public function publicIndex()
    {
        $produk = Kaos::with('stok')
            ->where('status', 'aktif')
            ->orderBy('merek_kaos')
            ->get();
            
        return response()->json([
            'success' => true,
            'data' => $produk
        ]);
    }
    
    public function publicShow($id)
    {
        $produk = Kaos::with('stok')
            ->where('id_kaos', $id)
            ->where('status', 'aktif')
            ->first();
            
        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'data' => $produk
        ]);
    }
    
    // Customer access (dengan login)
    public function customerIndex(Request $request)
    {
        $query = Kaos::with('stok')
            ->where('status', 'aktif');
            
        // Filter opsional
        if ($request->has('type')) {
            $query->where('type_kaos', $request->type);
        }
        
        if ($request->has('size')) {
            $query->where('size', $request->size);
        }
        
        $produk = $query->orderBy('merek_kaos')->get();
        
        return response()->json([
            'success' => true,
            'data' => $produk
        ]);
    }
    
    public function customerShow($id)
    {
        return $this->publicShow($id);
    }
    
    // Admin/Karyawan access
    public function index(Request $request)
    {
        $query = Kaos::with('stok');
        
        // Filter status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        } else {
            $query->where('status', 'aktif');
        }
        
        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('merek_kaos', 'like', "%$search%")
                  ->orWhere('id_kaos', 'like', "%$search%")
                  ->orWhere('warna_kaos', 'like', "%$search%");
            });
        }
        
        $produk = $query->orderBy('created_at', 'desc')->get();
        
        return response()->json([
            'success' => true,
            'data' => $produk
        ]);
    }
    
    public function store(Request $request)
    {
        $request->validate([
            'merek_kaos' => 'required|string|max:50',
            'type_kaos' => 'required|in:panjang,pendek',
            'warna_kaos' => 'required|string|max:30',
            'size' => 'required|in:XS,S,M,L,XL,2XL,3XL,4XL,5XL',
            'harga_jual' => 'required|numeric|min:0',
            'harga_pokok' => 'required|numeric|min:0',
            'deskripsi' => 'nullable|string'
        ]);
        
        // ID akan auto generate dari trigger database
        $produk = Kaos::create([
            'merek_kaos' => $request->merek_kaos,
            'type_kaos' => $request->type_kaos,
            'warna_kaos' => $request->warna_kaos,
            'size' => $request->size,
            'harga_jual' => $request->harga_jual,
            'harga_pokok' => $request->harga_pokok,
            'deskripsi' => $request->deskripsi,
            'status' => 'aktif'
        ]);
        
        // Buat stok awal
        Stok::create([
            'id_kaos' => $produk->id_kaos,
            'qty_tersedia' => 0,
            'qty_hold' => 0,
            'min_stok' => 5
        ]);
        
        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil ditambahkan',
            'data' => $produk->load('stok')
        ], 201);
    }
    
    public function update(Request $request, $id)
    {
        $produk = Kaos::find($id);
        
        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }
        
        $request->validate([
            'merek_kaos' => 'sometimes|string|max:50',
            'type_kaos' => 'sometimes|in:panjang,pendek',
            'warna_kaos' => 'sometimes|string|max:30',
            'size' => 'sometimes|in:XS,S,M,L,XL,2XL,3XL,4XL,5XL',
            'harga_jual' => 'sometimes|numeric|min:0',
            'harga_pokok' => 'sometimes|numeric|min:0',
            'deskripsi' => 'nullable|string',
            'status' => 'sometimes|in:aktif,nonaktif'
        ]);
        
        $produk->update($request->all());
        
        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil diupdate',
            'data' => $produk->load('stok')
        ]);
    }
}