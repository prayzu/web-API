<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use App\Models\Karyawan;
use App\Models\Admin;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required',
            'password' => 'required'
        ]);

        // Coba login sebagai Karyawan
        $karyawan = Karyawan::where('username', $request->username)->first();
        
        if ($karyawan && Hash::check($request->password, $karyawan->password)) {
            if ($karyawan->status !== 'aktif') {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun karyawan tidak aktif'
                ], 403);
            }
            
            // Update last login
            $karyawan->update(['last_login' => now()]);
            
            $token = $karyawan->createToken('karyawan-token')->plainTextToken;
            
            return response()->json([
                'success' => true,
                'token' => $token,
                'user' => [
                    'id' => $karyawan->id_karyawan,
                    'nama' => $karyawan->nama,
                    'username' => $karyawan->username,
                    'role' => $karyawan->role,
                    'type' => 'karyawan'
                ]
            ]);
        }
        
        // Coba login sebagai Admin
        $admin = Admin::where('username', $request->username)->first();
        
        if ($admin && Hash::check($request->password, $admin->password)) {
            // Update last login
            $admin->update(['last_login' => now()]);
            
            $token = $admin->createToken('admin-token')->plainTextToken;
            
            return response()->json([
                'success' => true,
                'token' => $token,
                'user' => [
                    'id' => $admin->id_admin,
                    'nama' => $admin->nama_lengkap,
                    'username' => $admin->username,
                    'role' => 'admin',
                    'type' => 'admin'
                ]
            ]);
        }
        
        return response()->json([
            'success' => false,
            'message' => 'Username atau password salah'
        ], 401);
    }
    
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        
        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil'
        ]);
    }
}