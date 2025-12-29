<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\Admin;
use App\Models\Karyawan;
use App\Models\UserCustomer; // Pastikan model ini sudah dibuat

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required',
            'password' => 'required',
            'role' => 'required|in:admin,karyawan,customer' // Validasi nilai role
        ]);

        // Cek user berdasarkan role
        if ($request->role === 'admin') {
            $user = Admin::where('username', $request->username)->first();
        } elseif ($request->role === 'karyawan') {
            $user = Karyawan::where('username', $request->username)->first();
        } else { // customer
            // Note: Untuk customer, menggunakan email sebagai username
            $user = UserCustomer::where('email', $request->username)->first();
        }

        // Validasi kredensial
        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah'
            ], 401);
        }

        // Hapus token lama (1 user = 1 token aktif)
        if (method_exists($user, 'tokens')) {
            $user->tokens()->delete();
        }

        // Buat token baru
        $token = null;
        if (method_exists($user, 'createToken')) {
            $token = $user->createToken('distrozone-token')->plainTextToken;
        }

        // Siapkan response
        $response = [
            'success' => true,
            'role' => $request->role,
            'data' => $user
        ];

        // Tambahkan token jika berhasil dibuat
        if ($token) {
            $response['token'] = $token;
        }

        return response()->json($response);
    }

    // Optional: Tambahkan logout function
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        
        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil'
        ]);
    }
}