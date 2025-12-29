<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Kaos;
use App\Models\Stok;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ProdukController extends Controller
{
    // ==================== PUBLIC ROUTES ====================
    
    public function publicIndex()
    {
        $produk = Kaos::with('stok')
            ->where('status', 'aktif')
            ->orderBy('merek_kaos')
            ->get();
            
        return response()->json([
            'success' => true,
            'message' => 'Data produk berhasil diambil',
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
    
    // ==================== CUSTOMER ROUTES ====================
    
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
        
        if ($request->has('merek')) {
            $query->where('merek_kaos', 'like', '%' . $request->merek . '%');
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
    
    // ==================== ADMIN/KARYAWAN ROUTES ====================
    
    public function index(Request $request)
    {
        $query = Kaos::with('stok');
        
        // Filter status
        if ($request->has('status') && in_array($request->status, ['aktif', 'nonaktif'])) {
            $query->where('status', $request->status);
        }
        
        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('merek_kaos', 'like', "%$search%")
                  ->orWhere('id_kaos', 'like', "%$search%")
                  ->orWhere('warna_kaos', 'like', "%$search%")
                  ->orWhere('size', 'like', "%$search%");
            });
        }
        
        // Filter by specs
        if ($request->has('merek')) {
            $query->where('merek_kaos', $request->merek);
        }
        
        if ($request->has('type')) {
            $query->where('type_kaos', $request->type);
        }
        
        if ($request->has('size')) {
            $query->where('size', $request->size);
        }
        
        $produk = $query->orderBy('created_at', 'desc')->get();
        
        return response()->json([
            'success' => true,
            'message' => 'Data produk berhasil diambil',
            'data' => $produk
        ]);
    }
    
    public function show($id)
    {
        $produk = Kaos::with('stok')->find($id);
        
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
    
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'merek_kaos' => 'required|string|max:50',
            'type_kaos' => 'required|in:panjang,pendek',
            'warna_kaos' => 'required|string|max:30',
            'size' => 'required|in:XS,S,M,L,XL,2XL,3XL,4XL,5XL',
            'harga_jual' => 'required|numeric|min:0',
            'harga_pokok' => 'required|numeric|min:0',
            'deskripsi' => 'nullable|string',
            'status' => 'sometimes|in:aktif,nonaktif'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }
        
        try {
            // ID akan auto generate dari trigger database
            $produk = Kaos::create([
                'merek_kaos' => $request->merek_kaos,
                'type_kaos' => $request->type_kaos,
                'warna_kaos' => $request->warna_kaos,
                'size' => $request->size,
                'harga_jual' => $request->harga_jual,
                'harga_pokok' => $request->harga_pokok,
                'deskripsi' => $request->deskripsi,
                'status' => $request->status ?? 'aktif'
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
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menambahkan produk',
                'error' => $e->getMessage()
            ], 500);
        }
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
        
        $validator = Validator::make($request->all(), [
            'merek_kaos' => 'sometimes|string|max:50',
            'type_kaos' => 'sometimes|in:panjang,pendek',
            'warna_kaos' => 'sometimes|string|max:30',
            'size' => 'sometimes|in:XS,S,M,L,XL,2XL,3XL,4XL,5XL',
            'harga_jual' => 'sometimes|numeric|min:0',
            'harga_pokok' => 'sometimes|numeric|min:0',
            'deskripsi' => 'nullable|string',
            'status' => 'sometimes|in:aktif,nonaktif'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }
        
        try {
            $produk->update($request->all());
            
            return response()->json([
                'success' => true,
                'message' => 'Produk berhasil diupdate',
                'data' => $produk->load('stok')
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengupdate produk',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    public function destroy($id)
    {
        $produk = Kaos::find($id);
        
        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }
        
        try {
            // Soft delete (ubah status)
            $produk->update(['status' => 'nonaktif']);
            
            return response()->json([
                'success' => true,
                'message' => 'Produk berhasil dinonaktifkan'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menonaktifkan produk',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    // ==================== NEW METHODS FOR JAVA DESKTOP ====================
    
    /**
     * GET /kaos/active - Get only active products
     */
    public function active()
    {
        $produk = Kaos::with('stok')
            ->where('status', 'aktif')
            ->orderBy('merek_kaos')
            ->get();
            
        return response()->json([
            'success' => true,
            'message' => 'Data produk aktif berhasil diambil',
            'data' => $produk
        ]);
    }
    
    /**
     * GET /kaos/search?keyword=xxx - Search products
     */
    public function search(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'keyword' => 'required|string|min:1'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Keyword pencarian diperlukan',
                'errors' => $validator->errors()
            ], 422);
        }
        
        $keyword = $request->keyword;
        
        $produk = Kaos::with('stok')
            ->where(function($query) use ($keyword) {
                $query->where('merek_kaos', 'like', "%$keyword%")
                      ->orWhere('id_kaos', 'like', "%$keyword%")
                      ->orWhere('warna_kaos', 'like', "%$keyword%")
                      ->orWhere('size', 'like', "%$keyword%")
                      ->orWhere('type_kaos', 'like', "%$keyword%");
            })
            ->orderBy('merek_kaos')
            ->get();
        
        return response()->json([
            'success' => true,
            'message' => 'Hasil pencarian berhasil diambil',
            'data' => $produk,
            'meta' => [
                'keyword' => $keyword,
                'total' => $produk->count()
            ]
        ]);
    }
    
    /**
     * GET /kaos/filter?merek=xxx&type=xxx&size=xxx&status=xxx
     */
    public function filter(Request $request)
    {
        $query = Kaos::with('stok');
        
        // Apply filters
        if ($request->has('merek') && !empty($request->merek)) {
            $query->where('merek_kaos', $request->merek);
        }
        
        if ($request->has('type') && !empty($request->type)) {
            $query->where('type_kaos', $request->type);
        }
        
        if ($request->has('size') && !empty($request->size)) {
            $query->where('size', $request->size);
        }
        
        if ($request->has('status') && !empty($request->status)) {
            $query->where('status', $request->status);
        }
        
        $produk = $query->orderBy('merek_kaos')->get();
        
        return response()->json([
            'success' => true,
            'message' => 'Data produk filtered berhasil diambil',
            'data' => $produk,
            'meta' => [
                'filters' => $request->all(),
                'total' => $produk->count()
            ]
        ]);
    }
    
    /**
     * GET /kaos/merek/{merek} - Get products by brand
     */
    public function byMerek($merek)
    {
        $produk = Kaos::with('stok')
            ->where('merek_kaos', $merek)
            ->orderBy('size')
            ->get();
            
        return response()->json([
            'success' => true,
            'message' => "Data produk merek $merek berhasil diambil",
            'data' => $produk
        ]);
    }
    
    /**
     * GET /kaos/count - Get total product count
     */
    public function count()
    {
        $total = Kaos::count();
        $active = Kaos::where('status', 'aktif')->count();
        $inactive = Kaos::where('status', 'nonaktif')->count();
        
        return response()->json([
            'success' => true,
            'data' => [
                'total' => $total,
                'active' => $active,
                'inactive' => $inactive,
                'active_percentage' => $total > 0 ? round(($active / $total) * 100, 2) : 0
            ]
        ]);
    }
    
    /**
     * GET /kaos/count/active - Get active product count only
     */
    public function countActive()
    {
        $count = Kaos::where('status', 'aktif')->count();
        
        return response()->json([
            'success' => true,
            'data' => [
                'active' => $count
            ]
        ]);
    }
    
    /**
     * POST /kaos/{id}/upload-foto - Upload product photo
     */
    public function uploadFoto(Request $request, $id)
    {
        $produk = Kaos::find($id);
        
        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'foto' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi foto gagal',
                'errors' => $validator->errors()
            ], 422);
        }
        
        try {
            // Hapus foto lama jika ada
            if ($produk->foto_kaos && Storage::disk('public')->exists($produk->foto_kaos)) {
                Storage::disk('public')->delete($produk->foto_kaos);
            }
            
            // Upload foto baru
            $fotoPath = $request->file('foto')->store('kaos', 'public');
            
            // Update path foto di database
            $produk->update(['foto_kaos' => $fotoPath]);
            
            return response()->json([
                'success' => true,
                'message' => 'Foto produk berhasil diupload',
                'data' => [
                    'foto_url' => asset('storage/' . $fotoPath),
                    'foto_path' => $fotoPath
                ]
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengupload foto',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * PATCH /kaos/{id}/harga - Update price only
     */
    public function updateHarga(Request $request, $id)
    {
        $produk = Kaos::find($id);
        
        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'harga_jual' => 'required|numeric|min:0',
            'harga_pokok' => 'required|numeric|min:0'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi harga gagal',
                'errors' => $validator->errors()
            ], 422);
        }
        
        try {
            $produk->update([
                'harga_jual' => $request->harga_jual,
                'harga_pokok' => $request->harga_pokok
            ]);
            
            // Calculate profit margin
            $laba = $request->harga_jual - $request->harga_pokok;
            $margin = $request->harga_pokok > 0 ? ($laba / $request->harga_pokok) * 100 : 0;
            
            return response()->json([
                'success' => true,
                'message' => 'Harga produk berhasil diupdate',
                'data' => [
                    'id_kaos' => $produk->id_kaos,
                    'harga_jual' => $produk->harga_jual,
                    'harga_pokok' => $produk->harga_pokok,
                    'laba_per_item' => $laba,
                    'margin_persentase' => round($margin, 2)
                ]
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengupdate harga',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * PATCH /kaos/{id}/status - Update status only
     */
    public function updateStatus(Request $request, $id)
    {
        $produk = Kaos::find($id);
        
        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:aktif,nonaktif'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi status gagal',
                'errors' => $validator->errors()
            ], 422);
        }
        
        try {
            $oldStatus = $produk->status;
            $produk->update(['status' => $request->status]);
            
            return response()->json([
                'success' => true,
                'message' => 'Status produk berhasil diupdate',
                'data' => [
                    'id_kaos' => $produk->id_kaos,
                    'old_status' => $oldStatus,
                    'new_status' => $produk->status
                ]
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengupdate status',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * GET /kaos/types - Get available product types
     */
    public function getTypes()
    {
        $types = Kaos::select('type_kaos')
            ->distinct()
            ->pluck('type_kaos');
            
        return response()->json([
            'success' => true,
            'data' => $types
        ]);
    }
    
    /**
     * GET /kaos/sizes - Get available sizes
     */
    public function getSizes()
    {
        $sizes = Kaos::select('size')
            ->distinct()
            ->orderByRaw("FIELD(size, 'XS', 'S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL')")
            ->pluck('size');
            
        return response()->json([
            'success' => true,
            'data' => $sizes
        ]);
    }
    
    /**
     * GET /kaos/brands - Get available brands
     */
    public function getBrands()
    {
        $brands = Kaos::select('merek_kaos')
            ->distinct()
            ->orderBy('merek_kaos')
            ->pluck('merek_kaos');
            
        return response()->json([
            'success' => true,
            'data' => $brands
        ]);
    }
}