<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PenjualanOffline;
use App\Models\PesananOnline;
use App\Models\DetailPenjualanOffline;
use App\Models\DetailPesananOnline;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;



class LaporanController extends Controller
{
    // Laporan penjualan umum
    public function penjualan(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'tipe' => 'nullable|in:offline,online,all'
        ]);
        
        $startDate = $request->start_date;
        $endDate = $request->end_date;
        $tipe = $request->get('tipe', 'all');
        
        $laporan = [];
        
        // Penjualan Offline
        if ($tipe === 'all' || $tipe === 'offline') {
            $offline = PenjualanOffline::with(['karyawan'])
                ->whereBetween('tgl_transaksi', [$startDate, $endDate])
                ->get();
                
            $totalOffline = $offline->sum('total_harga');
            $labaOffline = DetailPenjualanOffline::whereIn('id_transaksi', $offline->pluck('id_transaksi'))
                ->sum('laba');
            
            $laporan['offline'] = [
                'jumlah_transaksi' => $offline->count(),
                'total_penjualan' => (float) $totalOffline,
                'total_laba' => (float) $labaOffline,
                'rata_rata_transaksi' => $offline->count() > 0 ? $totalOffline / $offline->count() : 0,
                'transaksi' => $offline
            ];
        }
        
        // Penjualan Online
        if ($tipe === 'all' || $tipe === 'online') {
            $online = PesananOnline::with(['customer'])
                ->where('status', 'completed')
                ->whereBetween('tgl_pesanan', [$startDate, $endDate])
                ->get();
                
            $totalOnline = $online->sum('total_bayar');
            $labaOnline = DetailPesananOnline::whereIn('id_pesanan', $online->pluck('id_pesanan'))
                ->sum('laba');
            
            $laporan['online'] = [
                'jumlah_transaksi' => $online->count(),
                'total_penjualan' => (float) $totalOnline,
                'total_laba' => (float) $labaOnline,
                'rata_rata_transaksi' => $online->count() > 0 ? $totalOnline / $online->count() : 0,
                'transaksi' => $online
            ];
        }
        
        // Total semua
        if ($tipe === 'all') {
            $totalPenjualan = ($laporan['offline']['total_penjualan'] ?? 0) + ($laporan['online']['total_penjualan'] ?? 0);
            $totalLaba = ($laporan['offline']['total_laba'] ?? 0) + ($laporan['online']['total_laba'] ?? 0);
            $totalTransaksi = ($laporan['offline']['jumlah_transaksi'] ?? 0) + ($laporan['online']['jumlah_transaksi'] ?? 0);
            
            $laporan['summary'] = [
                'total_penjualan' => $totalPenjualan,
                'total_laba' => $totalLaba,
                'total_transaksi' => $totalTransaksi,
                'periode' => Carbon::parse($startDate)->format('d/m/Y') . ' - ' . Carbon::parse($endDate)->format('d/m/Y')
            ];
        }
        
        return response()->json([
            'success' => true,
            'data' => $laporan
        ]);
    }
    
    // Laporan laba rugi
    public function labaRugi(Request $request)
    {
        $request->validate([
            'bulan' => 'required|integer|between:1,12',
            'tahun' => 'required|integer|min:2020'
        ]);
        
        $bulan = $request->bulan;
        $tahun = $request->tahun;
        
        // Pendapatan Offline
        $pendapatanOffline = PenjualanOffline::whereYear('tgl_transaksi', $tahun)
            ->whereMonth('tgl_transaksi', $bulan)
            ->sum('total_harga');
            
        $labaOffline = DetailPenjualanOffline::whereIn('id_transaksi', function($query) use ($tahun, $bulan) {
                $query->select('id_transaksi')
                    ->from('penjualan_offline')
                    ->whereYear('tgl_transaksi', $tahun)
                    ->whereMonth('tgl_transaksi', $bulan);
            })
            ->sum('laba');
        
        // Pendapatan Online
        $pendapatanOnline = PesananOnline::where('status', 'completed')
            ->whereYear('tgl_pesanan', $tahun)
            ->whereMonth('tgl_pesanan', $bulan)
            ->sum('total_bayar');
            
        $labaOnline = DetailPesananOnline::whereIn('id_pesanan', function($query) use ($tahun, $bulan) {
                $query->select('id_pesanan')
                    ->from('pesanan_online')
                    ->where('status', 'completed')
                    ->whereYear('tgl_pesanan', $tahun)
                    ->whereMonth('tgl_pesanan', $bulan);
            })
            ->sum('laba');
        
        $totalPendapatan = $pendapatanOffline + $pendapatanOnline;
        $totalLabaKotor = $labaOffline + $labaOnline;
        
        // Biaya operasional (dummy - bisa dikembangkan)
        $biayaOperasional = [
            'gaji_karyawan' => 15000000,
            'sewa_tempat' => 5000000,
            'listrik_air' => 1000000,
            'internet' => 500000,
            'lain_lain' => 1000000
        ];
        
        $totalBiaya = array_sum($biayaOperasional);
        $labaBersih = $totalLabaKotor - $totalBiaya;
        
        $laporan = [
            'periode' => Carbon::create($tahun, $bulan, 1)->format('F Y'),
            'pendapatan' => [
                'offline' => (float) $pendapatanOffline,
                'online' => (float) $pendapatanOnline,
                'total' => (float) $totalPendapatan
            ],
            'laba_kotor' => [
                'offline' => (float) $labaOffline,
                'online' => (float) $labaOnline,
                'total' => (float) $totalLabaKotor
            ],
            'biaya_operasional' => $biayaOperasional,
            'total_biaya' => (float) $totalBiaya,
            'laba_bersih' => (float) $labaBersih,
            'margin_laba' => $totalPendapatan > 0 ? ($labaBersih / $totalPendapatan) * 100 : 0
        ];
        
        return response()->json([
            'success' => true,
            'data' => $laporan
        ]);
    }
    
    // Laporan harian
    public function harian($tanggal)
    {
        $date = Carbon::parse($tanggal);
        
        // Offline
        $offline = PenjualanOffline::with(['karyawan'])
            ->whereDate('tgl_transaksi', $date)
            ->get();
            
        $totalOffline = $offline->sum('total_harga');
        $labaOffline = DetailPenjualanOffline::whereIn('id_transaksi', $offline->pluck('id_transaksi'))
            ->sum('laba');
        
        // Online
        $online = PesananOnline::with(['customer'])
            ->where('status', 'completed')
            ->whereDate('tgl_pesanan', $date)
            ->get();
            
        $totalOnline = $online->sum('total_bayar');
        $labaOnline = DetailPesananOnline::whereIn('id_pesanan', $online->pluck('id_pesanan'))
            ->sum('laba');
        
        $laporan = [
            'tanggal' => $date->format('d/m/Y'),
            'offline' => [
                'jumlah_transaksi' => $offline->count(),
                'total_penjualan' => (float) $totalOffline,
                'total_laba' => (float) $labaOffline,
                'transaksi' => $offline
            ],
            'online' => [
                'jumlah_transaksi' => $online->count(),
                'total_penjualan' => (float) $totalOnline,
                'total_laba' => (float) $labaOnline,
                'transaksi' => $online
            ],
            'summary' => [
                'total_transaksi' => $offline->count() + $online->count(),
                'total_penjualan' => $totalOffline + $totalOnline,
                'total_laba' => $labaOffline + $labaOnline
            ]
        ];
        
        return response()->json([
            'success' => true,
            'data' => $laporan
        ]);
    }
    
    // Laporan bulanan
    public function bulanan($bulan, $tahun)
    {
        // Data per hari dalam bulan
        $daysInMonth = Carbon::create($tahun, $bulan, 1)->daysInMonth;
        $dataHarian = [];
        
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = Carbon::create($tahun, $bulan, $day);
            
            // Offline
            $offline = PenjualanOffline::whereDate('tgl_transaksi', $date)->get();
            $totalOffline = $offline->sum('total_harga');
            
            // Online
            $online = PesananOnline::where('status', 'completed')
                ->whereDate('tgl_pesanan', $date)
                ->get();
            $totalOnline = $online->sum('total_bayar');
            
            $dataHarian[] = [
                'tanggal' => $date->format('d/m/Y'),
                'offline_transaksi' => $offline->count(),
                'offline_total' => (float) $totalOffline,
                'online_transaksi' => $online->count(),
                'online_total' => (float) $totalOnline,
                'total_harian' => (float) ($totalOffline + $totalOnline)
            ];
        }
        
        // Summary bulanan
        $totalOfflineBulanan = PenjualanOffline::whereYear('tgl_transaksi', $tahun)
            ->whereMonth('tgl_transaksi', $bulan)
            ->sum('total_harga');
            
        $totalOnlineBulanan = PesananOnline::where('status', 'completed')
            ->whereYear('tgl_pesanan', $tahun)
            ->whereMonth('tgl_pesanan', $bulan)
            ->sum('total_bayar');
        
        $laporan = [
            'periode' => Carbon::create($tahun, $bulan, 1)->format('F Y'),
            'data_harian' => $dataHarian,
            'summary' => [
                'offline_total' => (float) $totalOfflineBulanan,
                'online_total' => (float) $totalOnlineBulanan,
                'grand_total' => (float) ($totalOfflineBulanan + $totalOnlineBulanan)
            ]
        ];
        
        return response()->json([
            'success' => true,
            'data' => $laporan
        ]);
    }
    
    // Laporan tahunan
    public function tahunan($tahun)
    {
        $dataBulanan = [];
        
        for ($month = 1; $month <= 12; $month++) {
            // Offline
            $offline = PenjualanOffline::whereYear('tgl_transaksi', $tahun)
                ->whereMonth('tgl_transaksi', $month)
                ->get();
            $totalOffline = $offline->sum('total_harga');
            
            // Online
            $online = PesananOnline::where('status', 'completed')
                ->whereYear('tgl_pesanan', $tahun)
                ->whereMonth('tgl_pesanan', $month)
                ->get();
            $totalOnline = $online->sum('total_bayar');
            
            $dataBulanan[] = [
                'bulan' => Carbon::create($tahun, $month, 1)->format('F'),
                'offline_total' => (float) $totalOffline,
                'online_total' => (float) $totalOnline,
                'total_bulanan' => (float) ($totalOffline + $totalOnline)
            ];
        }
        
        // Summary tahunan
        $totalOfflineTahunan = PenjualanOffline::whereYear('tgl_transaksi', $tahun)
            ->sum('total_harga');
            
        $totalOnlineTahunan = PesananOnline::where('status', 'completed')
            ->whereYear('tgl_pesanan', $tahun)
            ->sum('total_bayar');
        
        $laporan = [
            'tahun' => $tahun,
            'data_bulanan' => $dataBulanan,
            'summary' => [
                'offline_total' => (float) $totalOfflineTahunan,
                'online_total' => (float) $totalOnlineTahunan,
                'grand_total' => (float) ($totalOfflineTahunan + $totalOnlineTahunan)
            ]
        ];
        
        return response()->json([
            'success' => true,
            'data' => $laporan
        ]);
    }
    
    // Laporan by kasir dengan filter tanggal
public function byKasir(Request $request, $id_karyawan)
{
    $request->validate([
        'start_date' => 'nullable|date',
        'end_date' => 'nullable|date|after_or_equal:start_date',
    ]);
    
    $startDate = $request->get('start_date');
    $endDate = $request->get('end_date');
    
    // Query transaksi
    $query = PenjualanOffline::with(['detail.kaos'])
        ->where('id_karyawan', $id_karyawan);
    
    // Tambahkan filter tanggal jika ada
    if ($startDate && $endDate) {
        $query->whereBetween('tgl_transaksi', [$startDate, $endDate]);
    }
    
    $transaksi = $query->orderBy('tgl_transaksi', 'desc')
        ->get();
    
    $totalPenjualan = $transaksi->sum('total_harga');
    $totalLaba = DetailPenjualanOffline::whereIn('id_transaksi', $transaksi->pluck('id_transaksi'))
        ->sum('laba');
    
    // Format response untuk frontend
    $transaksiFormatted = $transaksi->map(function ($item) {
        $jumlahItem = $item->detail->sum('qty');
        
        return [
            'id_transaksi' => $item->id_transaksi,
            'tgl_transaksi' => $item->tgl_transaksi,
            'tanggal' => $item->tgl_transaksi->format('Y-m-d'),
            'waktu' => $item->tgl_transaksi->format('H:i:s'),
            'total_harga' => (float) $item->total_harga,
            'metode_bayar' => $item->metode_bayar,
            'bayar' => (float) $item->bayar,
            'kembalian' => (float) $item->kembalian,
            'jumlah_item' => $jumlahItem,
            'detail' => $item->detail->map(function ($detail) {
                return [
                    'id_kaos' => $detail->id_kaos,
                    'qty' => $detail->qty,
                    'harga_satuan' => (float) $detail->harga_satuan,
                    'subtotal' => (float) $detail->subtotal,
                    'kaos' => $detail->kaos ? [
                        'merek_kaos' => $detail->kaos->merek_kaos,
                        'type_kaos' => $detail->kaos->type_kaos,
                        'warna_kaos' => $detail->kaos->warna_kaos,
                        'size' => $detail->kaos->size
                    ] : null
                ];
            })
        ];
    });
    
    // Hitung rata-rata
    $rataRata = $transaksi->count() > 0 ? $totalPenjualan / $transaksi->count() : 0;
    
    return response()->json([
        'success' => true,
        'id_karyawan' => $id_karyawan,
        'periode' => [
            'start_date' => $startDate,
            'end_date' => $endDate
        ],
        'jumlah_transaksi' => $transaksi->count(),
        'total_penjualan' => (float) $totalPenjualan,
        'total_laba' => (float) $totalLaba,
        'rata_rata_transaksi' => (float) $rataRata,
        'data' => $transaksiFormatted
    ]);
}
    
    // Export PDF (placeholder)
    public function exportPdf(Request $request)
{
    $request->validate([
        'start_date' => 'required|date',
        'end_date' => 'required|date|after_or_equal:start_date',
        'tipe' => 'nullable|in:offline,online,all'
    ]);

    $startDate = $request->start_date;
    $endDate   = $request->end_date;
    $tipe      = $request->get('tipe', 'all');

    $data = [];
    $summary = [
        'total_penjualan' => 0,
        'total_laba' => 0,
        'total_transaksi' => 0
    ];

    // ================= OFFLINE =================
    if ($tipe === 'offline' || $tipe === 'all') {
        $offline = PenjualanOffline::with('karyawan')
            ->whereBetween('tgl_transaksi', [$startDate, $endDate])
            ->get();

        $labaOffline = DetailPenjualanOffline::whereIn(
            'id_transaksi',
            $offline->pluck('id_transaksi')
        )->sum('laba');

        $data['offline'] = [
            'transaksi' => $offline,
            'total_penjualan' => $offline->sum('total_harga'),
            'total_laba' => $labaOffline
        ];

        $summary['total_penjualan'] += $offline->sum('total_harga');
        $summary['total_laba'] += $labaOffline;
        $summary['total_transaksi'] += $offline->count();
    }

    // ================= ONLINE =================
    if ($tipe === 'online' || $tipe === 'all') {
        $online = PesananOnline::with('customer')
            ->where('status', 'completed')
            ->whereBetween('tgl_pesanan', [$startDate, $endDate])
            ->get();

        $labaOnline = DetailPesananOnline::whereIn(
            'id_pesanan',
            $online->pluck('id_pesanan')
        )->sum('laba');

        $data['online'] = [
            'transaksi' => $online,
            'total_penjualan' => $online->sum('total_bayar'),
            'total_laba' => $labaOnline
        ];

        $summary['total_penjualan'] += $online->sum('total_bayar');
        $summary['total_laba'] += $labaOnline;
        $summary['total_transaksi'] += $online->count();
    }

    // ================= GENERATE PDF =================
    $pdf = Pdf::loadView('pdf.laporan-penjualan', [
        'data' => $data,
        'summary' => $summary,
        'start' => $startDate,
        'end' => $endDate,
        'tipe' => strtoupper($tipe)
    ])->setPaper('A4', 'portrait');

    return $pdf->download(
        "laporan_penjualan_{$tipe}_{$startDate}_{$endDate}.pdf"
    );
}

    
    // Export Excel (placeholder)
    public function exportExcel(Request $request)
{
    $request->validate([
        'start_date' => 'required|date',
        'end_date' => 'required|date|after_or_equal:start_date',
        'tipe' => 'nullable|in:offline,online,all'
    ]);

    $filename = "laporan_penjualan_{$request->start_date}_{$request->end_date}.csv";

    $headers = [
        "Content-Type" => "text/csv; charset=UTF-8",
        "Content-Disposition" => "attachment; filename=\"$filename\"",
    ];

    $callback = function () use ($request) {
        // UTF-8 BOM biar Excel Windows aman
        echo "\xEF\xBB\xBF";

        $file = fopen('php://output', 'w');

        // HEADER KOLOM
        fputcsv($file, [
            'Tipe',
            'ID Transaksi',
            'Tanggal',
            'Nama',
            'Metode Bayar',
            'Total',
            'Laba'
        ]);

        // ================= OFFLINE =================
        if ($request->tipe === 'offline' || $request->tipe === 'all' || !$request->tipe) {
            $offline = PenjualanOffline::with('karyawan')
                ->whereBetween('tgl_transaksi', [$request->start_date, $request->end_date])
                ->get();

            foreach ($offline as $trx) {
                fputcsv($file, [
                    'Offline',
                    $trx->id_transaksi,
                    $trx->tgl_transaksi,
                    $trx->karyawan->nama ?? '-',
                    $trx->metode_bayar,
                    $trx->total_harga,
                    DetailPenjualanOffline::where('id_transaksi', $trx->id_transaksi)->sum('laba')
                ]);
            }
        }

        // ================= ONLINE =================
        if ($request->tipe === 'online' || $request->tipe === 'all' || !$request->tipe) {
            $online = PesananOnline::with('customer')
                ->where('status', 'completed')
                ->whereBetween('tgl_pesanan', [$request->start_date, $request->end_date])
                ->get();

            foreach ($online as $trx) {
                fputcsv($file, [
                    'Online',
                    $trx->id_pesanan,
                    $trx->tgl_pesanan,
                    $trx->customer->nama ?? '-',
                    'TRANSFER',
                    $trx->total_bayar,
                    DetailPesananOnline::where('id_pesanan', $trx->id_pesanan)->sum('laba')
                ]);
            }
        }

        fclose($file);
    };

    return response()->stream($callback, 200, $headers);
}




    public function chartData(Request $request)
{
    $request->validate([
        'type' => 'required|in:daily,monthly,yearly',
        'period' => 'required|date'
    ]);
    
    // Implementasi chart data
    return response()->json([
        'success' => true,
        'data' => [
            'labels' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
            'datasets' => [
                [
                    'label' => 'Penjualan Offline',
                    'data' => [1000000, 1200000, 800000, 1500000, 2000000, 1800000]
                ],
                [
                    'label' => 'Penjualan Online',
                    'data' => [500000, 800000, 600000, 900000, 1200000, 1000000]
                ]
            ]
        ]
    ]);
}

public function bestSellingProducts(Request $request)
{
    $request->validate([
        'limit' => 'nullable|integer|min:1|max:50',
        'period' => 'nullable|date_format:Y-m'
    ]);
    
    $limit = $request->get('limit', 10);
    
    // Query produk terlaris
    $bestSellers = DB::table('detail_penjualan_offline as dpo')
        ->join('kaos', 'dpo.id_kaos', '=', 'kaos.id_kaos')
        ->select(
            'kaos.id_kaos',
            'kaos.merek_kaos',
            'kaos.type_kaos',
            'kaos.size',
            DB::raw('SUM(dpo.qty) as total_terjual'),
            DB::raw('SUM(dpo.subtotal) as total_penjualan')
        )
        ->groupBy('kaos.id_kaos', 'kaos.merek_kaos', 'kaos.type_kaos', 'kaos.size')
        ->orderByDesc('total_terjual')
        ->limit($limit)
        ->get();
    
    return response()->json([
        'success' => true,
        'data' => $bestSellers,
        'meta' => ['limit' => $limit]
    ]);
}
}