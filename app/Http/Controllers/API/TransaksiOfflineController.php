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
use Illuminate\Support\Facades\Log;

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
                // Gunakan lockForUpdate untuk mencegah race condition saat update stok
                $stok = Stok::where('id_kaos', $item['id_kaos'])
                    ->lockForUpdate()
                    ->first();
                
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
            
        } catch (\Throwable $e) {
                DB::rollBack();
    
                Log::error('Transaksi gagal: ' . $e->getMessage(), [
                    'trace' => $e->getTraceAsString(),
                    'request' => $request->all()
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'Transaksi gagal: ' . $e->getMessage()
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
    
    // Format untuk thermal printer (40 karakter per line)
    $strukText = "========================================\n";
    $strukText .= str_pad("DISTROZONE", 40, " ", STR_PAD_BOTH) . "\n";
    $strukText .= "Jl. Raya Pegangsaan Timur\n";
    $strukText .= "No.29H Kelapa Gading, Jakarta\n";
    $strukText .= "Telp: (021) 1234-5678\n";
    $strukText .= "========================================\n";
    $strukText .= "No Transaksi : " . $transaksi->id_transaksi . "\n";
    $strukText .= "Tanggal      : " . $transaksi->tgl_transaksi->format('d/m/Y H:i') . "\n";
    $strukText .= "Kasir        : " . substr($transaksi->karyawan->nama, 0, 20) . "\n";
    $strukText .= "----------------------------------------\n";
    
    // Header tabel item
    $strukText .= str_pad("ITEM", 20) . 
                  str_pad("QTY", 5, " ", STR_PAD_LEFT) . 
                  str_pad("HARGA", 8, " ", STR_PAD_LEFT) . 
                  str_pad("SUBTOTAL", 12, " ", STR_PAD_LEFT) . "\n";
    $strukText .= "----------------------------------------\n";
    
    foreach ($transaksi->detail as $item) {
        // Format nama produk dengan size
        $produkName = $item->kaos->merek_kaos . " (" . $item->kaos->size . ")";
        
        // Potong jika terlalu panjang
        if (strlen($produkName) > 20) {
            $produkName = substr($produkName, 0, 17) . "...";
        }
        
        // Format baris item
        $line = str_pad($produkName, 20);
        $line .= str_pad($item->qty, 5, " ", STR_PAD_LEFT);
        $line .= str_pad(number_format($item->harga_satuan, 0, ',', '.'), 8, " ", STR_PAD_LEFT);
        $line .= str_pad(number_format($item->subtotal, 0, ',', '.'), 12, " ", STR_PAD_LEFT);
        
        $strukText .= $line . "\n";
    }
    
    $strukText .= "----------------------------------------\n";
    
    // Format total dengan alignment
    $strukText .= str_pad("TOTAL", 33) . 
                  str_pad(number_format($transaksi->total_harga, 0, ',', '.'), 12, " ", STR_PAD_LEFT) . "\n";
    $strukText .= str_pad("BAYAR", 33) . 
                  str_pad(number_format($transaksi->bayar, 0, ',', '.'), 12, " ", STR_PAD_LEFT) . "\n";
    
    // Jika ada kembalian, tambahkan baris kembalian
    if ($transaksi->kembalian > 0) {
        $strukText .= str_pad("KEMBALI", 33) . 
                      str_pad(number_format($transaksi->kembalian, 0, ',', '.'), 12, " ", STR_PAD_LEFT) . "\n";
    }
    
    $strukText .= "----------------------------------------\n";
    $strukText .= "Metode Bayar : " . strtoupper($transaksi->metode_bayar) . "\n";
    
    // Tambahkan catatan jika ada
    if ($transaksi->catatan) {
        $strukText .= "Catatan      : " . substr($transaksi->catatan, 0, 26) . "\n";
    }
    
    $strukText .= "========================================\n";
    $strukText .= str_pad("TERIMA KASIH", 40, " ", STR_PAD_BOTH) . "\n";
    $strukText .= str_pad("TELAH BERBELANJA", 40, " ", STR_PAD_BOTH) . "\n";
    $strukText .= str_pad("DI DISTROZONE", 40, " ", STR_PAD_BOTH) . "\n";
    $strukText .= "========================================\n";
    $strukText .= "\n\n\n"; // Space untuk memotong kertas
    
    return response()->json([
        'success' => true,
        'struk_text' => $strukText,
        'struk_html' => view('struk.transaksi', compact('transaksi'))->render(),
        'data' => $transaksi,
        'printer_ready' => true,
        'chars_per_line' => 40
    ]);
}

    public function todaySummary()
{
    $today = today();
    
    $transaksiHariIni = PenjualanOffline::whereDate('tgl_transaksi', $today)->get();
    
    return response()->json([
        'success' => true,
        'tanggal' => $today->format('Y-m-d'),
        'data' => [
            'jumlah_transaksi' => $transaksiHariIni->count(),
            'total_penjualan' => $transaksiHariIni->sum('total_harga'),
            'rata_rata_transaksi' => $transaksiHariIni->avg('total_harga'),
            'transaksi_terakhir' => $transaksiHariIni->sortByDesc('tgl_transaksi')->first()
        ]
    ]);
}

// Tambahkan method cancel/refund
public function cancel($id)
{
    $transaksi = PenjualanOffline::findOrFail($id);
    
    DB::beginTransaction();
    try {
        // Kembalikan stok
        foreach ($transaksi->detail as $item) {
            Stok::where('id_kaos', $item->id_kaos)
                ->increment('qty_tersedia', $item->qty);
        }
        
        // Update status transaksi
        $transaksi->update(['status' => 'cancelled']);
        
        DB::commit();
        
        return response()->json(['success' => true, 'message' => 'Transaksi dibatalkan']);
    } catch (\Exception $e) {
        DB::rollBack();
        return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
    }
}

// Tambahkan method details
public function details($id)
{
    $details = DetailPenjualanOffline::with('kaos')
        ->where('id_transaksi', $id)
        ->get();
    
    return response()->json(['success' => true, 'data' => $details]);
}

}