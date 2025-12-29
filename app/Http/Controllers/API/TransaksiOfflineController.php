<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PenjualanOffline;
use App\Models\DetailPenjualanOffline;
use App\Models\Kaos;
use App\Models\Stok;
use App\Models\Karyawan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TransaksiOfflineController extends Controller
{
    // Buat transaksi baru
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id_karyawan' => 'required|exists:karyawan,id_karyawan',
            'items' => 'required|array|min:1',
            'items.*.id_kaos' => 'required|exists:kaos,id_kaos',
            'items.*.qty' => 'required|integer|min:1',
            'metode_bayar' => 'required|in:tunai,qris,transfer',
            'bayar' => 'required|numeric|min:0',
            'catatan' => 'nullable|string'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }
        
        DB::beginTransaction();
        try {
            $totalHarga = 0;
            $totalLaba = 0;
            $itemsData = [];
            
            // Validasi stok dan hitung total
            foreach ($request->items as $item) {
                $kaos = Kaos::find($item['id_kaos']);
                $stok = Stok::where('id_kaos', $item['id_kaos'])->first();
                
                if (!$kaos || $kaos->status !== 'aktif') {
                    throw new \Exception("Produk {$item['id_kaos']} tidak aktif atau tidak ditemukan");
                }
                
                if (!$stok || $stok->qty_tersedia < $item['qty']) {
                    throw new \Exception("Stok tidak cukup untuk produk {$kaos->merek_kaos} (tersedia: {$stok->qty_tersedia}, dibutuhkan: {$item['qty']})");
                }
                
                // Hitung subtotal dan laba
                $subtotal = $kaos->harga_jual * $item['qty'];
                $laba = ($kaos->harga_jual - $kaos->harga_pokok) * $item['qty'];
                
                $totalHarga += $subtotal;
                $totalLaba += $laba;
                
                $itemsData[] = [
                    'kaos' => $kaos,
                    'stok' => $stok,
                    'qty' => $item['qty'],
                    'subtotal' => $subtotal,
                    'laba' => $laba
                ];
            }
            
            // Validasi pembayaran
            if ($request->metode_bayar === 'tunai' && $request->bayar < $totalHarga) {
                throw new \Exception("Pembayaran tunai kurang. Total: {$totalHarga}, Bayar: {$request->bayar}");
            }
            
            $kembalian = $request->metode_bayar === 'tunai' ? max(0, $request->bayar - $totalHarga) : 0;
            
            // Buat transaksi (ID akan auto-generate dari trigger)
            $transaksi = PenjualanOffline::create([
                'id_karyawan' => $request->id_karyawan,
                'total_harga' => $totalHarga,
                'metode_bayar' => $request->metode_bayar,
                'bayar' => $request->bayar,
                'kembalian' => $kembalian,
                'catatan' => $request->catatan
            ]);
            
            // Simpan detail dan update stok
            foreach ($itemsData as $item) {
                // Update stok
                $item['stok']->decrement('qty_tersedia', $item['qty']);
                
                // Simpan detail transaksi
                DetailPenjualanOffline::create([
                    'id_transaksi' => $transaksi->id_transaksi,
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
                'message' => 'Transaksi berhasil',
                'data' => [
                    'id_transaksi' => $transaksi->id_transaksi,
                    'tgl_transaksi' => $transaksi->tgl_transaksi,
                    'total_harga' => $totalHarga,
                    'total_laba' => $totalLaba,
                    'metode_bayar' => $transaksi->metode_bayar,
                    'bayar' => $transaksi->bayar,
                    'kembalian' => $transaksi->kembalian,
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
    
    // List transaksi
    public function index(Request $request)
    {
        $query = PenjualanOffline::with(['karyawan', 'detail.kaos']);
        
        // Filter by date range
        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('tgl_transaksi', [
                $request->start_date,
                $request->end_date
            ]);
        }
        
        // Filter by karyawan
        if ($request->has('id_karyawan')) {
            $query->where('id_karyawan', $request->id_karyawan);
        }
        
        // Filter by metode bayar
        if ($request->has('metode_bayar')) {
            $query->where('metode_bayar', $request->metode_bayar);
        }
        
        $transaksi = $query->orderBy('tgl_transaksi', 'desc')
            ->paginate($request->get('per_page', 20));
        
        return response()->json([
            'success' => true,
            'data' => $transaksi
        ]);
    }
    
    // Detail transaksi
    public function show($id)
    {
        $transaksi = PenjualanOffline::with(['karyawan', 'detail.kaos'])
            ->where('id_transaksi', $id)
            ->first();
            
        if (!$transaksi) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan'
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'data' => $transaksi
        ]);
    }
    
    // Transaksi harian
    public function harian($tanggal)
    {
        $transaksi = PenjualanOffline::with(['karyawan', 'detail.kaos'])
            ->whereDate('tgl_transaksi', $tanggal)
            ->orderBy('tgl_transaksi', 'desc')
            ->get();
        
        $totalHarian = $transaksi->sum('total_harga');
        $totalLaba = DetailPenjualanOffline::whereIn('id_transaksi', $transaksi->pluck('id_transaksi'))
            ->sum('laba');
        
        return response()->json([
            'success' => true,
            'tanggal' => $tanggal,
            'jumlah_transaksi' => $transaksi->count(),
            'total_penjualan' => $totalHarian,
            'total_laba' => $totalLaba,
            'data' => $transaksi
        ]);
    }
    
    // Transaksi by kasir
    public function byKasir($id_karyawan)
    {
        $transaksi = PenjualanOffline::with(['karyawan', 'detail.kaos'])
            ->where('id_karyawan', $id_karyawan)
            ->orderBy('tgl_transaksi', 'desc')
            ->get();
        
        return response()->json([
            'success' => true,
            'data' => $transaksi
        ]);
    }
    
    // Generate struk (simulasi)
    public function generateStruk($id)
    {
        $transaksi = PenjualanOffline::with(['karyawan', 'detail.kaos'])
            ->where('id_transaksi', $id)
            ->first();
            
        if (!$transaksi) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan'
            ], 404);
        }
        
        // Format struk untuk cetak (bisa diimplementasi dengan PDF/thermal printer)
        $struk = [
            'header' => [
                'nama_toko' => 'DistroZone',
                'alamat' => 'Jln. Raya Pegangsaan Timur No.29H, Kelapa Gading, Jakarta',
                'tanggal' => $transaksi->tgl_transaksi->format('d/m/Y H:i:s'),
                'no_transaksi' => $transaksi->id_transaksi,
                'kasir' => $transaksi->karyawan->nama
            ],
            'items' => $transaksi->detail->map(function ($item) {
                return [
                    'produk' => $item->kaos->merek_kaos . ' - ' . $item->kaos->size,
                    'qty' => $item->qty,
                    'harga' => number_format($item->harga_satuan, 0, ',', '.'),
                    'subtotal' => number_format($item->subtotal, 0, ',', '.')
                ];
            }),
            'footer' => [
                'total_harga' => number_format($transaksi->total_harga, 0, ',', '.'),
                'metode_bayar' => strtoupper($transaksi->metode_bayar),
                'bayar' => number_format($transaksi->bayar, 0, ',', '.'),
                'kembalian' => number_format($transaksi->kembalian, 0, ',', '.'),
                'terima_kasih' => 'Terima kasih telah berbelanja di DistroZone!'
            ]
        ];
        
        return response()->json([
            'success' => true,
            'struk' => $struk,
            'raw_data' => $transaksi
        ]);
    }
}