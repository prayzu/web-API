<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\CustomerAuthController;
use App\Http\Controllers\API\ProdukController;
use App\Http\Controllers\API\StokController;
use App\Http\Controllers\API\TransaksiOfflineController;
use App\Http\Controllers\API\PesananOnlineController;
use App\Http\Controllers\API\VerifikasiPembayaranController;
use App\Http\Controllers\API\PengirimanController;
use App\Http\Controllers\API\LaporanController;
use App\Http\Controllers\API\KaryawanController;
use App\Http\Controllers\API\OperasionalController;
use App\Http\Controllers\API\OngkirController;
use App\Http\Controllers\API\NotifikasiController;
use App\Http\Controllers\API\LogAktivitasController;
use App\Http\Controllers\API\BackupController;
use App\Http\Controllers\API\DashboardController;
use App\Http\Controllers\API\CustomerServiceController;
use Illuminate\Http\Request;
use App\Models\OngkirWilayah;
use App\Models\Stok;
use App\Models\OperasionalToko;
use Illuminate\Support\Facades\DB;

// ==================== CORS HEADERS ====================
Route::options('/{any}', function () {
    return response()->json([], 200)
        ->header('Access-Control-Allow-Origin', '*')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
        ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With');
})->where('any', '.*');

// ==================== TEST API ====================
Route::get('/test', function () {
    return response()->json([
        'success' => true,
        'message' => 'API DistroZone OK',
        'data' => [
            'version' => '1.0.0',
            'project' => 'DistroZone - Sistem Penjualan Kaos Distro',
            'timestamp' => now()->toDateTimeString(),
            'jam_operasional_offline' => '10:00 - 20:00 (Selasa-Minggu)',
            'jam_operasional_online' => '10:00 - 17:00 (Setiap hari)'
        ]
    ]);
});

// ==================== PUBLIC ROUTES ====================
// Produk untuk customer (tanpa auth)
Route::get('/produk/public', [ProdukController::class, 'publicIndex']);
Route::get('/produk/public/{id}', [ProdukController::class, 'publicShow']);

// Ongkir public
Route::get('/ongkir/public', [OngkirController::class, 'publicIndex']);

// Kalkulasi ongkir public
Route::post('/public/calculate-shipping', function (Request $request) {
    $request->validate([
        'items' => 'required|array',
        'items.*.qty' => 'required|integer|min:1',
        'wilayah' => 'required|string|in:Jakarta,Depok,Bekasi,Tangerang,Bogor,Jawa Barat,Jawa Tengah,Jawa Timur'
    ]);
    
    $totalQty = array_sum(array_column($request->items, 'qty'));
    $beratKg = ceil($totalQty / 3);
    
    $ongkir = OngkirWilayah::where('nama_wilayah', $request->wilayah)
        ->where('status', 'aktif')
        ->first();
    
    if (!$ongkir) {
        return response()->json([
            'success' => false,
            'message' => 'Wilayah tidak tersedia'
        ], 400);
    }
    
    return response()->json([
        'success' => true,
        'data' => [
            'berat_kg' => $beratKg,
            'tarif_per_kg' => $ongkir->tarif_per_kg,
            'total_ongkir' => $beratKg * $ongkir->tarif_per_kg
        ]
    ]);
});

// Customer service status
Route::get('/customer-service/status', [CustomerServiceController::class, 'status']);

// Tracking resi (public)
Route::get('/tracking/{no_resi}', [PengirimanController::class, 'trackingPublic']);

// ==================== AUTH ROUTES ====================
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('auth:sanctum');
    Route::get('/user', [AuthController::class, 'user'])->middleware('auth:sanctum');
});

// Customer auth
Route::post('/auth/customer/register', [CustomerAuthController::class, 'register']);
Route::post('/auth/customer/login', [CustomerAuthController::class, 'login']);
Route::post('/auth/customer/logout', [CustomerAuthController::class, 'logout'])
    ->middleware('auth:customer');
Route::get('/auth/customer/user', [CustomerAuthController::class, 'user'])
    ->middleware('auth:customer');

// ==================== CUSTOMER ROUTES ====================
Route::middleware(['auth:customer', 'customer.check'])->group(function () {
    
    Route::get('/customer/produk', [ProdukController::class, 'customerIndex']);
    Route::get('/customer/produk/{id}', [ProdukController::class, 'customerShow']);
    
    Route::post('/customer/pesanan', [PesananOnlineController::class, 'store'])
        ->middleware('jam.operasional:online');
    
    Route::get('/customer/pesanan', [PesananOnlineController::class, 'customerIndex']);
    Route::get('/customer/pesanan/{id}', [PesananOnlineController::class, 'customerShow']);
    Route::post('/customer/pesanan/{id}/cancel', [PesananOnlineController::class, 'cancelByCustomer'])
        ->middleware('jam.operasional:online');
    
    Route::post('/customer/pesanan/{id}/upload-bukti', [VerifikasiPembayaranController::class, 'uploadBukti']);
    
    Route::get('/customer/profile', [CustomerAuthController::class, 'profile']);
    Route::put('/customer/profile', [CustomerAuthController::class, 'updateProfile']);
    
    Route::get('/customer/notifikasi', [NotifikasiController::class, 'customerIndex']);
    Route::put('/customer/notifikasi/{id}/read', [NotifikasiController::class, 'markAsRead']);
    Route::get('/customer/notifikasi/unread-count', [NotifikasiController::class, 'unreadCount']);
});

// ==================== KARYAWAN ROUTES ====================
Route::middleware(['auth:sanctum'])->group(function () {
    

    // ===== KAOS (PRODUK) =====
Route::prefix('kaos')->group(function () {
    // Route yang bisa diakses semua karyawan (tanpa admin)
    Route::get('/', [ProdukController::class, 'index']);
    Route::get('/active', [ProdukController::class, 'active']);
    Route::get('/{id}', [ProdukController::class, 'show']);
    Route::get('/search', [ProdukController::class, 'search']);
    Route::get('/filter', [ProdukController::class, 'filter']);
    Route::get('/merek/{merek}', [ProdukController::class, 'byMerek']);
    Route::get('/count', [ProdukController::class, 'count']);
    Route::get('/count/active', [ProdukController::class, 'countActive']);
    
    // Route yang hanya bisa diakses admin
    Route::post('/', [ProdukController::class, 'store'])
        ->middleware('admin.check');
    
    Route::put('/{id}', [ProdukController::class, 'update'])
        ->middleware('admin.check');
    
    Route::delete('/{id}', [ProdukController::class, 'destroy'])
        ->middleware('admin.check');
    
    Route::post('/{id}/upload-foto', [ProdukController::class, 'uploadFoto'])
        ->middleware('admin.check');
    
    Route::patch('/{id}/harga', [ProdukController::class, 'updateHarga'])
        ->middleware('admin.check');
    
    Route::patch('/{id}/status', [ProdukController::class, 'updateStatus'])
        ->middleware('admin.check');
    
    // Route untuk laporan produk (hanya admin)
    Route::get('/report/summary', [ProdukController::class, 'reportSummary'])
        ->middleware('admin.check');
    
    Route::get('/report/low-stock', [ProdukController::class, 'reportLowStock'])
        ->middleware('admin.check');
    
    Route::get('/report/out-of-stock', [ProdukController::class, 'reportOutOfStock'])
        ->middleware('admin.check');
    
    Route::get('/export', [ProdukController::class, 'export'])
        ->middleware('admin.check');
    
    Route::get('/stats/daily', [ProdukController::class, 'dailyStats'])
        ->middleware('admin.check');
});
    
    // ===== STOK MANAGEMENT =====
    Route::prefix('stok')->group(function () {
        Route::get('/', [StokController::class, 'index']);
        Route::get('/alert', [StokController::class, 'alert']);
        Route::get('/{id_kaos}', [StokController::class, 'show']);
        Route::get('/{id_kaos}/check', [StokController::class, 'check']);
        Route::post('/', [StokController::class, 'update']);
        Route::patch('/{id_kaos}', [StokController::class, 'adjust']);
        
        // Stok sync utilities
        Route::get('/sync/summary', [StokController::class, 'summary']);
        Route::post('/sync/batch-update', [StokController::class, 'batchUpdate']);
    });
    
    // ===== TRANSAKSI OFFLINE =====
    Route::prefix('transaksi-offline')->group(function () {
        Route::post('/', [TransaksiOfflineController::class, 'store'])
            ->middleware('jam.operasional:offline');
        
        Route::get('/', [TransaksiOfflineController::class, 'index']);
        Route::get('/{id}', [TransaksiOfflineController::class, 'show']);
        Route::get('/{id}/details', [TransaksiOfflineController::class, 'details']);
        Route::get('/{id}/struk', [TransaksiOfflineController::class, 'generateStruk']);
        Route::get('/by-date', [TransaksiOfflineController::class, 'byDate']);
        Route::get('/kasir/{id_karyawan}', [TransaksiOfflineController::class, 'byKasir']);
        Route::get('/harian/{tanggal}', [TransaksiOfflineController::class, 'harian']);
        Route::get('/today-summary', [TransaksiOfflineController::class, 'todaySummary']);
        Route::get('/recent/{limit?}', [TransaksiOfflineController::class, 'recent']);
        
        Route::post('/{id}/cancel', [TransaksiOfflineController::class, 'cancel'])
            ->middleware('jam.operasional:offline');
        Route::post('/{id}/refund', [TransaksiOfflineController::class, 'refund'])
            ->middleware('jam.operasional:offline');
    });
    
    // ===== PESANAN ONLINE =====
    Route::prefix('pesanan-online')->group(function () {
        Route::get('/', [PesananOnlineController::class, 'index']);
        Route::get('/{id}', [PesananOnlineController::class, 'show']);
        Route::get('/status/{status}', [PesananOnlineController::class, 'byStatus']);
        Route::get('/list-verification', [PesananOnlineController::class, 'listVerification']);
        Route::put('/{id}/update-status', [PesananOnlineController::class, 'updateStatus']);
        Route::post('/{id}/resend-notification', [PesananOnlineController::class, 'resendNotification']);
        Route::get('/tracking/{id}', [PesananOnlineController::class, 'tracking']);
    });
    
    // ===== VERIFIKASI PEMBAYARAN =====
    Route::prefix('verifikasi')->group(function () {
        Route::get('/pending', [VerifikasiPembayaranController::class, 'pendingList']);
        Route::post('/{id}/verify', [VerifikasiPembayaranController::class, 'verify'])
            ->middleware('jam.operasional:online');
        Route::post('/{id}/reject', [VerifikasiPembayaranController::class, 'reject'])
            ->middleware('jam.operasional:online');
        Route::get('/history', [VerifikasiPembayaranController::class, 'history']);
        Route::get('/{id}/detail', [VerifikasiPembayaranController::class, 'detail']);
    });
    
    // ===== PENGIRIMAN =====
    Route::prefix('pengiriman')->group(function () {
        Route::post('/{id_pesanan}/resi', [PengirimanController::class, 'storeResi']);
        Route::put('/resi/{id_resi}/update', [PengirimanController::class, 'updateStatus']);
        Route::get('/pending', [PengirimanController::class, 'pendingShipment']);
        Route::get('/shipped', [PengirimanController::class, 'shippedList']);
        Route::get('/detail/{id_pesanan}', [PengirimanController::class, 'detail']);
        Route::get('/admin/tracking/{no_resi}', [PengirimanController::class, 'tracking']);
        Route::get('/couriers', [PengirimanController::class, 'getCouriers']);
    });
    
    // ===== LAPORAN =====
    Route::prefix('laporan')->group(function () {
        Route::get('/penjualan', [LaporanController::class, 'penjualan']);
        Route::get('/laba-rugi', [LaporanController::class, 'labaRugi']);
        Route::get('/harian/{tanggal}', [LaporanController::class, 'harian']);
        Route::get('/bulanan/{bulan}/{tahun}', [LaporanController::class, 'bulanan']);
        Route::get('/tahunan/{tahun}', [LaporanController::class, 'tahunan']);
        Route::get('/kasir/{id_karyawan}', [LaporanController::class, 'byKasir']);
        Route::get('/export/pdf', [LaporanController::class, 'exportPdf']);
        Route::get('/export/excel', [LaporanController::class, 'exportExcel']);
        Route::get('/chart-data', [LaporanController::class, 'chartData']);
        Route::get('/best-selling', [LaporanController::class, 'bestSellingProducts']);
    });
    
    // ===== OPERASIONAL TOKO =====
    Route::prefix('operasional')->group(function () {
        Route::get('/', [OperasionalController::class, 'index']);
        Route::put('/{tipe}', [OperasionalController::class, 'update']);
        Route::get('/status/{tipe}', [OperasionalController::class, 'status']);
        Route::post('/{tipe}/toggle', [OperasionalController::class, 'toggleStatus']);
        Route::get('/jam-operasional', [OperasionalController::class, 'jamOperasional']);
        Route::get('/current-status', [OperasionalController::class, 'currentStatus']);
    });
    
    // ===== ONGKIR =====
    Route::prefix('ongkir')->group(function () {
        Route::get('/', [OngkirController::class, 'index']);
        Route::post('/', [OngkirController::class, 'store']);
        Route::put('/{id}', [OngkirController::class, 'update']);
        Route::delete('/{id}', [OngkirController::class, 'destroy']);
        Route::put('/{id}/toggle-status', [OngkirController::class, 'toggleStatus']);
        Route::post('/calculate-admin', [OngkirController::class, 'calculate']);
    });
    
    // ===== NOTIFIKASI =====
    Route::prefix('notifikasi')->group(function () {
        Route::get('/', [NotifikasiController::class, 'index']);
        Route::put('/{id}/read', [NotifikasiController::class, 'markAsRead']);
        Route::get('/unread-count', [NotifikasiController::class, 'unreadCount']);
        Route::post('/broadcast', [NotifikasiController::class, 'broadcast']);
        Route::delete('/{id}', [NotifikasiController::class, 'delete']);
        Route::delete('/clear-all', [NotifikasiController::class, 'clearAll']);
    });
    
    // ===== DASHBOARD =====
    Route::prefix('dashboard')->group(function () {
        Route::get('/stats', [DashboardController::class, 'stats']);
        Route::get('/today-stats', [DashboardController::class, 'todayStats']);
        Route::get('/top-products', [DashboardController::class, 'topProducts']);
        Route::get('/recent-transactions', [DashboardController::class, 'recentTransactions']);
        Route::get('/monthly-sales', [DashboardController::class, 'monthlySales']);
        Route::get('/customer-growth', [DashboardController::class, 'customerGrowth']);
        Route::get('/kasir-performance', [DashboardController::class, 'kasirPerformance']);
    });
});

// ==================== ADMIN ONLY ROUTES ====================
Route::middleware(['auth:sanctum', 'admin.check'])->group(function () {
    
    Route::prefix('karyawan')->group(function () {
        Route::get('/', [KaryawanController::class, 'index']);
        Route::get('/{id}', [KaryawanController::class, 'show']);
        Route::post('/', [KaryawanController::class, 'store']);
        Route::put('/{id}', [KaryawanController::class, 'update']);
        Route::delete('/{id}', [KaryawanController::class, 'destroy']);
        Route::post('/{id}/reset-password', [KaryawanController::class, 'resetPassword']);
        Route::put('/{id}/toggle-status', [KaryawanController::class, 'toggleStatus']);
        Route::get('/role/{role}', [KaryawanController::class, 'byRole']);
        Route::get('/search', [KaryawanController::class, 'search']);
        Route::get('/export', [KaryawanController::class, 'export']);
    });
    
    Route::prefix('logs')->group(function () {
        Route::get('/', [LogAktivitasController::class, 'index']);
        Route::get('/user/{user_id}', [LogAktivitasController::class, 'byUser']);
        Route::get('/modul/{modul}', [LogAktivitasController::class, 'byModul']);
        Route::get('/export', [LogAktivitasController::class, 'export']);
        Route::get('/search', [LogAktivitasController::class, 'search']);
        Route::delete('/clear-old', [LogAktivitasController::class, 'clearOld']);
    });
    
    Route::prefix('backup')->group(function () {
        Route::post('/create', [BackupController::class, 'create']);
        Route::get('/list', [BackupController::class, 'list']);
        Route::post('/restore/{filename}', [BackupController::class, 'restore']);
        Route::delete('/delete/{filename}', [BackupController::class, 'delete']);
        Route::get('/download/{filename}', [BackupController::class, 'download']);
        Route::get('/status', [BackupController::class, 'status']);
    });
});

// ==================== DEBUG ROUTES ====================
if (app()->environment('local')) {
    Route::prefix('debug')->group(function () {
        Route::get('/test-race-condition/{id_kaos}/{qty}', function ($id_kaos, $qty) {
            DB::beginTransaction();
            try {
                $stok = Stok::where('id_kaos', $id_kaos)
                    ->lockForUpdate()
                    ->first();
                
                if ($stok->qty_tersedia < $qty) {
                    return response()->json(['error' => 'Stok tidak cukup']);
                }
                
                sleep(5); // Simulate delay
                $stok->decrement('qty_tersedia', $qty);
                
                DB::commit();
                return response()->json(['success' => true, 'stok' => $stok->fresh()]);
            } catch (\Exception $e) {
                DB::rollBack();
                return response()->json(['error' => $e->getMessage()]);
            }
        });
        
        Route::get('/test-operasional/{tipe}', function ($tipe) {
            $operasional = OperasionalToko::where('tipe_toko', $tipe)->first();
            return response()->json([
                'isOpen' => $operasional->isOpen(),
                'isOpenNow' => $operasional->isOpenNow(),
                'isHariLibur' => $operasional->isHariLibur(),
                'data' => $operasional
            ]);
        });
    });
}

// ==================== FALLBACK ====================
Route::fallback(function () {
    return response()->json([
        'success' => false,
        'message' => 'API endpoint not found',
        'errors' => ['Endpoint tidak ditemukan']
    ], 404);
});