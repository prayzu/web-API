<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Models\UserCustomer;

class CustomerAuthController extends Controller
{
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama' => 'required|string|max:255',
            'username' => 'required|string|max:50|unique:user_customer',
            'email' => 'required|string|email|max:100|unique:user_customer',
            'password' => 'required|string|min:6',
            'no_telepon' => 'nullable|string|max:20',
            'alamat_lengkap' => 'nullable|string',
            'kota' => 'nullable|string|max:50',
            'provinsi' => 'nullable|string|max:50'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $customer = UserCustomer::create([
            'nama' => $request->nama,
            'username' => $request->username,
            'nama_lengkap' => $request->nama, // Default sama dengan nama
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'no_telepon' => $request->no_telepon,
            'alamat_lengkap' => $request->alamat_lengkap,
            'kota' => $request->kota,
            'provinsi' => $request->provinsi,
            'status' => 'aktif'
        ]);

        $token = $customer->createToken('distrozone-customer-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registrasi berhasil',
            'token' => $token,
            'data' => $customer
        ], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required'
        ]);

        // Cek apakah input adalah email atau username
        $customer = UserCustomer::where('username', $request->username)
                    ->orWhere('email', $request->username)
                    ->first();

        if (!$customer || !Hash::check($request->password, $customer->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Username/email atau password salah'
            ], 401);
        }

        if ($customer->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'message' => 'Akun dinonaktifkan'
            ], 403);
        }

        // Update last login
        $customer->update(['last_login' => now()]);

        // Hapus token lama
        $customer->tokens()->delete();

        // Buat token baru
        $token = $customer->createToken('distrozone-customer-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'role' => 'customer',
            'token' => $token,
            'data' => $customer
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        
        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil'
        ]);
    }

    public function profile(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $request->user()
        ]);
    }
}