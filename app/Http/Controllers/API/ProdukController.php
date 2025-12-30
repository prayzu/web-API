<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Kaos;
use App\Models\Stok;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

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
        
        // Search functionality for customer
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('merek_kaos', 'like', "%$search%")
                  ->orWhere('warna_kaos', 'like', "%$search%")
                  ->orWhere('deskripsi', 'like', "%$search%");
            });
        }
        
        // Pagination untuk customer
        $perPage = $request->get('per_page', 12);
        $produk = $query->orderBy('merek_kaos')->paginate($perPage);
        
        return response()->json([
            'success' => true,
            'data' => $produk->items(),
            'meta' => [
                'current_page' => $produk->currentPage(),
                'per_page' => $produk->perPage(),
                'total' => $produk->total(),
                'total_pages' => $produk->lastPage()
            ]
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
                  ->orWhere('size', 'like', "%$search%")
                  ->orWhere('deskripsi', 'like', "%$search%");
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
        
        // Filter by stock status
        if ($request->has('stok_status')) {
            if ($request->stok_status === 'habis') {
                $query->whereHas('stok', function($q) {
                    $q->where('qty_tersedia', '<=', 0);
                });
            } elseif ($request->stok_status === 'rendah') {
                $query->whereHas('stok', function($q) {
                    $q->where('qty_tersedia', '>', 0)
                      ->whereColumn('qty_tersedia', '<=', 'min_stok');
                });
            } elseif ($request->stok_status === 'tersedia') {
                $query->whereHas('stok', function($q) {
                    $q->where('qty_tersedia', '>', 0);
                });
            }
        }
        
        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);
        
        // Pagination
        $perPage = $request->get('per_page', 20);
        $produk = $query->paginate($perPage);
        
        return response()->json([
            'success' => true,
            'message' => 'Data produk berhasil diambil',
            'data' => $produk->items(),
            'meta' => [
                'current_page' => $produk->currentPage(),
                'per_page' => $produk->perPage(),
                'total' => $produk->total(),
                'total_pages' => $produk->lastPage(),
                'filters' => $request->all()
            ]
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
        // Hanya admin yang bisa menambahkan produk baru
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat menambahkan produk baru.'
            ], 403);
        }
        
        $validator = Validator::make($request->all(), [
            'merek_kaos' => 'required|string|max:50',
            'type_kaos' => 'required|in:panjang,pendek',
            'warna_kaos' => 'required|string|max:30',
            'size' => 'required|in:XS,S,M,L,XL,2XL,3XL,4XL,5XL',
            'harga_jual' => 'required|numeric|min:0',
            'harga_pokok' => 'required|numeric|min:0',
            'deskripsi' => 'nullable|string',
            'status' => 'sometimes|in:aktif,nonaktif',
            'initial_stock' => 'sometimes|integer|min:0'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }
        
        try {
            DB::beginTransaction();
            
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
                'qty_tersedia' => $request->initial_stock ?? 0,
                'qty_hold' => 0,
                'min_stok' => 5
            ]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Produk berhasil ditambahkan',
                'data' => $produk->load('stok')
            ], 201);
            
        } catch (\Exception $e) {
            DB::rollBack();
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
        
        // Hanya admin yang bisa mengupdate produk
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat mengupdate produk.'
            ], 403);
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
            DB::beginTransaction();
            
            $produk->update($request->all());
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Produk berhasil diupdate',
                'data' => $produk->load('stok')
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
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
        
        // Hanya admin yang bisa menonaktifkan produk
        if (!$this->isAdmin(request())) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat menonaktifkan produk.'
            ], 403);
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
    
    public function active()
    {
        $produk = Kaos::with('stok')
            ->where('status', 'aktif')
            ->whereHas('stok', function($query) {
                $query->where('qty_tersedia', '>', 0);
            })
            ->orderBy('merek_kaos')
            ->get();
            
        return response()->json([
            'success' => true,
            'message' => 'Data produk aktif berhasil diambil',
            'data' => $produk
        ]);
    }
    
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
                      ->orWhere('type_kaos', 'like', "%$keyword%")
                      ->orWhere('deskripsi', 'like', "%$keyword%");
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
        
        // Filter harga
        if ($request->has('min_price')) {
            $query->where('harga_jual', '>=', $request->min_price);
        }
        
        if ($request->has('max_price')) {
            $query->where('harga_jual', '<=', $request->max_price);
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
    
    public function byMerek($merek)
    {
        $produk = Kaos::with('stok')
            ->where('merek_kaos', $merek)
            ->where('status', 'aktif')
            ->orderBy('size')
            ->get();
            
        return response()->json([
            'success' => true,
            'message' => "Data produk merek $merek berhasil diambil",
            'data' => $produk
        ]);
    }
    
    public function count()
    {
        $total = Kaos::count();
        $active = Kaos::where('status', 'aktif')->count();
        $inactive = Kaos::where('status', 'nonaktif')->count();
        
        // Hitung produk dengan stok rendah
        $lowStock = Kaos::where('status', 'aktif')
            ->whereHas('stok', function($query) {
                $query->where('qty_tersedia', '>', 0)
                      ->whereColumn('qty_tersedia', '<=', 'min_stok');
            })->count();
        
        // Hitung produk habis
        $outOfStock = Kaos::where('status', 'aktif')
            ->whereHas('stok', function($query) {
                $query->where('qty_tersedia', '<=', 0);
            })->count();
        
        return response()->json([
            'success' => true,
            'data' => [
                'total' => $total,
                'active' => $active,
                'inactive' => $inactive,
                'low_stock' => $lowStock,
                'out_of_stock' => $outOfStock,
                'active_percentage' => $total > 0 ? round(($active / $total) * 100, 2) : 0
            ]
        ]);
    }
    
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
    
    public function uploadFoto(Request $request, $id)
    {
        $produk = Kaos::find($id);
        
        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }
        
        // Hanya admin yang bisa upload foto
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat mengupload foto produk.'
            ], 403);
        }
        
        $validator = Validator::make($request->all(), [
            'foto' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120' // 5MB max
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
            
            // Generate nama file unik
            $extension = $request->file('foto')->getClientOriginalExtension();
            $fileName = 'kaos_' . $produk->id_kaos . '_' . time() . '.' . $extension;
            
            // Upload foto baru
            $fotoPath = $request->file('foto')->storeAs('kaos', $fileName, 'public');
            
            // Update path foto di database
            $produk->update(['foto_kaos' => $fotoPath]);
            
            return response()->json([
                'success' => true,
                'message' => 'Foto produk berhasil diupload',
                'data' => [
                    'foto_url' => asset('storage/' . $fotoPath),
                    'foto_path' => $fotoPath,
                    'file_name' => $fileName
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
    
    public function updateHarga(Request $request, $id)
    {
        $produk = Kaos::find($id);
        
        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }
        
        // Hanya admin yang bisa update harga
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat mengupdate harga produk.'
            ], 403);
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
            DB::beginTransaction();
            
            $produk->update([
                'harga_jual' => $request->harga_jual,
                'harga_pokok' => $request->harga_pokok
            ]);
            
            DB::commit();
            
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
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengupdate harga',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    public function updateStatus(Request $request, $id)
    {
        $produk = Kaos::find($id);
        
        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }
        
        // Hanya admin yang bisa update status
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat mengupdate status produk.'
            ], 403);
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
    
    // ==================== HELPER METHODS ====================
    
    /**
     * Check if current user is admin
     */
    private function isAdmin(Request $request)
    {
        return $request->attributes->get('is_admin_user') || 
               $request->attributes->get('is_admin_role');
    }
    
    // ==================== NEW METHODS FOR ADMIN REPORTS ====================
    
    /**
     * GET /kaos/report/summary - Get product summary for admin
     */
    public function reportSummary(Request $request)
    {
        // Hanya admin yang bisa akses report
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat mengakses laporan produk.'
            ], 403);
        }
        
        // Total nilai inventory
        $inventoryValue = Kaos::where('status', 'aktif')
            ->join('stok', 'kaos.id_kaos', '=', 'stok.id_kaos')
            ->selectRaw('SUM(stok.qty_tersedia * kaos.harga_pokok) as total_inventory_value')
            ->first()
            ->total_inventory_value ?? 0;
        
        // Average profit margin
        $avgMargin = Kaos::where('status', 'aktif')
            ->selectRaw('AVG((harga_jual - harga_pokok) / harga_pokok * 100) as avg_margin')
            ->first()
            ->avg_margin ?? 0;
        
        // Products by brand
        $byBrand = Kaos::where('status', 'aktif')
            ->select('merek_kaos', DB::raw('COUNT(*) as total'))
            ->groupBy('merek_kaos')
            ->orderBy('total', 'desc')
            ->get();
        
        // Products by type
        $byType = Kaos::where('status', 'aktif')
            ->select('type_kaos', DB::raw('COUNT(*) as total'))
            ->groupBy('type_kaos')
            ->get();
        
        // Products by size
        $bySize = Kaos::where('status', 'aktif')
            ->select('size', DB::raw('COUNT(*) as total'))
            ->groupBy('size')
            ->orderByRaw("FIELD(size, 'XS', 'S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL')")
            ->get();
        
        return response()->json([
            'success' => true,
            'message' => 'Laporan summary produk berhasil diambil',
            'data' => [
                'inventory_value' => (float) $inventoryValue,
                'average_margin' => round($avgMargin, 2),
                'by_brand' => $byBrand,
                'by_type' => $byType,
                'by_size' => $bySize,
                'generated_at' => now()->toDateTimeString()
            ]
        ]);
    }
    
    /**
     * GET /kaos/report/low-stock - Get low stock products
     */
    public function reportLowStock(Request $request)
    {
        // Hanya admin yang bisa akses report
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat mengakses laporan stok rendah.'
            ], 403);
        }
        
        $lowStockProducts = Kaos::where('status', 'aktif')
            ->join('stok', 'kaos.id_kaos', '=', 'stok.id_kaos')
            ->where('stok.qty_tersedia', '>', 0)
            ->whereColumn('stok.qty_tersedia', '<=', 'stok.min_stok')
            ->select('kaos.*', 'stok.qty_tersedia', 'stok.min_stok')
            ->orderBy('stok.qty_tersedia')
            ->get();
        
        return response()->json([
            'success' => true,
            'message' => 'Laporan stok rendah berhasil diambil',
            'data' => $lowStockProducts,
            'meta' => [
                'total' => $lowStockProducts->count()
            ]
        ]);
    }
    
    /**
     * GET /kaos/report/out-of-stock - Get out of stock products
     */
    public function reportOutOfStock(Request $request)
    {
        // Hanya admin yang bisa akses report
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat mengakses laporan stok habis.'
            ], 403);
        }
        
        $outOfStockProducts = Kaos::where('status', 'aktif')
            ->join('stok', 'kaos.id_kaos', '=', 'stok.id_kaos')
            ->where('stok.qty_tersedia', '<=', 0)
            ->select('kaos.*', 'stok.qty_tersedia')
            ->orderBy('kaos.merek_kaos')
            ->get();
        
        return response()->json([
            'success' => true,
            'message' => 'Laporan stok habis berhasil diambil',
            'data' => $outOfStockProducts,
            'meta' => [
                'total' => $outOfStockProducts->count()
            ]
        ]);
    }
    
    /**
     * GET /kaos/export - Export products data
     */
    public function export(Request $request)
    {
        // Hanya admin yang bisa export
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat mengekspor data produk.'
            ], 403);
        }
        
        $products = Kaos::with('stok')->get();
        
        // Format data untuk export
        $exportData = $products->map(function($product) {
            return [
                'ID' => $product->id_kaos,
                'Merek' => $product->merek_kaos,
                'Type' => $product->type_kaos,
                'Warna' => $product->warna_kaos,
                'Size' => $product->size,
                'Harga Jual' => $product->harga_jual,
                'Harga Pokok' => $product->harga_pokok,
                'Laba' => $product->harga_jual - $product->harga_pokok,
                'Margin (%)' => $product->harga_pokok > 0 ? 
                    round(($product->harga_jual - $product->harga_pokok) / $product->harga_pokok * 100, 2) : 0,
                'Stok Tersedia' => $product->stok->qty_tersedia ?? 0,
                'Stok Minimum' => $product->stok->min_stok ?? 5,
                'Status' => $product->status,
                'Deskripsi' => $product->deskripsi,
                'Tanggal Ditambahkan' => $product->created_at->format('Y-m-d H:i:s')
            ];
        });
        
        return response()->json([
            'success' => true,
            'message' => 'Data produk siap diekspor',
            'data' => $exportData,
            'meta' => [
                'total' => $products->count(),
                'format' => 'JSON',
                'suggested_filename' => 'produk_distrozone_' . date('Ymd_His') . '.json'
            ]
        ]);
    }
    
    /**
     * GET /kaos/stats/daily - Get daily product statistics
     */
    public function dailyStats(Request $request)
    {
        // Hanya admin yang bisa akses stats
        if (!$this->isAdmin($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat mengakses statistik harian.'
            ], 403);
        }
        
        $date = $request->get('date', date('Y-m-d'));
        
        $stats = [
            'date' => $date,
            'new_products_today' => Kaos::whereDate('created_at', $date)->count(),
            'updated_products_today' => Kaos::whereDate('updated_at', $date)
                ->where('created_at', '<', $date . ' 00:00:00')
                ->count(),
            'active_products' => Kaos::where('status', 'aktif')->count(),
            'inactive_products' => Kaos::where('status', 'nonaktif')->count(),
        ];
        
        return response()->json([
            'success' => true,
            'message' => 'Statistik harian produk berhasil diambil',
            'data' => $stats
        ]);
    }
}