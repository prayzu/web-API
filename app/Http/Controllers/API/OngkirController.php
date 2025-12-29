<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\OngkirWilayah;
use Illuminate\Support\Facades\Validator;

class OngkirController extends Controller
{
    // Public: List ongkir aktif
    public function publicIndex()
    {
        $ongkir = OngkirWilayah::where('status', 'aktif')
            ->orderBy('nama_wilayah')
            ->get();
        
        return response()->json([
            'success' => true,
            'data' => $ongkir
        ]);
    }
    
    // Public: Hitung ongkir
    public function calculate(Request $request)
    {
        $request->validate([
            'wilayah' => 'required|exists:ongkir_wilayah,nama_wilayah',
            'jumlah_kaos' => 'required|integer|min:1'
        ]);
        
        $ongkirWilayah = OngkirWilayah::where('nama_wilayah', $request->wilayah)
            ->where('status', 'aktif')
            ->first();
            
        if (!$ongkirWilayah) {
            return response()->json([
                'success' => false,
                'message' => 'Wilayah pengiriman tidak tersedia'
            ], 400);
        }
        
        // Hitung berat (1 kg = 3 kaos)
        $beratKg = ceil($request->jumlah_kaos / 3);
        $ongkir = $ongkirWilayah->tarif_per_kg * $beratKg;
        
        return response()->json([
            'success' => true,
            'data' => [
                'wilayah' => $request->wilayah,
                'jumlah_kaos' => $request->jumlah_kaos,
                'berat_kg' => $beratKg,
                'tarif_per_kg' => (float) $ongkirWilayah->tarif_per_kg,
                'ongkir_total' => (float) $ongkir,
                'estimasi' => '3-5 hari kerja'
            ]
        ]);
    }
    
    // Admin: List semua ongkir
    public function index(Request $request)
    {
        $query = OngkirWilayah::query();
        
        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }
        
        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where('nama_wilayah', 'like', "%$search%");
        }
        
        $ongkir = $query->orderBy('nama_wilayah')
            ->paginate($request->get('per_page', 20));
        
        return response()->json([
            'success' => true,
            'data' => $ongkir
        ]);
    }
    
    // Admin: Tambah wilayah ongkir
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama_wilayah' => 'required|string|max:50|unique:ongkir_wilayah,nama_wilayah',
            'tarif_per_kg' => 'required|numeric|min:0',
            'status' => 'required|in:aktif,nonaktif'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }
        
        $ongkir = OngkirWilayah::create([
            'nama_wilayah' => $request->nama_wilayah,
            'tarif_per_kg' => $request->tarif_per_kg,
            'status' => $request->status
        ]);
        
        return response()->json([
            'success' => true,
            'message' => 'Data ongkir berhasil ditambahkan',
            'data' => $ongkir
        ], 201);
    }
    
    // Admin: Update ongkir
    public function update(Request $request, $id)
    {
        $ongkir = OngkirWilayah::find($id);
        
        if (!$ongkir) {
            return response()->json([
                'success' => false,
                'message' => 'Data ongkir tidak ditemukan'
            ], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'nama_wilayah' => 'sometimes|string|max:50|unique:ongkir_wilayah,nama_wilayah,' . $id . ',id_ongkir',
            'tarif_per_kg' => 'sometimes|numeric|min:0',
            'status' => 'sometimes|in:aktif,nonaktif'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }
        
        $ongkir->update($request->all());
        
        return response()->json([
            'success' => true,
            'message' => 'Data ongkir berhasil diupdate',
            'data' => $ongkir
        ]);
    }
    
    // Admin: Hapus ongkir
    public function destroy($id)
    {
        $ongkir = OngkirWilayah::find($id);
        
        if (!$ongkir) {
            return response()->json([
                'success' => false,
                'message' => 'Data ongkir tidak ditemukan'
            ], 404);
        }
        
        // Cek apakah ongkir digunakan di pesanan
        $usedInOrders = $ongkir->pesanan()->exists();
        
        if ($usedInOrders) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghapus wilayah ongkir yang sudah digunakan dalam pesanan'
            ], 400);
        }
        
        $ongkir->delete();
        
        return response()->json([
            'success' => true,
            'message' => 'Data ongkir berhasil dihapus'
        ]);
    }
    
    // Admin: Toggle status aktif/nonaktif
    public function toggleStatus($id)
    {
        $ongkir = OngkirWilayah::find($id);
        
        if (!$ongkir) {
            return response()->json([
                'success' => false,
                'message' => 'Data ongkir tidak ditemukan'
            ], 404);
        }
        
        $statusBaru = $ongkir->status === 'aktif' ? 'nonaktif' : 'aktif';
        $ongkir->update(['status' => $statusBaru]);
        
        return response()->json([
            'success' => true,
            'message' => "Status ongkir diubah menjadi {$statusBaru}",
            'data' => [
                'id' => $ongkir->id_ongkir,
                'nama_wilayah' => $ongkir->nama_wilayah,
                'status_lama' => $ongkir->status === 'aktif' ? 'nonaktif' : 'aktif',
                'status_baru' => $statusBaru
            ]
        ]);
    }
}