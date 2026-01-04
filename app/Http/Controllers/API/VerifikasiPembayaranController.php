<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\VerifikasiPembayaran;
use App\Models\PesananOnline;
use App\Models\Stok;
use App\Models\Notifikasi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class VerifikasiPembayaranController extends Controller
{
    // Customer: Upload bukti transfer
    public function uploadBukti(Request $request, $id)
    {
        $request->validate([
            'bukti_transfer' => 'required|image|mimes:jpg,jpeg,png|max:2048'
        ]);
        
        $customer = $request->user();
        
        $pesanan = PesananOnline::where('id_pesanan', $id)
            ->where('id_customer', $customer->id_customer)
            ->first();
            
        if (!$pesanan) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan'
            ], 404);
        }
        
        // Hanya bisa upload jika status pending_payment
        if ($pesanan->status !== 'pending_payment') {
            return response()->json([
                'success' => false,
                'message' => 'Status pesanan tidak sesuai untuk upload bukti'
            ], 400);
        }
        
        DB::beginTransaction();
        try {
            // Upload gambar
            $path = $request->file('bukti_transfer')->store('bukti_transfer', 'public');
            
            // Buat atau update verifikasi
            $verifikasi = VerifikasiPembayaran::updateOrCreate(
                ['id_pesanan' => $id],
                [
                    'bukti_transfer' => $path,
                    'status_verifikasi' => 'pending',
                    'upload_at' => now()
                ]
            );
            
            // Update status pesanan
            $pesanan->update(['status' => 'waiting_verification']);
            
            // Buat notifikasi untuk admin/kasir
            Notifikasi::create([
                'id_customer' => $customer->id_customer,
                'id_pesanan' => $id,
                'tipe' => 'status_update',
                'judul' => 'Bukti Transfer Diupload',
                'pesan' => "Customer {$customer->nama} telah mengupload bukti transfer untuk pesanan {$id}",
                'status_baca' => 'unread'
            ]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Bukti transfer berhasil diupload. Menunggu verifikasi admin.',
                'data' => [
                    'id_pesanan' => $id,
                    'bukti_url' => Storage::url($path)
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
    
    // Admin/Kasir: List pending verification
    public function pendingList()
    {
        $verifikasi = VerifikasiPembayaran::with(['pesanan.customer', 'pesanan.detail.kaos'])
            ->where('status_verifikasi', 'pending')
            ->orderBy('upload_at', 'asc')
            ->get();
        
        return response()->json([
            'success' => true,
            'count' => $verifikasi->count(),
            'data' => $verifikasi
        ]);
    }
    
    // Admin/Kasir: Verify pembayaran
    public function verify(Request $request, $id)
    {
        $request->validate([
            'catatan' => 'nullable|string'
        ]);
        
        $karyawan = $request->user();
        
        $verifikasi = VerifikasiPembayaran::with(['pesanan.detail'])
            ->where('id_pesanan', $id)
            ->first();
            
        if (!$verifikasi) {
            return response()->json([
                'success' => false,
                'message' => 'Data verifikasi tidak ditemukan'
            ], 404);
        }
        
        if ($verifikasi->status_verifikasi !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Pembayaran sudah diverifikasi sebelumnya'
            ], 400);
        }
        
        // Cek jika pesanan sudah expired (lebih dari 24 jam)
        if (
    $verifikasi->pesanan &&
    $verifikasi->pesanan->tgl_pesanan &&
    $verifikasi->pesanan->tgl_pesanan->diffInHours(now()) > 24
) {
    $this->autoExpirePesanan($verifikasi->pesanan);

    return response()->json([
        'success' => false,
        'message' => 'Pesanan sudah expired (lebih dari 24 jam)'
    ], 400);
}

        
        DB::beginTransaction();
        try {
            // Update verifikasi
            $verifikasi->update([
                'status_verifikasi' => 'approved',
                'verified_by' => $karyawan->id_karyawan,
                'verified_at' => now()
            ]);
            
            // Update status pesanan
            $verifikasi->pesanan->update([
                'status' => 'verified',
                'id_karyawan' => $karyawan->id_karyawan,
                'verified_at' => now(),
                'catatan_kasir' => $request->catatan
            ]);
            
            // PERBAIKAN: Cukup kurangi qty_tersedia saja, karena qty_hold sudah dikurangi saat pembuatan pesanan
            // ====== FINAL FIX: SAAT VERIFIKASI ======
foreach ($verifikasi->pesanan->detail as $detail) {
    $stok = Stok::where('id_kaos', $detail->id_kaos)
        ->lockForUpdate()
        ->first();

    if (!$stok) {
        throw new \Exception("Stok tidak ditemukan untuk {$detail->id_kaos}");
    }

    if ($stok->qty_hold < $detail->qty) {
        throw new \Exception("Stok hold tidak valid untuk {$detail->id_kaos}");
    }

    // 🔥 RESMI TERJUAL → LEPAS HOLD
    $stok->decrement('qty_hold', $detail->qty);
}

            
            // Buat notifikasi untuk customer
            Notifikasi::create([
                'id_customer' => $verifikasi->pesanan->id_customer,
                'id_pesanan' => $id,
                'tipe' => 'status_update',
                'judul' => 'Pembayaran Diverifikasi',
                'pesan' => "Pembayaran untuk pesanan {$id} telah diverifikasi. Pesanan sedang diproses.",
                'status_baca' => 'unread'
            ]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Pembayaran berhasil diverifikasi',
                'data' => $verifikasi->fresh(['pesanan.customer', 'karyawan'])
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // Admin/Kasir: Reject pembayaran
    public function reject(Request $request, $id)
    {
        $request->validate([
            'alasan_reject' => 'required|string'
        ]);
        
        $karyawan = $request->user();
        
        $verifikasi = VerifikasiPembayaran::with(['pesanan.detail'])
            ->where('id_pesanan', $id)
            ->first();
            
        if (!$verifikasi) {
            return response()->json([
                'success' => false,
                'message' => 'Data verifikasi tidak ditemukan'
            ], 404);
        }
        
        if ($verifikasi->status_verifikasi !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Pembayaran sudah diproses sebelumnya'
            ], 400);
        }
        
        DB::beginTransaction();
        try {
            // Update verifikasi
            $verifikasi->update([
                'status_verifikasi' => 'rejected',
                'verified_by' => $karyawan->id_karyawan,
                'verified_at' => now(),
                'alasan_reject' => $request->alasan_reject
            ]);
            
            // Update status pesanan dan release stok hold
            $verifikasi->pesanan->update([
                'status' => 'rejected',
                'id_karyawan' => $karyawan->id_karyawan,
                'catatan_kasir' => "Pembayaran ditolak: " . $request->alasan_reject
            ]);
            
            // Release stok hold dan kembalikan ke qty_tersedia
            foreach ($verifikasi->pesanan->detail as $detail) {
                
                $stok = Stok::where('id_kaos', $detail->id_kaos)
                    ->lockForUpdate()
                    ->first();
                if ($stok) {
                    // Kurangi qty_hold dan tambah kembali ke qty_tersedia
                    $stok->decrement('qty_hold', $detail->qty);
                    $stok->increment('qty_tersedia', $detail->qty); // Kembalikan stok
                }
            }
            
            // Buat notifikasi untuk customer
            Notifikasi::create([
                'id_customer' => $verifikasi->pesanan->id_customer,
                'id_pesanan' => $id,
                'tipe' => 'status_update',
                'judul' => 'Pembayaran Ditolak',
                'pesan' => "Pembayaran untuk pesanan {$id} ditolak. Alasan: " . $request->alasan_reject,
                'status_baca' => 'unread'
            ]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Pembayaran ditolak',
                'data' => $verifikasi->fresh(['pesanan.customer'])
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // Auto expire pesanan (release stok hold dan update status)
    private function autoExpirePesanan($pesanan)
    {
        DB::beginTransaction();
        try {
            // Release stok hold dan kembalikan ke qty_tersedia
            foreach ($pesanan->detail as $detail) {
                $stok = Stok::where('id_kaos', $detail->id_kaos)
    ->lockForUpdate()
    ->first();

                if ($stok) {
                    $stok->decrement('qty_hold', $detail->qty);
                    $stok->increment('qty_tersedia', $detail->qty); // Kembalikan stok
                }
            }

            // Update pesanan status
            $pesanan->update([
                'status' => 'expired',
                'catatan_kasir' => 'Pesanan expired (lebih dari 24 jam tidak diverifikasi)'
            ]);

            // Mark related verifikasi as expired if exists
            $verifikasi = VerifikasiPembayaran::where('id_pesanan', $pesanan->id_pesanan)->first();
            if ($verifikasi) {
                $verifikasi->update([
                    'status_verifikasi' => 'expired'
                ]);
            }

            // Notify customer
            Notifikasi::create([
                'id_customer' => $pesanan->id_customer,
                'id_pesanan' => $pesanan->id_pesanan,
                'tipe' => 'status_update',
                'judul' => 'Pesanan Expired',
                'pesan' => "Pesanan {$pesanan->id_pesanan} telah expired karena tidak diverifikasi dalam 24 jam.",
                'status_baca' => 'unread'
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Auto expire failed: ' . $e->getMessage());
        }
    }
    
    // History verifikasi
    public function history(Request $request)
    {
        $query = VerifikasiPembayaran::with(['pesanan.customer', 'karyawan']);
        
        // Filter by status
        if ($request->has('status')) {
            $query->where('status_verifikasi', $request->status);
        }
        
        // Filter by date
        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('verified_at', [
                $request->start_date,
                $request->end_date
            ]);
        }
        
        // Filter by verified_by
        if ($request->has('verified_by')) {
            $query->where('verified_by', $request->verified_by);
        }
        
        $verifikasi = $query->orderBy('verified_at', 'desc')
            ->paginate($request->get('per_page', 20));
        
        return response()->json([
            'success' => true,
            'data' => $verifikasi
        ]);
    }
}