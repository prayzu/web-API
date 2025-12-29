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
            'timestamp' => now()->toDateTimeString()
        ]
    ]);
});

// ==================== PUBLIC ROUTES ====================
// Produk untuk customer (tanpa auth)
Route::get('/produk/public', [ProdukController::class, 'publicIndex']);
Route::get('/produk/public/{id}', [ProdukController::class, 'publicShow']);

// Ongkir public
Route::get('/ongkir/public', [OngkirController::class, 'publicIndex']);
Route::get('/ongkir/calculate', [OngkirController::class, 'calculate']);

// Tracking resi (public)
Route::get('/tracking/{no_resi}', [PengirimanController::class, 'trackingPublic']);

// ==================== AUTH ROUTES ====================
// Auth untuk karyawan & admin (Java Desktop)
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('auth:sanctum');
    Route::get('/user', [AuthController::class, 'user'])->middleware('auth:sanctum');
});

// Customer auth (Web/Mobile)
Route::post('/auth/customer/register', [CustomerAuthController::class, 'register']);
Route::post('/auth/customer/login', [CustomerAuthController::class, 'login']);
Route::post('/auth/customer/logout', [CustomerAuthController::class, 'logout'])
    ->middleware('auth:customer');
Route::get('/auth/customer/user', [CustomerAuthController::class, 'user'])
    ->middleware('auth:customer');

// ==================== CUSTOMER ROUTES (Web/Mobile) ====================
Route::middleware(['auth:sanctum', 'customer.check'])->group(function () {
    
    // Produk untuk customer (dengan filter)
    Route::get('/customer/produk', [ProdukController::class, 'customerIndex']);
    Route::get('/customer/produk/{id}', [ProdukController::class, 'customerShow']);
    
    // Pesanan online
    Route::post('/customer/pesanan', [PesananOnlineController::class, 'store']);
    Route::get('/customer/pesanan', [PesananOnlineController::class, 'customerIndex']);
    Route::get('/customer/pesanan/{id}', [PesananOnlineController::class, 'customerShow']);
    Route::post('/customer/pesanan/{id}/cancel', [PesananOnlineController::class, 'cancelByCustomer']);
    
    // Upload bukti transfer
    Route::post('/customer/pesanan/{id}/upload-bukti', [VerifikasiPembayaranController::class, 'uploadBukti']);
    
    // Profile
    Route::get('/customer/profile', [CustomerAuthController::class, 'profile']);
    Route::put('/customer/profile', [CustomerAuthController::class, 'updateProfile']);
    
    // Notifikasi
    Route::get('/customer/notifikasi', [NotifikasiController::class, 'customerIndex']);
    Route::put('/customer/notifikasi/{id}/read', [NotifikasiController::class, 'markAsRead']);
    Route::get('/customer/notifikasi/unread-count', [NotifikasiController::class, 'unreadCount']);
});

// ==================== KARYAWAN ROUTES (Java Desktop) ====================
Route::middleware(['auth:sanctum', 'karyawan.check'])->group(function () {
    
    // ===== KAOS (PRODUK) =====
    Route::prefix('kaos')->group(function () {
        Route::get('/', [ProdukController::class, 'index']);              // GET /kaos
        Route::get('/active', [ProdukController::class, 'active']);       // GET /kaos/active
        Route::get('/{id}', [ProdukController::class, 'show']);           // GET /kaos/{id}
        Route::post('/', [ProdukController::class, 'store']);             // POST /kaos
        Route::put('/{id}', [ProdukController::class, 'update']);         // PUT /kaos/{id}
        Route::delete('/{id}', [ProdukController::class, 'destroy']);     // DELETE /kaos/{id}
        Route::get('/search', [ProdukController::class, 'search']);       // GET /kaos/search?keyword=xxx
        Route::get('/filter', [ProdukController::class, 'filter']);       // GET /kaos/filter?merek=xx&size=xx
        Route::get('/merek/{merek}', [ProdukController::class, 'byMerek']); // GET /kaos/merek/xxx
        Route::get('/count', [ProdukController::class, 'count']);         // GET /kaos/count
        Route::get('/count/active', [ProdukController::class, 'countActive']); // GET /kaos/count/active
        Route::post('/{id}/upload-foto', [ProdukController::class, 'uploadFoto']); // POST /kaos/{id}/upload-foto
        Route::patch('/{id}/harga', [ProdukController::class, 'updateHarga']);    // PATCH /kaos/{id}/harga
        Route::patch('/{id}/status', [ProdukController::class, 'updateStatus']);  // PATCH /kaos/{id}/status
    });
    
    // Kompatibilitas dengan route lama
    Route::prefix('produk')->group(function () {
        Route::get('/', [ProdukController::class, 'index']);
        Route::get('/{id}', [ProdukController::class, 'show']);
        Route::post('/', [ProdukController::class, 'store']);
        Route::put('/{id}', [ProdukController::class, 'update']);
        Route::delete('/{id}', [ProdukController::class, 'destroy']);
        Route::get('/search/{keyword}', [ProdukController::class, 'search']);
    });
    
    // ===== STOK MANAGEMENT =====
    Route::prefix('stok')->group(function () {
        Route::get('/', [StokController::class, 'index']);               // GET /stok
        Route::get('/alert', [StokController::class, 'alert']);          // GET /stok/alert
        Route::get('/{id_kaos}', [StokController::class, 'show']);       // GET /stok/{id}
        Route::get('/{id_kaos}/check', [StokController::class, 'check']); // GET /stok/{id}/check?qty=10
        Route::post('/', [StokController::class, 'update']);             // POST /stok
        Route::patch('/{id_kaos}', [StokController::class, 'adjust']);   // PATCH /stok/{id}
    });
    
    // ===== TRANSAKSI OFFLINE =====
    Route::prefix('transaksi-offline')->group(function () {
        Route::post('/', [TransaksiOfflineController::class, 'store']);            // POST /transaksi-offline
        Route::get('/', [TransaksiOfflineController::class, 'index']);             // GET /transaksi-offline
        Route::get('/{id}', [TransaksiOfflineController::class, 'show']);          // GET /transaksi-offline/{id}
        Route::get('/{id}/details', [TransaksiOfflineController::class, 'details']); // GET /transaksi-offline/{id}/details
        Route::get('/{id}/struk', [TransaksiOfflineController::class, 'generateStruk']); // GET /transaksi-offline/{id}/struk
        Route::get('/by-date', [TransaksiOfflineController::class, 'byDate']);     // GET /transaksi-offline/by-date?start=xxx&end=xxx
        Route::get('/kasir/{id_karyawan}', [TransaksiOfflineController::class, 'byKasir']); // GET /transaksi-offline/kasir/{id}
        Route::get('/harian/{tanggal}', [TransaksiOfflineController::class, 'harian']); // GET /transaksi-offline/harian/2024-01-01
    });
    
    // ===== PESANAN ONLINE =====
    Route::prefix('pesanan-online')->group(function () {
        Route::get('/', [PesananOnlineController::class, 'index']);
        Route::get('/{id}', [PesananOnlineController::class, 'show']);
        Route::get('/status/{status}', [PesananOnlineController::class, 'byStatus']);
        Route::put('/{id}/update-status', [PesananOnlineController::class, 'updateStatus']);
    });
    
    // ===== VERIFIKASI PEMBAYARAN =====
    Route::prefix('verifikasi')->group(function () {
        Route::get('/pending', [VerifikasiPembayaranController::class, 'pendingList']);
        Route::post('/{id}/verify', [VerifikasiPembayaranController::class, 'verify'])->middleware('jam.operasional:online');
        Route::post('/{id}/reject', [VerifikasiPembayaranController::class, 'reject'])->middleware('jam.operasional:online');
        Route::get('/history', [VerifikasiPembayaranController::class, 'history']);
    });
    
    // ===== PENGIRIMAN & RESI =====
    Route::prefix('pengiriman')->group(function () {
        Route::post('/{id_pesanan}/resi', [PengirimanController::class, 'storeResi']);
        Route::put('/resi/{id_resi}/update', [PengirimanController::class, 'updateStatus']);
        Route::get('/pending', [PengirimanController::class, 'pendingShipment']);
        Route::get('/shipped', [PengirimanController::class, 'shippedList']);
        Route::get('/detail/{id_pesanan}', [PengirimanController::class, 'detail']);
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
    });
    
    // ===== OPERASIONAL TOKO =====
    Route::prefix('operasional')->group(function () {
        Route::get('/', [OperasionalController::class, 'index']);
        Route::put('/{tipe}', [OperasionalController::class, 'update']);
        Route::get('/status/{tipe}', [OperasionalController::class, 'status']);
        Route::post('/{tipe}/toggle', [OperasionalController::class, 'toggleStatus']);
    });
    
    // ===== ONGKIR WILAYAH =====
    Route::prefix('ongkir')->group(function () {
        Route::get('/', [OngkirController::class, 'index']);
        Route::post('/', [OngkirController::class, 'store']);
        Route::put('/{id}', [OngkirController::class, 'update']);
        Route::delete('/{id}', [OngkirController::class, 'destroy']);
        Route::put('/{id}/toggle-status', [OngkirController::class, 'toggleStatus']);
    });
    
    // ===== NOTIFIKASI =====
    Route::prefix('notifikasi')->group(function () {
        Route::get('/', [NotifikasiController::class, 'index']);
        Route::put('/{id}/read', [NotifikasiController::class, 'markAsRead']);
        Route::get('/unread-count', [NotifikasiController::class, 'unreadCount']);
        Route::post('/broadcast', [NotifikasiController::class, 'broadcast']);
    });
});

// ==================== ADMIN ONLY ROUTES ====================
Route::middleware(['auth:sanctum', 'admin.check'])->group(function () {
    
    // ===== KARYAWAN MANAGEMENT =====
    Route::prefix('karyawan')->group(function () {
        Route::get('/', [KaryawanController::class, 'index']);
        Route::get('/{id}', [KaryawanController::class, 'show']);
        Route::post('/', [KaryawanController::class, 'store']);
        Route::put('/{id}', [KaryawanController::class, 'update']);
        Route::delete('/{id}', [KaryawanController::class, 'destroy']);
        Route::post('/{id}/reset-password', [KaryawanController::class, 'resetPassword']);
        Route::put('/{id}/toggle-status', [KaryawanController::class, 'toggleStatus']);
        Route::get('/role/{role}', [KaryawanController::class, 'byRole']);
    });
    
    // ===== LOG AKTIVITAS =====
    Route::prefix('logs')->group(function () {
        Route::get('/', [LogAktivitasController::class, 'index']);
        Route::get('/user/{user_id}', [LogAktivitasController::class, 'byUser']);
        Route::get('/modul/{modul}', [LogAktivitasController::class, 'byModul']);
    });
    
    // ===== BACKUP DATABASE =====
    Route::prefix('backup')->group(function () {
        Route::post('/create', [BackupController::class, 'create']);
        Route::get('/list', [BackupController::class, 'list']);
        Route::post('/restore/{filename}', [BackupController::class, 'restore']);
        Route::delete('/delete/{filename}', [BackupController::class, 'delete']);
    });
});

// ==================== DASHBOARD STATS ====================
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);
    Route::get('/dashboard/today-stats', [DashboardController::class, 'todayStats']);
    Route::get('/dashboard/top-products', [DashboardController::class, 'topProducts']);
    Route::get('/dashboard/recent-transactions', [DashboardController::class, 'recentTransactions']);
});

// ==================== FALLBACK ====================
Route::fallback(function () {
    return response()->json([
        'success' => false,
        'message' => 'API endpoint not found',
        'errors' => ['Endpoint tidak ditemukan']
    ], 404);
});