<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\UserCustomer;
use Illuminate\Support\Facades\Validator;

class CustomerAuthController extends Controller
{
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama' => 'required|string|max:255',
            'username' => 'required|string|unique:user_customer,username',
            'email' => 'required|email|unique:user_customer,email',
            'password' => 'required|string|min:6',
            'no_telepon' => 'nullable|string'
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
            'password' => Hash::make($request->password),
            'nama_lengkap' => $request->nama,
            'email' => $request->email,
            'no_telepon' => $request->no_telepon,
            'status' => 'aktif'
        ]);
        
        $token = $customer->createToken('customer-token')->plainTextToken;
        
        return response()->json([
            'success' => true,
            'token' => $token,
            'user' => [
                'id' => $customer->id_customer,
                'nama' => $customer->nama,
                'username' => $customer->username,
                'email' => $customer->email
            ]
        ], 201);
    }
    
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required',
            'password' => 'required'
        ]);
        
        $customer = UserCustomer::where('username', $request->username)->first();
        
        if (!$customer || !Hash::check($request->password, $customer->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah'
            ], 401);
        }
        
        if ($customer->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'message' => 'Akun customer tidak aktif'
            ], 403);
        }
        
        // Update last login
        $customer->last_login = now();
        $customer->saveQuietly();
        
        $token = $customer->createToken('customer-token')->plainTextToken;
        
        return response()->json([
            'success' => true,
            'token' => $token,
            'user' => [
                'id' => $customer->id_customer,
                'nama' => $customer->nama,
                'username' => $customer->username,
                'email' => $customer->email
            ]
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
            'user' => $request->user()
        ]);
    }
}