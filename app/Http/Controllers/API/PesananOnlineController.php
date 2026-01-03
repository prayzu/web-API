<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PesananOnline;
use App\Models\DetailPesananOnline;
use App\Models\UserCustomer;
use App\Models\Kaos;
use App\Models\Stok;
use App\Models\OngkirWilayah;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PesananOnlineController extends Controller
{
    // Customer: Buat pesanan baru
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'items' => 'required|array|min:1',
            'items.*.id_kaos' => 'required|exists:kaos,id_kaos',
            'items.*.qty' => 'required|integer|min:1',
            'wilayah_pengiriman' => 'required|exists:ongkir_wilayah,nama_wilayah',
            'alamat_pengiriman' => 'required|string',
            'nama_penerima' => 'required|string|max:100',
            'no_telepon_penerima' => 'required|string|max:20',
            'catatan_customer' => 'nullable|string'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }
        
        $customer = $request->user();
        
        DB::beginTransaction();
        try {
            $subtotalProduk = 0;
            $itemsData = [];
            
            // Validasi stok dan hitung subtotal
            foreach ($request->items as $item) {
                $kaos = Kaos::find($item['id_kaos']);
                // Gunakan lockForUpdate untuk mencegah race condition saat cek stok
                $stok = Stok::where('id_kaos', $item['id_kaos'])
                    ->lockForUpdate()
                    ->first();
                
                if (!$kaos || $kaos->status !== 'aktif') {
                    throw new \Exception("Produk {$item['id_kaos']} tidak aktif");
                }
                
                // Cek stok tersedia (tidak termasuk yang di-hold)
                if (!$stok || $stok->qty_tersedia < $item['qty']) {
                    throw new \Exception("Stok tidak cukup untuk produk {$kaos->merek_kaos}");
                }
                
                $subtotal = $kaos->harga_jual * $item['qty'];
                $subtotalProduk += $subtotal;
                
                $itemsData[] = [
                    'kaos' => $kaos,
                    'qty' => $item['qty'],
                    'subtotal' => $subtotal,
                    'laba' => ($kaos->harga_jual - $kaos->harga_pokok) * $item['qty']
                ];
            }
            
            // Hitung ongkir (1 kg = 3 kaos)
            $totalQty = array_sum(array_column($request->items, 'qty'));
            $beratKg = ceil($totalQty / 3);
            
            $ongkirWilayah = OngkirWilayah::where('nama_wilayah', $request->wilayah_pengiriman)
                ->where('status', 'aktif')
                ->first();
                
            if (!$ongkirWilayah) {
                throw new \Exception('Wilayah pengiriman tidak tersedia');
            }
            
            $ongkir = $ongkirWilayah->tarif_per_kg * $beratKg;
            $totalBayar = $subtotalProduk + $ongkir;
            
$idPesanan = $this->generateIdPesanan();


            // Buat pesanan (ID auto-generate dari trigger)
            $pesanan = PesananOnline::create([
    'id_pesanan' => $idPesanan, // 🔥 INI YANG KURANG
    'id_customer' => $customer->id_customer,
    'subtotal_produk' => $subtotalProduk,
    'wilayah_pengiriman' => $request->wilayah_pengiriman,
    'ongkir' => $ongkir,
    'total_bayar' => $totalBayar,
    'alamat_pengiriman' => $request->alamat_pengiriman,
    'nama_penerima' => $request->nama_penerima,
    'no_telepon_penerima' => $request->no_telepon_penerima,
    'catatan_customer' => $request->catatan_customer,
    'status' => 'pending_payment'
]);

            
            // Simpan detail pesanan dan HOLD stok
            foreach ($itemsData as $item) {
    $stok = Stok::where('id_kaos', $item['kaos']->id_kaos)
        ->lockForUpdate()
        ->first();

    if ($stok->qty_tersedia < $item['qty']) {
        throw new \Exception("Stok tidak mencukupi untuk {$item['kaos']->merek_kaos}");
    }

    // 🔥 PINDAHKAN STOK KE HOLD
    $stok->decrement('qty_tersedia', $item['qty']);
    $stok->increment('qty_hold', $item['qty']);

    DetailPesananOnline::create([
        'id_pesanan' => $pesanan->id_pesanan,
        'id_kaos' => $item['kaos']->id_kaos,
        'qty' => $item['qty'],
        'harga_satuan' => $item['kaos']->harga_jual,
        'subtotal' => $item['subtotal'],
        'laba' => $item['laba']
    ]);
}

            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Pesanan berhasil dibuat. Silakan upload bukti transfer.',
                'data' => [
                    'id_pesanan' => $pesanan->id_pesanan,
                    'total_bayar' => $totalBayar,
                    'status' => $pesanan->status,
                    'items' => $itemsData
                ]
            ], 201);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    private function generateIdPesanan()
{
    $last = PesananOnline::orderBy('id_pesanan', 'desc')->lockForUpdate()->first();

    $number = 1;
    if ($last) {
        $number = intval(substr($last->id_pesanan, -3)) + 1;
    }

    return 'PO' . date('Ymd') . str_pad($number, 3, '0', STR_PAD_LEFT);
}



    // Customer: List pesanan saya
    public function customerIndex(Request $request)
    {
        $customer = $request->user();
        
        $pesanan = PesananOnline::with(['detail.kaos', 'verifikasi', 'resiPengiriman'])
            ->where('id_customer', $customer->id_customer)
            ->orderBy('tgl_pesanan', 'desc')
            ->get();
        
        return response()->json([
            'success' => true,
            'data' => $pesanan
        ]);
    }
    
    // Customer: Detail pesanan saya
    public function customerShow($id)
    {
        $customer = request()->user();
        
        $pesanan = PesananOnline::with(['detail.kaos', 'verifikasi', 'resiPengiriman'])
            ->where('id_pesanan', $id)
            ->where('id_customer', $customer->id_customer)
            ->first();
            
        if (!$pesanan) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan'
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'data' => $pesanan
        ]);
    }
    
    // Admin/Kasir: List semua pesanan
    public function index(Request $request)
    {
        $query = PesananOnline::with(['customer', 'detail.kaos', 'verifikasi', 'resiPengiriman']);
        
        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }
        
        // Filter by date
        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('tgl_pesanan', [
                $request->start_date,
                $request->end_date
            ]);
        }
        
        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('id_pesanan', 'like', "%$search%")
                  ->orWhere('nama_penerima', 'like', "%$search%")
                  ->orWhereHas('customer', function($q2) use ($search) {
                      $q2->where('nama', 'like', "%$search%");
                  });
            });
        }
        
        $pesanan = $query->orderBy('tgl_pesanan', 'desc')
            ->paginate($request->get('per_page', 20));
        
        return response()->json([
            'success' => true,
            'data' => $pesanan
        ]);
    }
    
    // Admin/Kasir: Detail pesanan
    public function show($id)
    {
        $pesanan = PesananOnline::with(['customer', 'detail.kaos', 'verifikasi', 'resiPengiriman'])
            ->where('id_pesanan', $id)
            ->first();
            
        if (!$pesanan) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan'
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'data' => $pesanan
        ]);
    }
    
    // List pesanan by status
    public function byStatus($status)
    {
        $validStatus = ['pending_payment', 'waiting_verification', 'verified', 'processing', 'shipped', 'completed', 'cancelled', 'rejected'];
        
        if (!in_array($status, $validStatus)) {
            return response()->json([
                'success' => false,
                'message' => 'Status tidak valid'
            ], 400);
        }
        
        $pesanan = PesananOnline::with(['customer', 'detail.kaos', 'verifikasi'])
            ->where('status', $status)
            ->orderBy('tgl_pesanan', 'asc')
            ->get();
        
        return response()->json([
            'success' => true,
            'count' => $pesanan->count(),
            'data' => $pesanan
        ]);
    }
    
    // Update status pesanan
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:pending_payment,waiting_verification,verified,processing,shipped,completed,cancelled,rejected',
            'catatan_kasir' => 'nullable|string'
        ]);
        
        $pesanan = PesananOnline::find($id);
        
        if (!$pesanan) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan'
            ], 404);
        }
        
        // Jika status berubah ke cancelled/rejected, release stok hold
        if (in_array($request->status, ['cancelled', 'rejected']) && 
            !in_array($pesanan->status, ['cancelled', 'rejected'])) {
            
            DB::beginTransaction();
            try {
                foreach ($pesanan->detail as $detail) {
                    $stok = Stok::where('id_kaos', $detail->id_kaos)
                        ->lockForUpdate()
                        ->first();
                    if ($stok) {
                        $stok->decrement('qty_hold', $detail->qty);
                    }
                }
                
                $pesanan->update([
                    'status' => $request->status,
                    'catatan_kasir' => $request->catatan_kasir
                ]);
                
                DB::commit();
                
            } catch (\Exception $e) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage()
                ], 500);
            }
            
        } else {
            $pesanan->update([
                'status' => $request->status,
                'catatan_kasir' => $request->catatan_kasir
            ]);
        }
        
        return response()->json([
            'success' => true,
            'message' => 'Status pesanan berhasil diupdate',
            'data' => $pesanan->fresh(['customer', 'detail.kaos'])
        ]);
    }
    
    // Customer cancel pesanan
    public function cancelByCustomer(Request $request, $id)
    {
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
        
        // Hanya bisa cancel jika status masih pending_payment atau waiting_verification
        if (!in_array($pesanan->status, ['pending_payment', 'waiting_verification'])) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak bisa dibatalkan. Status: ' . $pesanan->status
            ], 400);
        }
        
        DB::beginTransaction();
        try {
            // Release stok hold
            foreach ($pesanan->detail as $detail) {
                $stok = Stok::where('id_kaos', $detail->id_kaos)
                    ->lockForUpdate()
                    ->first();
                if ($stok) {
                    $stok->decrement('qty_hold', $detail->qty);
                }
            }
            
            $pesanan->update([
                'status' => 'cancelled',
                'catatan_kasir' => 'Dibatalkan oleh customer'
            ]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Pesanan berhasil dibatalkan'
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // List pesanan menunggu verifikasi
    public function listVerification()
    {
        $pesanan = PesananOnline::with(['customer', 'detail.kaos', 'verifikasi'])
            ->where('status', 'waiting_verification')
            ->orderBy('tgl_pesanan', 'asc')
            ->get();
        
        return response()->json([
            'success' => true,
            'count' => $pesanan->count(),
            'data' => $pesanan
        ]);
    }
}