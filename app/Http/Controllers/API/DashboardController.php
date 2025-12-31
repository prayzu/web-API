<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PenjualanOffline;
use App\Models\PesananOnline;
use App\Models\Kaos;
use App\Models\Stok;
use App\Models\UserCustomer;
use App\Models\Karyawan;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    // Statistik umum dashboard
    public function stats(Request $request)
    {
        $today = Carbon::today();
        $yesterday = Carbon::yesterday();
        $thisMonth = Carbon::now()->month;
        $thisYear = Carbon::now()->year;
        $lastMonth = Carbon::now()->subMonth()->month;
        
        // Penjualan hari ini
        $penjualanHariIniOffline = PenjualanOffline::whereDate('tgl_transaksi', $today)
            ->sum('total_harga');
            
        $penjualanHariIniOnline = PesananOnline::where('status', 'completed')
            ->whereDate('tgl_pesanan', $today)
            ->sum('total_bayar');
        
        $penjualanHariIni = $penjualanHariIniOffline + $penjualanHariIniOnline;
        
        // Penjualan kemarin
        $penjualanKemarinOffline = PenjualanOffline::whereDate('tgl_transaksi', $yesterday)
            ->sum('total_harga');
            
        $penjualanKemarinOnline = PesananOnline::where('status', 'completed')
            ->whereDate('tgl_pesanan', $yesterday)
            ->sum('total_bayar');
        
        $penjualanKemarin = $penjualanKemarinOffline + $penjualanKemarinOnline;
        
        // Persentase perubahan
        $persentasePerubahan = $penjualanKemarin > 0 ? 
            (($penjualanHariIni - $penjualanKemarin) / $penjualanKemarin) * 100 : 0;
        
        // Total produk
        $totalProduk = Kaos::where('status', 'aktif')->count();
        
        // Stok menipis
        $stokMenipis = Stok::whereHas('kaos', function($query) {
                $query->where('status', 'aktif');
            })
            ->whereRaw('qty_tersedia <= min_stok')
            ->count();
        
        // Total customer
        $totalCustomer = UserCustomer::where('status', 'aktif')->count();
        
        // Customer baru bulan ini
        $customerBaruBulanIni = UserCustomer::where('status', 'aktif')
            ->whereMonth('registered_at', $thisMonth)
            ->whereYear('registered_at', $thisYear)
            ->count();
        
        // Pesanan pending
        $pesananPending = PesananOnline::whereIn('status', ['pending_payment', 'waiting_verification', 'verified'])
            ->count();
        
        // Penjualan bulan ini
        $penjualanBulanIniOffline = PenjualanOffline::whereMonth('tgl_transaksi', $thisMonth)
            ->whereYear('tgl_transaksi', $thisYear)
            ->sum('total_harga');
            
        $penjualanBulanIniOnline = PesananOnline::where('status', 'completed')
            ->whereMonth('tgl_pesanan', $thisMonth)
            ->whereYear('tgl_pesanan', $thisYear)
            ->sum('total_bayar');
        
        $penjualanBulanIni = $penjualanBulanIniOffline + $penjualanBulanIniOnline;
        
        // Penjualan bulan lalu
        $penjualanBulanLaluOffline = PenjualanOffline::whereMonth('tgl_transaksi', $lastMonth)
            ->whereYear('tgl_transaksi', $thisYear)
            ->sum('total_harga');
            
        $penjualanBulanLaluOnline = PesananOnline::where('status', 'completed')
            ->whereMonth('tgl_pesanan', $lastMonth)
            ->whereYear('tgl_pesanan', $thisYear)
            ->sum('total_bayar');
        
        $penjualanBulanLalu = $penjualanBulanLaluOffline + $penjualanBulanLaluOnline;
        
        // Persentase perubahan bulanan
        $persentaseBulanan = $penjualanBulanLalu > 0 ?
            (($penjualanBulanIni - $penjualanBulanLalu) / $penjualanBulanLalu) * 100 : 0;
        
        return response()->json([
            'success' => true,
            'data' => [
                'penjualan_hari_ini' => (float) $penjualanHariIni,
                'penjualan_kemarin' => (float) $penjualanKemarin,
                'persentase_perubahan_harian' => round($persentasePerubahan, 2),
                'total_produk' => $totalProduk,
                'stok_menipis' => $stokMenipis,
                'total_customer' => $totalCustomer,
                'customer_baru_bulan_ini' => $customerBaruBulanIni,
                'pesanan_pending' => $pesananPending,
                'penjualan_bulan_ini' => (float) $penjualanBulanIni,
                'penjualan_bulan_lalu' => (float) $penjualanBulanLalu,
                'persentase_perubahan_bulanan' => round($persentaseBulanan, 2),
                'timestamp' => now()->format('Y-m-d H:i:s')
            ]
        ]);
    }
    
    // Statistik hari ini detail
    public function todayStats()
    {
        $today = Carbon::today();
        
        // Transaksi offline hari ini
        $transaksiOfflineHariIni = PenjualanOffline::with(['karyawan'])
            ->whereDate('tgl_transaksi', $today)
            ->get();
        
        $totalOfflineHariIni = $transaksiOfflineHariIni->sum('total_harga');
        $jumlahOfflineHariIni = $transaksiOfflineHariIni->count();
        
        // Transaksi online hari ini
        $transaksiOnlineHariIni = PesananOnline::with(['customer'])
            ->whereDate('tgl_pesanan', $today)
            ->get();
        
        $totalOnlineHariIni = $transaksiOnlineHariIni->where('status', 'completed')->sum('total_bayar');
        $jumlahOnlineHariIni = $transaksiOnlineHariIni->count();
        
        // Metode pembayaran offline
        $metodeBayar = [
            'tunai' => $transaksiOfflineHariIni->where('metode_bayar', 'tunai')->count(),
            'qris' => $transaksiOfflineHariIni->where('metode_bayar', 'qris')->count(),
            'transfer' => $transaksiOfflineHariIni->where('metode_bayar', 'transfer')->count()
        ];
        
        // Top kasir hari ini
        $topKasir = PenjualanOffline::select('id_karyawan', DB::raw('COUNT(*) as jumlah_transaksi'), DB::raw('SUM(total_harga) as total_penjualan'))
            ->whereDate('tgl_transaksi', $today)
            ->groupBy('id_karyawan')
            ->orderBy('total_penjualan', 'desc')
            ->with('karyawan')
            ->limit(5)
            ->get();
        
        return response()->json([
            'success' => true,
            'tanggal' => $today->format('d/m/Y'),
            'data' => [
                'offline' => [
                    'jumlah_transaksi' => $jumlahOfflineHariIni,
                    'total_penjualan' => (float) $totalOfflineHariIni,
                    'rata_rata_transaksi' => $jumlahOfflineHariIni > 0 ? $totalOfflineHariIni / $jumlahOfflineHariIni : 0,
                    'metode_bayar' => $metodeBayar
                ],
                'online' => [
                    'jumlah_transaksi' => $jumlahOnlineHariIni,
                    'total_penjualan' => (float) $totalOnlineHariIni,
                    'status_distribusi' => [
                        'pending' => $transaksiOnlineHariIni->where('status', 'pending_payment')->count(),
                        'waiting_verification' => $transaksiOnlineHariIni->where('status', 'waiting_verification')->count(),
                        'verified' => $transaksiOnlineHariIni->where('status', 'verified')->count(),
                        'processing' => $transaksiOnlineHariIni->where('status', 'processing')->count(),
                        'shipped' => $transaksiOnlineHariIni->where('status', 'shipped')->count(),
                        'completed' => $transaksiOnlineHariIni->where('status', 'completed')->count()
                    ]
                ],
                'total_hari_ini' => [
                    'transaksi' => $jumlahOfflineHariIni + $jumlahOnlineHariIni,
                    'penjualan' => (float) ($totalOfflineHariIni + $totalOnlineHariIni)
                ],
                'top_kasir' => $topKasir
            ]
        ]);
    }
    
    // Top produk
    public function topProducts(Request $request)
    {
        $limit = $request->get('limit', 10);
        $period = $request->get('period', 'month'); // day, week, month, year
        
        $startDate = match($period) {
            'day' => Carbon::today(),
            'week' => Carbon::now()->startOfWeek(),
            'month' => Carbon::now()->startOfMonth(),
            'year' => Carbon::now()->startOfYear(),
            default => Carbon::now()->startOfMonth()
        };
        
        // Top produk dari penjualan offline
        $topOffline = DB::table('detail_penjualan_offline as dpo')
            ->join('penjualan_offline as po', 'dpo.id_transaksi', '=', 'po.id_transaksi')
            ->join('kaos as k', 'dpo.id_kaos', '=', 'k.id_kaos')
            ->select(
                'k.id_kaos',
                'k.merek_kaos',
                'k.type_kaos',
                'k.warna_kaos',
                'k.size',
                DB::raw('SUM(dpo.qty) as total_terjual'),
                DB::raw('SUM(dpo.subtotal) as total_penjualan')
            )
            ->where('po.tgl_transaksi', '>=', $startDate)
            ->where('k.status', 'aktif')
            ->groupBy('k.id_kaos', 'k.merek_kaos', 'k.type_kaos', 'k.warna_kaos', 'k.size')
            ->orderBy('total_terjual', 'desc')
            ->limit($limit)
            ->get();
        
        // Top produk dari penjualan online
        $topOnline = DB::table('detail_pesanan_online as dpon')
            ->join('pesanan_online as pon', 'dpon.id_pesanan', '=', 'pon.id_pesanan')
            ->join('kaos as k', 'dpon.id_kaos', '=', 'k.id_kaos')
            ->select(
                'k.id_kaos',
                'k.merek_kaos',
                'k.type_kaos',
                'k.warna_kaos',
                'k.size',
                DB::raw('SUM(dpon.qty) as total_terjual'),
                DB::raw('SUM(dpon.subtotal) as total_penjualan')
            )
            ->where('pon.tgl_pesanan', '>=', $startDate)
            ->where('pon.status', 'completed')
            ->where('k.status', 'aktif')
            ->groupBy('k.id_kaos', 'k.merek_kaos', 'k.type_kaos', 'k.warna_kaos', 'k.size')
            ->orderBy('total_terjual', 'desc')
            ->limit($limit)
            ->get();
        
        // Gabungkan dan hitung total
        $allProducts = collect([]);
        
        foreach ($topOffline as $product) {
            $allProducts->put($product->id_kaos, [
                'id_kaos' => $product->id_kaos,
                'merek_kaos' => $product->merek_kaos,
                'type_kaos' => $product->type_kaos,
                'warna_kaos' => $product->warna_kaos,
                'size' => $product->size,
                'total_terjual_offline' => $product->total_terjual,
                'total_terjual_online' => 0,
                'total_penjualan_offline' => $product->total_penjualan,
                'total_penjualan_online' => 0
            ]);
        }
        
        foreach ($topOnline as $product) {
            if ($allProducts->has($product->id_kaos)) {
                $existing = $allProducts->get($product->id_kaos);
                $existing['total_terjual_online'] = $product->total_terjual;
                $existing['total_penjualan_online'] = $product->total_penjualan;
                $allProducts->put($product->id_kaos, $existing);
            } else {
                $allProducts->put($product->id_kaos, [
                    'id_kaos' => $product->id_kaos,
                    'merek_kaos' => $product->merek_kaos,
                    'type_kaos' => $product->type_kaos,
                    'warna_kaos' => $product->warna_kaos,
                    'size' => $product->size,
                    'total_terjual_offline' => 0,
                    'total_terjual_online' => $product->total_terjual,
                    'total_penjualan_offline' => 0,
                    'total_penjualan_online' => $product->total_penjualan
                ]);
            }
        }
        
        // Hitung total dan urutkan
        $topProducts = $allProducts->map(function($item) {
            $item['total_terjual'] = $item['total_terjual_offline'] + $item['total_terjual_online'];
            $item['total_penjualan'] = $item['total_penjualan_offline'] + $item['total_penjualan_online'];
            return $item;
        })->sortByDesc('total_terjual')->values()->take($limit);
        
        return response()->json([
            'success' => true,
            'periode' => $period,
            'mulai_tanggal' => $startDate->format('d/m/Y'),
            'data' => $topProducts
        ]);
    }
    
    // Recent transactions
    public function recentTransactions(Request $request)
    {
        $limit = $request->get('limit', 10);
        
        // Recent offline transactions
        $recentOffline = PenjualanOffline::with(['karyawan'])
            ->orderBy('tgl_transaksi', 'desc')
            ->limit($limit)
            ->get()
            ->map(function($transaction) {
                return [
                    'id' => $transaction->id_transaksi,
                    'tipe' => 'offline',
                    'tanggal' => $transaction->tgl_transaksi,
                    'total' => $transaction->total_harga,
                    'metode_bayar' => $transaction->metode_bayar,
                    'kasir' => $transaction->karyawan->nama,
                    'status' => 'completed'
                ];
            });
        
        // Recent online transactions
        $recentOnline = PesananOnline::with(['customer'])
            ->whereIn('status', ['completed', 'shipped', 'verified'])
            ->orderBy('tgl_pesanan', 'desc')
            ->limit($limit)
            ->get()
            ->map(function($transaction) {
                return [
                    'id' => $transaction->id_pesanan,
                    'tipe' => 'online',
                    'tanggal' => $transaction->tgl_pesanan,
                    'total' => $transaction->total_bayar,
                    'customer' => $transaction->customer->nama,
                    'status' => $transaction->status
                ];
            });
        
        // Gabungkan dan urutkan
        $allTransactions = $recentOffline->merge($recentOnline)
            ->sortByDesc('tanggal')
            ->values()
            ->take($limit);
        
        return response()->json([
            'success' => true,
            'data' => $allTransactions
        ]);
    }
    public function monthlySales(Request $request)
{
    $year = $request->get('year', date('Y'));
    
    $monthlyData = [];
    
    for ($month = 1; $month <= 12; $month++) {
        // Offline
        $offline = PenjualanOffline::whereYear('tgl_transaksi', $year)
            ->whereMonth('tgl_transaksi', $month)
            ->sum('total_harga');
            
        // Online
        $online = PesananOnline::where('status', 'completed')
            ->whereYear('tgl_pesanan', $year)
            ->whereMonth('tgl_pesanan', $month)
            ->sum('total_bayar');
            
        $monthlyData[] = [
            'bulan' => Carbon::create($year, $month, 1)->format('F'),
            'offline' => (float) $offline,
            'online' => (float) $online,
            'total' => (float) ($offline + $online)
        ];
    }
    
    return response()->json([
        'success' => true,
        'tahun' => $year,
        'data' => $monthlyData
    ]);
}

public function customerGrowth(Request $request)
{
    $months = $request->get('months', 6);
    
    $growthData = [];
    $startDate = Carbon::now()->subMonths($months - 1)->startOfMonth();
    
    for ($i = 0; $i < $months; $i++) {
        $date = $startDate->copy()->addMonths($i);
        $monthStart = $date->startOfMonth();
        $monthEnd = $date->endOfMonth();
        
        $newCustomers = UserCustomer::whereBetween('registered_at', [$monthStart, $monthEnd])
            ->count();
            
        $totalCustomers = UserCustomer::where('registered_at', '<=', $monthEnd)
            ->count();
            
        $growthData[] = [
            'bulan' => $monthStart->format('M Y'),
            'customer_baru' => $newCustomers,
            'total_customer' => $totalCustomers,
            'pertumbuhan' => $newCustomers
        ];
    }
    
    return response()->json([
        'success' => true,
        'periode' => $months . ' bulan terakhir',
        'data' => $growthData
    ]);
}

public function kasirPerformance(Request $request)
{
    $period = $request->get('period', 'month'); // week, month, year
    
    $startDate = match($period) {
        'week' => Carbon::now()->startOfWeek(),
        'month' => Carbon::now()->startOfMonth(),
        'year' => Carbon::now()->startOfYear(),
        default => Carbon::now()->startOfMonth()
    };
    
    $performance = Karyawan::where('role', 'kasir')
        ->where('status', 'aktif')
        ->withCount(['penjualanOffline' => function($query) use ($startDate) {
            $query->where('tgl_transaksi', '>=', $startDate);
        }])
        ->withSum(['penjualanOffline' => function($query) use ($startDate) {
            $query->where('tgl_transaksi', '>=', $startDate);
        }], 'total_harga')
        ->orderBy('penjualan_offline_sum_total_harga', 'desc')
        ->get()
        ->map(function($kasir) {
            return [
                'id_karyawan' => $kasir->id_karyawan,
                'nama' => $kasir->nama,
                'jumlah_transaksi' => $kasir->penjualan_offline_count,
                'total_penjualan' => (float) ($kasir->penjualan_offline_sum_total_harga ?? 0),
                'rata_per_transaksi' => $kasir->penjualan_offline_count > 0 ? 
                    ($kasir->penjualan_offline_sum_total_harga ?? 0) / $kasir->penjualan_offline_count : 0
            ];
        });
    
    return response()->json([
        'success' => true,
        'periode' => $period,
        'data' => $performance
    ]);
}
}