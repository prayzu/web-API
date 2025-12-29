<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\LogAktivitas;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class LogAktivitasController extends Controller
{
    // Get all logs dengan pagination
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 20);
        $page = $request->get('page', 1);
        
        $logs = LogAktivitas::with(['user' => function($query) {
                $query->select('id_karyawan', 'nama', 'role');
            }])
            ->orderBy('timestamp', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);
        
        return response()->json([
            'success' => true,
            'data' => $logs->items(),
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
                'last_page' => $logs->lastPage()
            ]
        ]);
    }
    
    // Get logs by user
    public function byUser($user_id)
    {
        $logs = LogAktivitas::where('user_id', $user_id)
            ->orderBy('timestamp', 'desc')
            ->get();
        
        return response()->json([
            'success' => true,
            'data' => $logs
        ]);
    }
    
    // Get logs by module
    public function byModul($modul)
    {
        $logs = LogAktivitas::where('modul', $modul)
            ->orderBy('timestamp', 'desc')
            ->get();
        
        return response()->json([
            'success' => true,
            'data' => $logs
        ]);
    }
    
    // Log aktivitas baru (untuk internal use)
    public static function createLog($userId, $userType, $aktivitas, $modul, $detail = null, $ip = null)
    {
        try {
            LogAktivitas::create([
                'user_id' => $userId,
                'user_type' => $userType,
                'aktivitas' => $aktivitas,
                'modul' => $modul,
                'detail' => $detail,
                'ip_address' => $ip ?: request()->ip(),
                'timestamp' => now()
            ]);
            
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}