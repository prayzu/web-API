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
use App\Http\Controllers\API\LogAktivitasController; // TAMBAHKAN INI
use App\Http\Controllers\API\BackupController;       // TAMBAHKAN INI
use App\Http\Controllers\API\DashboardController;

// ==================== TEST API ====================
Route::get('/test', function () {
    return response()->json([
        'status' => 'API DistroZone OK',
        'version' => '1.0.0',
        'project' => 'DistroZone - Sistem Penjualan Kaos Distro'
    ]);
});

// ==================== PUBLIC ROUTES ====================
// Produk untuk customer
Route::get('/produk/public', [ProdukController::class, 'publicIndex']);
Route::get('/produk/public/{id}', [ProdukController::class, 'publicShow']);

// Ongkir public
Route::get('/ongkir/public', [OngkirController::class, 'publicIndex']);
Route::get('/ongkir/calculate', [OngkirController::class, 'calculate']);

// Tracking resi (public)
Route::get('/tracking/{no_resi}', [PengirimanController::class, 'trackingPublic']);

// ==================== AUTH ====================
Route::post('/login', [AuthController::class, 'login']); // akan handle karyawan & admin
Route::post('/logout', [AuthController::class, 'logout']);

// Customer auth (GUARD TERTENTU)
Route::post('/customer/register', [CustomerAuthController::class, 'register']);
Route::post('/customer/login', [CustomerAuthController::class, 'login']);
Route::post('/customer/logout', [CustomerAuthController::class, 'logout'])
    ->middleware('auth:customer');

// ==================== CUSTOMER ROUTES (Protected) ====================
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

// ==================== KASIR/ADMIN ROUTES (Protected) ====================
Route::middleware(['auth:sanctum', 'karyawan.check'])->group(function () {
    
    // ===== PRODUK MANAGEMENT =====
    Route::get('/produk', [ProdukController::class, 'index']);
    Route::get('/produk/{id}', [ProdukController::class, 'show']);
    Route::post('/produk', [ProdukController::class, 'store']);
    Route::put('/produk/{id}', [ProdukController::class, 'update']);
    Route::delete('/produk/{id}', [ProdukController::class, 'destroy']);
    Route::get('/produk/search/{keyword}', [ProdukController::class, 'search']);
    
    // ===== STOK MANAGEMENT =====
    Route::get('/stok', [StokController::class, 'index']);
    Route::get('/stok/{id_kaos}', [StokController::class, 'show']);
    Route::post('/stok/update', [StokController::class, 'update']);
    Route::post('/stok/adjust', [StokController::class, 'adjust']);
    Route::get('/stok/alert', [StokController::class, 'alert']);
    
    // ===== TRANSAKSI OFFLINE (Java Desktop) =====
    Route::post('/transaksi/offline', [TransaksiOfflineController::class, 'store']);
    Route::get('/transaksi/offline', [TransaksiOfflineController::class, 'index']);
    Route::get('/transaksi/offline/{id}', [TransaksiOfflineController::class, 'show']);
    Route::get('/transaksi/offline/harian/{tanggal}', [TransaksiOfflineController::class, 'harian']);
    Route::get('/transaksi/offline/kasir/{id_karyawan}', [TransaksiOfflineController::class, 'byKasir']);
    Route::get('/transaksi/offline/{id}/struk', [TransaksiOfflineController::class, 'generateStruk']);
    
    // ===== PESANAN ONLINE (Web Admin/Kasir) =====
    Route::get('/pesanan-online', [PesananOnlineController::class, 'index']);
    Route::get('/pesanan-online/{id}', [PesananOnlineController::class, 'show']);
    Route::get('/pesanan-online/status/{status}', [PesananOnlineController::class, 'byStatus']);
    Route::put('/pesanan-online/{id}/update-status', [PesananOnlineController::class, 'updateStatus']);
    
    // ===== VERIFIKASI PEMBAYARAN =====
    Route::get('/verifikasi/pending', [VerifikasiPembayaranController::class, 'pendingList']);
    Route::post('/verifikasi/{id}/verify', [VerifikasiPembayaranController::class, 'verify'])->middleware('jam.operasional:online');
    Route::post('/verifikasi/{id}/reject', [VerifikasiPembayaranController::class, 'reject'])->middleware('jam.operasional:online');
    Route::get('/verifikasi/history', [VerifikasiPembayaranController::class, 'history']);
    
    // ===== PENGIRIMAN & RESI =====
    Route::post('/pengiriman/{id_pesanan}/resi', [PengirimanController::class, 'storeResi']);
    Route::put('/pengiriman/resi/{id_resi}/update', [PengirimanController::class, 'updateStatus']);
    Route::get('/pengiriman/pending', [PengirimanController::class, 'pendingShipment']);
    Route::get('/pengiriman/shipped', [PengirimanController::class, 'shippedList']);
    Route::get('/pengiriman/detail/{id_pesanan}', [PengirimanController::class, 'detail']);
    
    // ===== LAPORAN =====
    Route::get('/laporan/penjualan', [LaporanController::class, 'penjualan']);
    Route::get('/laporan/laba-rugi', [LaporanController::class, 'labaRugi']);
    Route::get('/laporan/harian/{tanggal}', [LaporanController::class, 'harian']);
    Route::get('/laporan/bulanan/{bulan}/{tahun}', [LaporanController::class, 'bulanan']);
    Route::get('/laporan/tahunan/{tahun}', [LaporanController::class, 'tahunan']);
    Route::get('/laporan/kasir/{id_karyawan}', [LaporanController::class, 'byKasir']);
    Route::get('/laporan/export/pdf', [LaporanController::class, 'exportPdf']);
    Route::get('/laporan/export/excel', [LaporanController::class, 'exportExcel']);
    
    // ===== OPERASIONAL TOKO =====
    Route::get('/operasional', [OperasionalController::class, 'index']);
    Route::put('/operasional/{tipe}', [OperasionalController::class, 'update']);
    Route::get('/operasional/status/{tipe}', [OperasionalController::class, 'status']);
    Route::post('/operasional/{tipe}/toggle', [OperasionalController::class, 'toggleStatus']);
    
    // ===== ONGKIR WILAYAH (Admin) =====
    Route::get('/ongkir', [OngkirController::class, 'index']);
    Route::post('/ongkir', [OngkirController::class, 'store']);
    Route::put('/ongkir/{id}', [OngkirController::class, 'update']);
    Route::delete('/ongkir/{id}', [OngkirController::class, 'destroy']);
    Route::put('/ongkir/{id}/toggle-status', [OngkirController::class, 'toggleStatus']);
    
    // ===== NOTIFIKASI ADMIN/KASIR =====
    Route::get('/notifikasi', [NotifikasiController::class, 'index']);
    Route::put('/notifikasi/{id}/read', [NotifikasiController::class, 'markAsRead']);
    Route::get('/notifikasi/unread-count', [NotifikasiController::class, 'unreadCount']);
    Route::post('/notifikasi/broadcast', [NotifikasiController::class, 'broadcast']);
});

// ==================== ADMIN ONLY ROUTES ====================
Route::middleware(['auth:sanctum', 'admin.check'])->group(function () {
    
    // ===== KARYAWAN MANAGEMENT =====
    Route::get('/karyawan', [KaryawanController::class, 'index']);
    Route::get('/karyawan/{id}', [KaryawanController::class, 'show']);
    Route::post('/karyawan', [KaryawanController::class, 'store']);
    Route::put('/karyawan/{id}', [KaryawanController::class, 'update']);
    Route::delete('/karyawan/{id}', [KaryawanController::class, 'destroy']);
    Route::post('/karyawan/{id}/reset-password', [KaryawanController::class, 'resetPassword']);
    Route::put('/karyawan/{id}/toggle-status', [KaryawanController::class, 'toggleStatus']);
    Route::get('/karyawan/role/{role}', [KaryawanController::class, 'byRole']);
    
    // ===== LOG AKTIVITAS =====
    Route::get('/logs', [LogAktivitasController::class, 'index']);
    Route::get('/logs/user/{user_id}', [LogAktivitasController::class, 'byUser']);
    Route::get('/logs/modul/{modul}', [LogAktivitasController::class, 'byModul']);
    
    // ===== BACKUP DATABASE =====
    Route::post('/backup/create', [BackupController::class, 'create']);
    Route::get('/backup/list', [BackupController::class, 'list']);
    Route::post('/backup/restore/{filename}', [BackupController::class, 'restore']);
    Route::delete('/backup/delete/{filename}', [BackupController::class, 'delete']);
});

// ==================== DASHBOARD STATS ====================
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);
    Route::get('/dashboard/today-stats', [DashboardController::class, 'todayStats']);
    Route::get('/dashboard/top-products', [DashboardController::class, 'topProducts']);
    Route::get('/dashboard/recent-transactions', [DashboardController::class, 'recentTransactions']);
});