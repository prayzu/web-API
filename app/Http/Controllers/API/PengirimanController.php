<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ResiPengiriman;
use App\Models\PesananOnline;
use App\Models\Karyawan;
use App\Models\Notifikasi;
use Illuminate\Support\Facades\DB;

class PengirimanController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource in storage.
     */
    public function destroy(string $id)
    {
        //
    }

    // Admin/Kasir: Input resi pengiriman
    public function storeResi(Request $request, $id_pesanan)
    {
        $request->validate([
            'no_resi' => 'required|string|max:30',
            'ekspedisi' => 'required|string|max:50',
            'tgl_kirim' => 'required|date',
            'dikirim_oleh' => 'required|exists:karyawan,id_karyawan'
        ]);
        
        $pesanan = PesananOnline::find($id_pesanan);
        
        if (!$pesanan) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan'
            ], 404);
        }
        
        // Hanya bisa input resi jika status verified atau processing
        if (!in_array($pesanan->status, ['verified', 'processing'])) {
            return response()->json([
                'success' => false,
                'message' => 'Status pesanan tidak sesuai untuk pengiriman'
            ], 400);
        }
        
        DB::beginTransaction();
        try {
            // Cek apakah sudah ada resi
            $existingResi = ResiPengiriman::where('id_pesanan', $id_pesanan)->first();
            
            if ($existingResi) {
                // Update resi yang sudah ada
                $existingResi->update([
                    'no_resi' => $request->no_resi,
                    'ekspedisi' => $request->ekspedisi,
                    'tgl_kirim' => $request->tgl_kirim,
                    'dikirim_oleh' => $request->dikirim_oleh,
                    'status_kirim' => 'dalam_perjalanan'
                ]);
                $resi = $existingResi;
            } else {
                // Buat resi baru (ID auto-generate)
                $resi = ResiPengiriman::create([
                    'id_pesanan' => $id_pesanan,
                    'no_resi' => $request->no_resi,
                    'ekspedisi' => $request->ekspedisi,
                    'tgl_kirim' => $request->tgl_kirim,
                    'dikirim_oleh' => $request->dikirim_oleh,
                    'status_kirim' => 'dalam_perjalanan'
                ]);
            }
            
            // Update status pesanan menjadi shipped
            $pesanan->update([
                'status' => 'shipped'
            ]);
            
            // Buat notifikasi untuk customer
            Notifikasi::create([
                'id_customer' => $pesanan->id_customer,
                'id_pesanan' => $id_pesanan,
                'tipe' => 'status_update',
                'judul' => 'Pesanan Dikirim',
                'pesan' => "Pesanan {$id_pesanan} telah dikirim via {$request->ekspedisi}. No Resi: {$request->no_resi}",
                'status_baca' => 'unread'
            ]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Resi pengiriman berhasil disimpan',
                'data' => $resi->load(['pesanan.customer', 'karyawan'])
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    // Admin/Kasir: Update status pengiriman
    public function updateStatus(Request $request, $id_resi)
    {
        $request->validate([
            'status_kirim' => 'required|in:dalam_perjalanan,terkirim',
            'tgl_terima' => 'nullable|required_if:status_kirim,terkirim|date'
        ]);
        
        $resi = ResiPengiriman::with(['pesanan'])->find($id_resi);
        
        if (!$resi) {
            return response()->json([
                'success' => false,
                'message' => 'Data resi tidak ditemukan'
            ], 404);
        }
        
        DB::beginTransaction();
        try {
            $resi->update([
                'status_kirim' => $request->status_kirim,
                'tgl_terima' => $request->tgl_terima
            ]);
            
            // Jika status menjadi terkirim, update status pesanan menjadi completed
            if ($request->status_kirim === 'terkirim') {
                $resi->pesanan->update([
                    'status' => 'completed'
                ]);
                
                // Buat notifikasi untuk customer
                Notifikasi::create([
                    'id_customer' => $resi->pesanan->id_customer,
                    'id_pesanan' => $resi->id_pesanan,
                    'tipe' => 'status_update',
                    'judul' => 'Pesanan Telah Sampai',
                    'pesan' => "Pesanan {$resi->id_pesanan} telah sampai di tujuan pada {$request->tgl_terima}",
                    'status_baca' => 'unread'
                ]);
            }
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Status pengiriman berhasil diupdate',
                'data' => $resi->fresh(['pesanan.customer'])
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // Admin/Kasir: List pending shipment
    public function pendingShipment()
    {
        $pesanan = PesananOnline::with(['customer', 'detail.kaos'])
            ->where('status', 'verified')
            ->orWhere('status', 'processing')
            ->orderBy('tgl_pesanan', 'asc')
            ->get();
        
        return response()->json([
            'success' => true,
            'count' => $pesanan->count(),
            'data' => $pesanan
        ]);
    }
    
    // Admin/Kasir: List yang sudah dikirim
    public function shippedList(Request $request)
    {
        $query = ResiPengiriman::with(['pesanan.customer', 'karyawan']);
        
        // Filter by status
        if ($request->has('status_kirim')) {
            $query->where('status_kirim', $request->status_kirim);
        }
        
        // Filter by ekspedisi
        if ($request->has('ekspedisi')) {
            $query->where('ekspedisi', 'like', "%{$request->ekspedisi}%");
        }
        
        // Filter by date
        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('tgl_kirim', [
                $request->start_date,
                $request->end_date
            ]);
        }
        
        $resi = $query->orderBy('tgl_kirim', 'desc')
            ->paginate($request->get('per_page', 20));
        
        return response()->json([
            'success' => true,
            'data' => $resi
        ]);
    }
    
    // Detail pengiriman
    public function detail($id_pesanan)
    {
        $resi = ResiPengiriman::with(['pesanan.customer', 'pesanan.detail.kaos', 'karyawan'])
            ->where('id_pesanan', $id_pesanan)
            ->first();
            
        if (!$resi) {
            return response()->json([
                'success' => false,
                'message' => 'Data pengiriman tidak ditemukan'
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'data' => $resi
        ]);
    }
    
    // Public tracking - Versi yang sudah disempurnakan
    public function trackingPublic($no_resi)
    {
        try {
            // Cari resi
            $resi = ResiPengiriman::with(['pesanan', 'pesanan.customer'])
                ->where('no_resi', $no_resi)
                ->first();
            
            if (!$resi) {
                return response()->json([
                    'success' => false,
                    'message' => 'No resi tidak ditemukan'
                ], 404);
            }
            
            // Hanya tampilkan informasi publik
            $trackingInfo = [
                'no_resi' => $resi->no_resi,
                'ekspedisi' => $resi->ekspedisi,
                'status_kirim' => $resi->status_kirim,
                'tgl_kirim' => $resi->tgl_kirim,
                'tgl_terima' => $resi->tgl_terima,
                'pesanan' => [
                    'id_pesanan' => $resi->pesanan->id_pesanan,
                    'nama_penerima' => $resi->pesanan->nama_penerima,
                    'alamat_pengiriman' => $resi->pesanan->alamat_pengiriman,
                    'wilayah_pengiriman' => $resi->pesanan->wilayah_pengiriman
                ]
            ];
            
            return response()->json([
                'success' => true,
                'data' => $trackingInfo
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan server',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}