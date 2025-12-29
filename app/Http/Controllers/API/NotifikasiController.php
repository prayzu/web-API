<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Notifikasi;
use App\Models\UserCustomer;
use App\Models\Karyawan;
use Illuminate\Support\Facades\DB;

class NotifikasiController extends Controller
{
    // Customer: List notifikasi
    public function customerIndex(Request $request)
    {
        $customer = $request->user();
        
        $query = Notifikasi::with(['pesanan'])
            ->where('id_customer', $customer->id_customer);
        
        // Filter by tipe
        if ($request->has('tipe')) {
            $query->where('tipe', $request->tipe);
        }
        
        // Filter by status baca
        if ($request->has('status_baca')) {
            $query->where('status_baca', $request->status_baca);
        }
        
        $notifikasi = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));
        
        return response()->json([
            'success' => true,
            'data' => $notifikasi
        ]);
    }
    
    // Admin/Kasir: List notifikasi (untuk broadcast)
    public function index(Request $request)
    {
        $query = Notifikasi::with(['customer', 'pesanan']);
        
        // Filter by tipe
        if ($request->has('tipe')) {
            $query->where('tipe', $request->tipe);
        }
        
        // Filter by customer
        if ($request->has('id_customer')) {
            $query->where('id_customer', $request->id_customer);
        }
        
        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('judul', 'like', "%$search%")
                  ->orWhere('pesan', 'like', "%$search%");
            });
        }
        
        $notifikasi = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));
        
        return response()->json([
            'success' => true,
            'data' => $notifikasi
        ]);
    }
    
    // Mark as read
    public function markAsRead(Request $request, $id)
    {
        $notifikasi = Notifikasi::find($id);
        
        if (!$notifikasi) {
            return response()->json([
                'success' => false,
                'message' => 'Notifikasi tidak ditemukan'
            ], 404);
        }
        
        // Cek apakah notifikasi milik user yang login
        $user = $request->user();
        
        if (get_class($user) === 'App\Models\UserCustomer') {
            // Customer hanya bisa membaca notifikasi sendiri
            if ($notifikasi->id_customer !== $user->id_customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak'
                ], 403);
            }
        }
        
        if (!$notifikasi->isRead()) {
            $notifikasi->markAsRead();
        }
        
        return response()->json([
            'success' => true,
            'message' => 'Notifikasi ditandai sebagai dibaca',
            'data' => $notifikasi->fresh()
        ]);
    }
    
    // Count unread notifications
    public function unreadCount(Request $request)
    {
        $user = $request->user();
        
        if (get_class($user) === 'App\Models\UserCustomer') {
            $count = Notifikasi::where('id_customer', $user->id_customer)
                ->where('status_baca', 'unread')
                ->count();
        } else {
            // Untuk admin/kasir, bisa hitung notifikasi broadcast atau lainnya
            $count = Notifikasi::where('tipe', 'info')
                ->where('status_baca', 'unread')
                ->count();
        }
        
        return response()->json([
            'success' => true,
            'count' => $count
        ]);
    }
    
    // Broadcast notification (admin only)
    public function broadcast(Request $request)
    {
        $request->validate([
            'judul' => 'required|string|max:100',
            'pesan' => 'required|string',
            'tipe' => 'required|in:promo,info',
            'target' => 'required|in:all,active_customers,specific'
        ]);
        
        DB::beginTransaction();
        try {
            if ($request->target === 'all') {
                // Kirim ke semua customer aktif
                $customers = UserCustomer::where('status', 'aktif')->get();
                
                foreach ($customers as $customer) {
                    Notifikasi::create([
                        'id_customer' => $customer->id_customer,
                        'tipe' => $request->tipe,
                        'judul' => $request->judul,
                        'pesan' => $request->pesan,
                        'status_baca' => 'unread'
                    ]);
                }
                
                $count = $customers->count();
                
            } elseif ($request->target === 'active_customers') {
                // Kirim ke customer yang aktif dalam 30 hari terakhir
                $thirtyDaysAgo = now()->subDays(30);
                
                $customers = UserCustomer::where('status', 'aktif')
                    ->where(function($query) use ($thirtyDaysAgo) {
                        $query->where('last_login', '>=', $thirtyDaysAgo)
                              ->orWhereHas('pesananOnline', function($q) use ($thirtyDaysAgo) {
                                  $q->where('tgl_pesanan', '>=', $thirtyDaysAgo);
                              });
                    })
                    ->get();
                
                foreach ($customers as $customer) {
                    Notifikasi::create([
                        'id_customer' => $customer->id_customer,
                        'tipe' => $request->tipe,
                        'judul' => $request->judul,
                        'pesan' => $request->pesan,
                        'status_baca' => 'unread'
                    ]);
                }
                
                $count = $customers->count();
                
            } else {
                // Specific customers
                $request->validate([
                    'customer_ids' => 'required|array',
                    'customer_ids.*' => 'exists:user_customer,id_customer'
                ]);
                
                foreach ($request->customer_ids as $customerId) {
                    Notifikasi::create([
                        'id_customer' => $customerId,
                        'tipe' => $request->tipe,
                        'judul' => $request->judul,
                        'pesan' => $request->pesan,
                        'status_baca' => 'unread'
                    ]);
                }
                
                $count = count($request->customer_ids);
            }
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => "Notifikasi berhasil dikirim ke {$count} customer",
                'data' => [
                    'judul' => $request->judul,
                    'tipe' => $request->tipe,
                    'target' => $request->target,
                    'jumlah_penerima' => $count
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
}