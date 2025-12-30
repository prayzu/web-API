<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\UserCustomer; // INI YANG BENAR
use App\Models\ChatCustomer;
use App\Models\Karyawan;
use App\Models\Notifikasi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class CustomerServiceController extends Controller
{
    // Public: Check customer service status (jam operasional)
    public function status()
    {
        try {
            $now = now();
            $hour = $now->hour;
            
            // Cek jam operasional online: 10:00-17:00 setiap hari
            $isOperational = ($hour >= 10 && $hour < 17);
            $status = $isOperational ? 'online' : 'offline';
            
            // Pesan status
            $message = $isOperational 
                ? 'Customer service sedang online. Jam operasional: 10:00 - 17:00'
                : 'Customer service sedang offline. Jam operasional: 10:00 - 17:00 setiap hari';
            
            // Data karyawan yang sedang bertugas (online)
            $operators = $isOperational 
                ? Karyawan::where('role', 'kasir')
                    ->orWhere('role', 'cs')
                    ->where('status', 'aktif')
                    ->select('id_karyawan', 'nama', 'foto_karyawan as foto')
                    ->limit(3)
                    ->get()
                : collect([]);
            
            return response()->json([
                'success' => true,
                'data' => [
                    'status' => $status,
                    'is_operational' => $isOperational,
                    'current_time' => $now->format('H:i'),
                    'current_day' => $now->format('l'),
                    'message' => $message,
                    'operational_hours' => '10:00 - 17:00 (Setiap hari)',
                    'operators_online' => $operators
                ]
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil status customer service'
            ], 500);
        }
    }

    // Public: Send message to customer service
    public function sendMessage(Request $request)
    {
        $request->validate([
            'nama' => 'required|string|max:100',
            'email' => 'required|email|max:100',
            'telepon' => 'nullable|string|max:20',
            'pesan' => 'required|string|max:1000',
            'subject' => 'required|string|max:200'
        ]);
        
        try {
            // Cek jam operasional
            $hour = now()->hour;
            $isOperational = ($hour >= 10 && $hour < 17);
            
            if (!$isOperational) {
                return response()->json([
                    'success' => false,
                    'message' => 'Customer service sedang offline. Silakan hubungi pada jam 10:00 - 17:00'
                ], 400);
            }
            
            // Simpan pesan
            $chat = ChatCustomer::create([
                'id_customer' => null, // Belum login
                'id_karyawan' => null,
                'nama_pengirim' => $request->nama,
                'email_pengirim' => $request->email,
                'telepon_pengirim' => $request->telepon,
                'subject' => $request->subject,
                'pesan' => $request->pesan,
                'tipe' => 'incoming',
                'status' => 'unread',
                'dibaca_oleh' => null,
                'dibaca_pada' => null
            ]);
            
            // Buat notifikasi untuk admin/kasir
            Notifikasi::create([
                'id_customer' => null,
                'id_karyawan' => null, // Notifikasi untuk semua kasir/cs
                'tipe' => 'customer_service',
                'judul' => 'Pesan Customer Service Baru',
                'pesan' => "Pesan baru dari {$request->nama} ({$request->email}): {$request->subject}",
                'status_baca' => 'unread'
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Pesan berhasil dikirim. Tim kami akan membalas segera.',
                'data' => [
                    'chat_id' => $chat->id_chat,
                    'nama' => $chat->nama_pengirim,
                    'subject' => $chat->subject,
                    'waktu_kirim' => $chat->created_at
                ]
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim pesan: ' . $e->getMessage()
            ], 500);
        }
    }

    // Customer: Get chat history (untuk customer yang sudah login)
    public function customerChatHistory(Request $request)
    {
        try {
            // Gunakan guard customer untuk mendapatkan user
            $customer = Auth::guard('customer')->user();
            
            if (!$customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terautentikasi sebagai customer'
                ], 401);
            }
            
            $chats = ChatCustomer::where('id_customer', $customer->id_customer)
                ->orWhere('email_pengirim', $customer->email)
                ->orderBy('created_at', 'desc')
                ->paginate(20);
            
            return response()->json([
                'success' => true,
                'data' => $chats
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil riwayat chat: ' . $e->getMessage()
            ], 500);
        }
    }

    // Customer: Send message (sudah login)
    public function sendCustomerMessage(Request $request)
    {
        $request->validate([
            'pesan' => 'required|string|max:1000',
            'subject' => 'nullable|string|max:200'
        ]);
        
        try {
            // Gunakan guard customer untuk mendapatkan user
            $customer = Auth::guard('customer')->user();
            
            if (!$customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terautentikasi sebagai customer'
                ], 401);
            }
            
            // Cek jam operasional
            $hour = now()->hour;
            $isOperational = ($hour >= 10 && $hour < 17);
            
            if (!$isOperational) {
                return response()->json([
                    'success' => false,
                    'message' => 'Customer service sedang offline. Silakan hubungi pada jam 10:00 - 17:00'
                ], 400);
            }
            
            $chat = ChatCustomer::create([
                'id_customer' => $customer->id_customer,
                'id_karyawan' => null,
                'nama_pengirim' => $customer->nama_lengkap,
                'email_pengirim' => $customer->email,
                'telepon_pengirim' => $customer->no_telepon,
                'subject' => $request->subject ?? 'Pertanyaan',
                'pesan' => $request->pesan,
                'tipe' => 'incoming',
                'status' => 'unread',
                'dibaca_oleh' => null,
                'dibaca_pada' => null
            ]);
            
            // Notifikasi untuk karyawan
            Notifikasi::create([
                'id_customer' => $customer->id_customer,
                'id_karyawan' => null,
                'tipe' => 'customer_service',
                'judul' => 'Pesan dari Customer',
                'pesan' => "{$customer->nama_lengkap} mengirim pesan: " . substr($request->pesan, 0, 100) . "...",
                'status_baca' => 'unread'
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Pesan berhasil dikirim',
                'data' => $chat
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim pesan: ' . $e->getMessage()
            ], 500);
        }
    }

    // Karyawan: Get active chats
    public function activeChats(Request $request)
    {
        try {
            // Pastikan user adalah karyawan
            if (!Auth::guard('karyawan')->check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya karyawan yang dapat mengakses.'
                ], 403);
            }
            
            $chats = ChatCustomer::where('status', 'unread')
                ->orWhere('status', 'pending')
                ->with(['customer' => function($query) {
                    $query->select('id_customer', 'nama_lengkap as nama', 'email', 'no_telepon');
                }])
                ->orderBy('created_at', 'desc')
                ->paginate(20);
            
            return response()->json([
                'success' => true,
                'data' => $chats
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil chat aktif: ' . $e->getMessage()
            ], 500);
        }
    }

    // Karyawan: Get chat history with specific customer
    public function chatHistory($customer_id)
    {
        try {
            // Pastikan user adalah karyawan
            $karyawan = Auth::guard('karyawan')->user();
            
            if (!$karyawan) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya karyawan yang dapat mengakses.'
                ], 403);
            }
            
            $chats = ChatCustomer::where('id_customer', $customer_id)
                ->orWhere('email_pengirim', function($query) use ($customer_id) {
                    $query->select('email')
                        ->from('user_customer')
                        ->where('id_customer', $customer_id);
                })
                ->orderBy('created_at', 'asc')
                ->get();
            
            // Update status menjadi read
            ChatCustomer::where('id_customer', $customer_id)
                ->where('status', 'unread')
                ->update([
                    'status' => 'read',
                    'dibaca_oleh' => $karyawan->id_karyawan ?? null,
                    'dibaca_pada' => now()
                ]);
            
            return response()->json([
                'success' => true,
                'data' => $chats
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil riwayat chat: ' . $e->getMessage()
            ], 500);
        }
    }

    // Karyawan: Reply to customer
    public function replyCustomer(Request $request, $customer_id)
    {
        $request->validate([
            'pesan' => 'required|string|max:1000'
        ]);
        
        DB::beginTransaction();
        try {
            // Gunakan guard karyawan untuk mendapatkan user
            $karyawan = Auth::guard('karyawan')->user();
            
            if (!$karyawan) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terautentikasi sebagai karyawan'
                ], 401);
            }
            
            $customer = UserCustomer::find($customer_id);
            
            if (!$customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Customer tidak ditemukan'
                ], 404);
            }
            
            // Simpan balasan
            $reply = ChatCustomer::create([
                'id_customer' => $customer_id,
                'id_karyawan' => $karyawan->id_karyawan,
                'nama_pengirim' => $karyawan->nama,
                'email_pengirim' => $karyawan->email ?? 'karyawan@distrozone.com',
                'telepon_pengirim' => $karyawan->no_telepon,
                'subject' => 'Balasan dari Customer Service',
                'pesan' => $request->pesan,
                'tipe' => 'outgoing',
                'status' => 'sent',
                'dibaca_oleh' => null,
                'dibaca_pada' => null
            ]);
            
            // Update chat incoming menjadi responded
            ChatCustomer::where('id_customer', $customer_id)
                ->where('tipe', 'incoming')
                ->where('status', 'unread')
                ->update(['status' => 'responded']);
            
            // Notifikasi untuk customer
            Notifikasi::create([
                'id_customer' => $customer_id,
                'id_karyawan' => null,
                'tipe' => 'customer_service',
                'judul' => 'Balasan dari Customer Service',
                'pesan' => "Tim DistroZone telah membalas pesan Anda: " . substr($request->pesan, 0, 100) . "...",
                'status_baca' => 'unread'
            ]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Balasan berhasil dikirim',
                'data' => $reply
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim balasan: ' . $e->getMessage()
            ], 500);
        }
    }

    // Karyawan: Close chat session
    public function closeChat($customer_id)
    {
        try {
            // Pastikan user adalah karyawan
            $karyawan = Auth::guard('karyawan')->user();
            
            if (!$karyawan) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya karyawan yang dapat mengakses.'
                ], 403);
            }
            
            ChatCustomer::where('id_customer', $customer_id)
                ->where('status', '!=', 'closed')
                ->update(['status' => 'closed']);
            
            return response()->json([
                'success' => true,
                'message' => 'Chat session ditutup'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menutup chat: ' . $e->getMessage()
            ], 500);
        }
    }

    // Karyawan/Admin: Get customer service statistics
    public function stats(Request $request)
    {
        try {
            // Pastikan user adalah karyawan atau admin
            $karyawan = Auth::guard('karyawan')->user();
            
            if (!$karyawan) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya karyawan yang dapat mengakses.'
                ], 403);
            }
            
            $startDate = $request->get('start_date', now()->subDays(30)->format('Y-m-d'));
            $endDate = $request->get('end_date', now()->format('Y-m-d'));
            
            $stats = [
                'total_chats' => ChatCustomer::whereBetween('created_at', [$startDate, $endDate])->count(),
                'unread_chats' => ChatCustomer::where('status', 'unread')->count(),
                'pending_chats' => ChatCustomer::where('status', 'pending')->count(),
                'responded_chats' => ChatCustomer::where('status', 'responded')->count(),
                'closed_chats' => ChatCustomer::where('status', 'closed')->count(),
                'average_response_time' => $this->calculateAverageResponseTime($startDate, $endDate),
                'top_customers' => $this->getTopCustomers($startDate, $endDate),
                'chat_by_hour' => $this->getChatsByHour($startDate, $endDate),
                'chat_by_day' => $this->getChatsByDay($startDate, $endDate)
            ];
            
            return response()->json([
                'success' => true,
                'data' => $stats,
                'period' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate
                ]
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil statistik: ' . $e->getMessage()
            ], 500);
        }
    }
    
    private function calculateAverageResponseTime($startDate, $endDate)
    {
        $chats = ChatCustomer::whereBetween('created_at', [$startDate, $endDate])
            ->where('tipe', 'incoming')
            ->whereNotNull('dibaca_pada')
            ->get();
        
        if ($chats->isEmpty()) return 0;
        
        $totalSeconds = 0;
        foreach ($chats as $chat) {
            $responseTime = strtotime($chat->dibaca_pada) - strtotime($chat->created_at);
            $totalSeconds += $responseTime;
        }
        
        $averageSeconds = $totalSeconds / $chats->count();
        
        // Convert to hours/minutes
        $hours = floor($averageSeconds / 3600);
        $minutes = floor(($averageSeconds % 3600) / 60);
        
        return [
            'seconds' => round($averageSeconds),
            'formatted' => ($hours > 0 ? "{$hours} jam " : "") . "{$minutes} menit"
        ];
    }
    
    private function getTopCustomers($startDate, $endDate)
    {
        return ChatCustomer::select(
                'id_customer',
                'nama_pengirim',
                'email_pengirim',
                DB::raw('COUNT(*) as total_chats')
            )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereNotNull('id_customer')
            ->groupBy('id_customer', 'nama_pengirim', 'email_pengirim')
            ->orderBy('total_chats', 'desc')
            ->limit(10)
            ->get();
    }
    
    private function getChatsByHour($startDate, $endDate)
    {
        return ChatCustomer::select(
                DB::raw('HOUR(created_at) as hour'),
                DB::raw('COUNT(*) as count')
            )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy(DB::raw('HOUR(created_at)'))
            ->orderBy('hour')
            ->get();
    }
    
    private function getChatsByDay($startDate, $endDate)
    {
        return ChatCustomer::select(
                DB::raw('DAYNAME(created_at) as day'),
                DB::raw('COUNT(*) as count')
            )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy(DB::raw('DAYNAME(created_at)'))
            ->orderBy(DB::raw('DAYOFWEEK(created_at)'))
            ->get();
    }
}