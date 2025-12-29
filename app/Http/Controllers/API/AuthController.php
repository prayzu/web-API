<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Models\Karyawan;
use App\Models\Admin;

class AuthController extends Controller
{
    /**
     * POST /auth/login - Login for Karyawan & Admin
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string',
            'password' => 'required|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }

        // Coba login sebagai Karyawan
        $karyawan = Karyawan::where('username', $request->username)->first();
        
        if ($karyawan && Hash::check($request->password, $karyawan->password)) {
            if ($karyawan->status !== 'aktif') {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun karyawan tidak aktif. Silakan hubungi admin.'
                ], 403);
            }
            
            // Update last login
            $karyawan->update(['last_login' => now()]);
            
            // Create token
            $token = $karyawan->createToken('karyawan-token', ['karyawan'])->plainTextToken;
            
            return response()->json([
                'success' => true,
                'message' => 'Login berhasil',
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => config('sanctum.expiration', 525600), // dalam menit
                'user' => [
                    'id' => $karyawan->id_karyawan,
                    'nama' => $karyawan->nama,
                    'username' => $karyawan->username,
                    'role' => $karyawan->role,
                    'status' => $karyawan->status,
                    'type' => 'karyawan',
                    'last_login' => $karyawan->last_login,
                    'created_at' => $karyawan->created_at
                ]
            ]);
        }
        
        // Coba login sebagai Admin
        $admin = Admin::where('username', $request->username)->first();
        
        if ($admin && Hash::check($request->password, $admin->password)) {
            // Update last login
            $admin->update(['last_login' => now()]);
            
            // Create token
            $token = $admin->createToken('admin-token', ['admin'])->plainTextToken;
            
            return response()->json([
                'success' => true,
                'message' => 'Login berhasil',
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => config('sanctum.expiration', 525600),
                'user' => [
                    'id' => $admin->id_admin,
                    'nama' => $admin->nama_lengkap,
                    'username' => $admin->username,
                    'email' => $admin->email,
                    'role' => 'admin',
                    'type' => 'admin',
                    'last_login' => $admin->last_login,
                    'created_at' => $admin->created_at
                ]
            ]);
        }
        
        return response()->json([
            'success' => false,
            'message' => 'Username atau password salah'
        ], 401);
    }
    
    /**
     * POST /auth/logout - Logout current user
     */
    public function logout(Request $request)
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada user yang login'
                ], 401);
            }
            
            // Delete current token
            $user->currentAccessToken()->delete();
            
            return response()->json([
                'success' => true,
                'message' => 'Logout berhasil'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal logout',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * GET /auth/user - Get current authenticated user
     */
    public function user(Request $request)
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terautentikasi'
                ], 401);
            }
            
            // Check user type from token
            $token = $user->currentAccessToken();
            $abilities = $token->abilities ?? [];
            
            if (in_array('admin', $abilities)) {
                // User is admin
                $admin = Admin::find($user->tokenable_id);
                
                if (!$admin) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Data admin tidak ditemukan'
                    ], 404);
                }
                
                return response()->json([
                    'success' => true,
                    'data' => [
                        'id' => $admin->id_admin,
                        'nama' => $admin->nama_lengkap,
                        'username' => $admin->username,
                        'email' => $admin->email,
                        'no_telepon' => $admin->no_telepon,
                        'role' => 'admin',
                        'type' => 'admin',
                        'last_login' => $admin->last_login,
                        'created_at' => $admin->created_at
                    ]
                ]);
                
            } elseif (in_array('karyawan', $abilities)) {
                // User is karyawan
                $karyawan = Karyawan::find($user->tokenable_id);
                
                if (!$karyawan) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Data karyawan tidak ditemukan'
                    ], 404);
                }
                
                return response()->json([
                    'success' => true,
                    'data' => [
                        'id' => $karyawan->id_karyawan,
                        'nama' => $karyawan->nama,
                        'username' => $karyawan->username,
                        'alamat' => $karyawan->alamat,
                        'no_telepon' => $karyawan->no_telepon,
                        'nik' => $karyawan->nik,
                        'foto_karyawan' => $karyawan->foto_karyawan,
                        'role' => $karyawan->role,
                        'status' => $karyawan->status,
                        'type' => 'karyawan',
                        'last_login' => $karyawan->last_login,
                        'created_at' => $karyawan->created_at,
                        'updated_at' => $karyawan->updated_at
                    ]
                ]);
            }
            
            return response()->json([
                'success' => false,
                'message' => 'Tipe user tidak dikenali'
            ], 400);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data user',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * POST /auth/refresh - Refresh token
     */
    public function refresh(Request $request)
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terautentikasi'
                ], 401);
            }
            
            // Delete old token
            $user->currentAccessToken()->delete();
            
            // Get user type
            $token = $user->currentAccessToken();
            $abilities = $token->abilities ?? [];
            
            // Create new token
            if (in_array('admin', $abilities)) {
                $newToken = $user->createToken('admin-token', ['admin'])->plainTextToken;
            } elseif (in_array('karyawan', $abilities)) {
                $newToken = $user->createToken('karyawan-token', ['karyawan'])->plainTextToken;
            } else {
                $newToken = $user->createToken('user-token')->plainTextToken;
            }
            
            return response()->json([
                'success' => true,
                'message' => 'Token berhasil direfresh',
                'token' => $newToken,
                'token_type' => 'Bearer',
                'expires_in' => config('sanctum.expiration', 525600)
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal merefresh token',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * POST /auth/change-password - Change password
     */
    public function changePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
            'new_password_confirmation' => 'required|string|min:6'
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }
        
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terautentikasi'
                ], 401);
            }
            
            // Check user type
            $token = $user->currentAccessToken();
            $abilities = $token->abilities ?? [];
            
            if (in_array('admin', $abilities)) {
                $model = Admin::find($user->tokenable_id);
            } elseif (in_array('karyawan', $abilities)) {
                $model = Karyawan::find($user->tokenable_id);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Tipe user tidak dikenali'
                ], 400);
            }
            
            if (!$model) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data user tidak ditemukan'
                ], 404);
            }
            
            // Verify current password
            if (!Hash::check($request->current_password, $model->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Password saat ini salah'
                ], 400);
            }
            
            // Update password
            $model->update([
                'password' => Hash::make($request->new_password)
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Password berhasil diubah'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengubah password',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * POST /auth/check - Check authentication status
     */
    public function check(Request $request)
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'authenticated' => false,
                    'message' => 'Tidak terautentikasi'
                ], 401);
            }
            
            $token = $user->currentAccessToken();
            $abilities = $token->abilities ?? [];
            
            return response()->json([
                'success' => true,
                'authenticated' => true,
                'message' => 'Terautentikasi',
                'data' => [
                    'user_id' => $user->tokenable_id,
                    'abilities' => $abilities,
                    'expires_at' => $token->expires_at,
                    'last_used_at' => $token->last_used_at
                ]
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'authenticated' => false,
                'message' => 'Error checking authentication'
            ], 500);
        }
    }
}