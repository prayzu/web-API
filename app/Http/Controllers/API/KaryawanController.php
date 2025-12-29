<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Karyawan;
use App\Models\Admin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB; // TAMBAH INI!

class KaryawanController extends Controller
{
    // List semua karyawan
    public function index(Request $request)
    {
        $query = Karyawan::with('admin');
        
        // Filter by role
        if ($request->has('role')) {
            $query->where('role', $request->role);
        }
        
        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }
        
        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('nama', 'like', "%$search%")
                  ->orWhere('id_karyawan', 'like', "%$search%")
                  ->orWhere('username', 'like', "%$search%")
                  ->orWhere('nik', 'like', "%$search%");
            });
        }
        
        $karyawan = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));
        
        return response()->json([
            'success' => true,
            'data' => $karyawan
        ]);
    }
    
    // Detail karyawan
    public function show($id)
    {
        $karyawan = Karyawan::with(['admin', 'penjualanOffline' => function($query) {
            $query->orderBy('tgl_transaksi', 'desc')->limit(10);
        }])->find($id);
        
        if (!$karyawan) {
            return response()->json([
                'success' => false,
                'message' => 'Karyawan tidak ditemukan'
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'data' => $karyawan
        ]);
    }
    
    // Tambah karyawan baru
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id_admin' => 'required|exists:admin,id_admin',
            'nama' => 'required|string|max:100',
            'alamat' => 'nullable|string',
            'no_telepon' => 'nullable|string|max:20',
            'nik' => 'required|string|max:20|unique:karyawan,nik',
            'foto_karyawan' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'username' => 'required|string|max:50|unique:karyawan,username',
            'password' => 'required|string|min:6',
            'role' => 'required|in:admin,kasir,cs'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }
        
        DB::beginTransaction();
        try {
            $data = $request->except('foto_karyawan', 'password');
            $data['password'] = Hash::make($request->password);
            
            // Handle upload foto
            if ($request->hasFile('foto_karyawan')) {
                $path = $request->file('foto_karyawan')->store('karyawan', 'public');
                $data['foto_karyawan'] = $path;
            }
            
            // ID akan auto-generate dari trigger
            $karyawan = Karyawan::create($data);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Karyawan berhasil ditambahkan',
                'data' => $karyawan
            ], 201);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // Update karyawan
    public function update(Request $request, $id)
    {
        $karyawan = Karyawan::find($id);
        
        if (!$karyawan) {
            return response()->json([
                'success' => false,
                'message' => 'Karyawan tidak ditemukan'
            ], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'nama' => 'sometimes|string|max:100',
            'alamat' => 'nullable|string',
            'no_telepon' => 'nullable|string|max:20',
            'nik' => 'sometimes|string|max:20|unique:karyawan,nik,' . $id . ',id_karyawan',
            'foto_karyawan' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'username' => 'sometimes|string|max:50|unique:karyawan,username,' . $id . ',id_karyawan',
            'role' => 'sometimes|in:admin,kasir,cs',
            'status' => 'sometimes|in:aktif,nonaktif'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }
        
        DB::beginTransaction();
        try {
            $data = $request->except('foto_karyawan', 'password');
            
            // Handle password update
            if ($request->has('password')) {
                $data['password'] = Hash::make($request->password);
            }
            
            // Handle upload foto baru
            if ($request->hasFile('foto_karyawan')) {
                // Hapus foto lama jika ada
                if ($karyawan->foto_karyawan && Storage::disk('public')->exists($karyawan->foto_karyawan)) {
                    Storage::disk('public')->delete($karyawan->foto_karyawan);
                }
                
                $path = $request->file('foto_karyawan')->store('karyawan', 'public');
                $data['foto_karyawan'] = $path;
            }
            
            $karyawan->update($data);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Karyawan berhasil diupdate',
                'data' => $karyawan->fresh()
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // Hapus karyawan
    public function destroy($id)
    {
        $karyawan = Karyawan::find($id);
        
        if (!$karyawan) {
            return response()->json([
                'success' => false,
                'message' => 'Karyawan tidak ditemukan'
            ], 404);
        }
        
        // Cek apakah karyawan memiliki transaksi
        $hasTransactions = $karyawan->penjualanOffline()->exists();
        
        if ($hasTransactions) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghapus karyawan yang memiliki riwayat transaksi'
            ], 400);
        }
        
        DB::beginTransaction();
        try {
            // Hapus foto jika ada
            if ($karyawan->foto_karyawan && Storage::disk('public')->exists($karyawan->foto_karyawan)) {
                Storage::disk('public')->delete($karyawan->foto_karyawan);
            }
            
            $karyawan->delete();
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Karyawan berhasil dihapus'
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // Reset password karyawan
    public function resetPassword(Request $request, $id)
    {
        $request->validate([
            'password_baru' => 'required|string|min:6'
        ]);
        
        $karyawan = Karyawan::find($id);
        
        if (!$karyawan) {
            return response()->json([
                'success' => false,
                'message' => 'Karyawan tidak ditemukan'
            ], 404);
        }
        
        $karyawan->update([
            'password' => Hash::make($request->password_baru)
        ]);
        
        return response()->json([
            'success' => true,
            'message' => 'Password berhasil direset'
        ]);
    }
    
    // Toggle status aktif/nonaktif
    public function toggleStatus($id)
    {
        $karyawan = Karyawan::find($id);
        
        if (!$karyawan) {
            return response()->json([
                'success' => false,
                'message' => 'Karyawan tidak ditemukan'
            ], 404);
        }
        
        $statusBaru = $karyawan->status === 'aktif' ? 'nonaktif' : 'aktif';
        $karyawan->update(['status' => $statusBaru]);
        
        return response()->json([
            'success' => true,
            'message' => "Status karyawan diubah menjadi {$statusBaru}",
            'data' => [
                'id' => $karyawan->id_karyawan,
                'nama' => $karyawan->nama,
                'status_lama' => $karyawan->status === 'aktif' ? 'nonaktif' : 'aktif',
                'status_baru' => $statusBaru
            ]
        ]);
    }
    
    // List karyawan by role
    public function byRole($role)
    {
        if (!in_array($role, ['admin', 'kasir', 'cs'])) {
            return response()->json([
                'success' => false,
                'message' => 'Role tidak valid'
            ], 400);
        }
        
        $karyawan = Karyawan::where('role', $role)
            ->where('status', 'aktif')
            ->orderBy('nama')
            ->get();
        
        return response()->json([
            'success' => true,
            'count' => $karyawan->count(),
            'data' => $karyawan
        ]);
    }
}