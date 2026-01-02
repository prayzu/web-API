<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Models\Karyawan;
use App\Models\Admin;
use App\Models\UserCustomer;

class AuthController extends Controller
{
    /**
     * POST /auth/login - Login for Karyawan, Admin & Customer
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string',
            'password' => 'required|string',
            'user_type' => 'sometimes|string|in:karyawan,admin,customer' // Optional: specify user type
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }

        $username = $request->username;
        $password = $request->password;
        $userType = $request->input('user_type');

        // ===== LOGIN UNTUK KARYAWAN =====
        if (!$userType || $userType === 'karyawan') {
            $karyawan = Karyawan::where('username', $username)->first();
            
            if ($karyawan && Hash::check($password, $karyawan->password)) {
                if ($karyawan->status !== 'aktif') {
                    return response()->json([
                        'success' => false,
                        'message' => 'Akun karyawan tidak aktif. Silakan hubungi admin.'
                    ], 403);
                }
                
                // Update last login
                $karyawan->update(['last_login' => now()]);
                
                // Hapus token lama jika ada
                $karyawan->tokens()->delete();
                
                // Create token dengan guard karyawan dan abilities sesuai role
                $abilities = ['karyawan'];
                if ($karyawan->role === 'admin') {
                    $abilities[] = 'admin'; // Karyawan dengan role admin mendapatkan ability admin juga
                }
                
                $token = $karyawan->createToken(
                    'karyawan-token-' . $karyawan->id_karyawan,
                    $abilities,
                    null, // expires_at
                    'karyawan' // guard name
                )->plainTextToken;
                
                return response()->json([
                    'success' => true,
                    'message' => 'Login karyawan berhasil',
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => config('sanctum.expiration', 525600),
                    'user' => [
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
                        'created_at' => $karyawan->created_at
                    ]
                ]);
            }
            
            // Jika user_type adalah karyawan dan tidak ditemukan, langsung return error
            if ($userType === 'karyawan') {
                return response()->json([
                    'success' => false,
                    'message' => 'Username atau password salah untuk karyawan'
                ], 401);
            }
        }

        // ===== LOGIN UNTUK ADMIN (MODEL ADMIN, bukan karyawan dengan role admin) =====
        if (!$userType || $userType === 'admin') {
            $admin = Admin::where('username', $username)->first();
            
            if ($admin && Hash::check($password, $admin->password)) {
                // Update last login
                $admin->update(['last_login' => now()]);
                
                // Hapus token lama jika ada
                $admin->tokens()->delete();
                
                // Create token dengan guard admin
                $token = $admin->createToken(
                    'admin-token-' . $admin->id_admin,
                    ['admin'], // Admin model always has admin ability
                    null, // expires_at
                    'admin' // guard name
                )->plainTextToken;
                
                return response()->json([
                    'success' => true,
                    'message' => 'Login admin berhasil',
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => config('sanctum.expiration', 525600),
                    'user' => [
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
            }
            
            // Jika user_type adalah admin dan tidak ditemukan, langsung return error
            if ($userType === 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'Username atau password salah untuk admin'
                ], 401);
            }
        }

        // ===== LOGIN UNTUK CUSTOMER =====
        if (!$userType || $userType === 'customer') {
            $customer = UserCustomer::where('username', $username)->first();
            
            if ($customer && Hash::check($password, $customer->password)) {
                if ($customer->status !== 'aktif') {
                    return response()->json([
                        'success' => false,
                        'message' => 'Akun customer tidak aktif. Silakan hubungi admin.'
                    ], 403);
                }
                
                // Update last login
                $customer->last_login = now();
                $customer->saveQuietly();
                
                // Hapus token lama jika ada
                $customer->tokens()->delete();
                
                // Create token dengan guard customer
                $token = $customer->createToken(
                    'customer-token-' . $customer->id_customer,
                    ['customer'],
                    null, // expires_at
                    'customer' // guard name
                )->plainTextToken;
                
                return response()->json([
                    'success' => true,
                    'message' => 'Login customer berhasil',
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => config('sanctum.expiration', 525600),
                    'user' => [
                        'id' => $customer->id_customer,
                        'nama' => $customer->nama,
                        'nama_lengkap' => $customer->nama_lengkap,
                        'username' => $customer->username,
                        'email' => $customer->email,
                        'no_telepon' => $customer->no_telepon,
                        'alamat' => $customer->alamat,
                        'alamat_lengkap' => $customer->alamat_lengkap,
                        'kota' => $customer->kota,
                        'provinsi' => $customer->provinsi,
                        'role' => 'customer',
                        'type' => 'customer',
                        'status' => $customer->status,
                        'last_login' => $customer->last_login,
                        'registered_at' => $customer->registered_at
                    ]
                ]);
            }
            
            // Jika user_type adalah customer dan tidak ditemukan, langsung return error
            if ($userType === 'customer') {
                return response()->json([
                    'success' => false,
                    'message' => 'Username atau password salah untuk customer'
                ], 401);
            }
        }

        // Jika sampai sini, berarti tidak ditemukan di semua tipe user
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
            
            // Check token abilities untuk menentukan tipe user
            $token = $user->currentAccessToken();
            $abilities = $token->abilities ?? [];
            
            if (in_array('admin', $abilities)) {
                // User adalah admin (bisa dari model Admin atau Karyawan dengan role admin)
                if ($user instanceof \App\Models\Admin) {
                    return response()->json([
                        'success' => true,
                        'data' => [
                            'id' => $user->id_admin,
                            'nama' => $user->nama_lengkap,
                            'username' => $user->username,
                            'email' => $user->email,
                            'no_telepon' => $user->no_telepon,
                            'role' => 'admin',
                            'type' => 'admin',
                            'last_login' => $user->last_login,
                            'created_at' => $user->created_at
                        ]
                    ]);
                } elseif ($user instanceof \App\Models\Karyawan) {
                    // Karyawan dengan role admin
                    return response()->json([
                        'success' => true,
                        'data' => [
                            'id' => $user->id_karyawan,
                            'nama' => $user->nama,
                            'username' => $user->username,
                            'alamat' => $user->alamat,
                            'no_telepon' => $user->no_telepon,
                            'nik' => $user->nik,
                            'foto_karyawan' => $user->foto_karyawan,
                            'role' => $user->role,
                            'status' => $user->status,
                            'type' => 'karyawan',
                            'has_admin_access' => true,
                            'last_login' => $user->last_login,
                            'created_at' => $user->created_at,
                            'updated_at' => $user->updated_at
                        ]
                    ]);
                }
            }
            
            if (in_array('karyawan', $abilities)) {
                // User adalah karyawan (tanpa admin access)
                return response()->json([
                    'success' => true,
                    'data' => [
                        'id' => $user->id_karyawan,
                        'nama' => $user->nama,
                        'username' => $user->username,
                        'alamat' => $user->alamat,
                        'no_telepon' => $user->no_telepon,
                        'nik' => $user->nik,
                        'foto_karyawan' => $user->foto_karyawan,
                        'role' => $user->role,
                        'status' => $user->status,
                        'type' => 'karyawan',
                        'last_login' => $user->last_login,
                        'created_at' => $user->created_at,
                        'updated_at' => $user->updated_at
                    ]
                ]);
            }
            
            if (in_array('customer', $abilities)) {
                // User adalah customer
                return response()->json([
                    'success' => true,
                    'data' => [
                        'id' => $user->id_customer,
                        'nama' => $user->nama,
                        'nama_lengkap' => $user->nama_lengkap,
                        'username' => $user->username,
                        'email' => $user->email,
                        'no_telepon' => $user->no_telepon,
                        'alamat' => $user->alamat,
                        'alamat_lengkap' => $user->alamat_lengkap,
                        'kota' => $user->kota,
                        'provinsi' => $user->provinsi,
                        'role' => 'customer',
                        'type' => 'customer',
                        'status' => $user->status,
                        'last_login' => $user->last_login,
                        'registered_at' => $user->registered_at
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
            
            // Get current token abilities
            $token = $user->currentAccessToken();
            $abilities = $token->abilities ?? [];
            
            // Delete old token
            $user->currentAccessToken()->delete();
            
            // Determine guard based on abilities
            $guard = null;
            if (in_array('admin', $abilities)) {
                $guard = 'admin';
            } elseif (in_array('karyawan', $abilities)) {
                $guard = 'karyawan';
            } elseif (in_array('customer', $abilities)) {
                $guard = 'customer';
            }
            
            // Create new token with same abilities
            $newToken = $user->createToken(
                $guard . '-refresh-token',
                $abilities,
                null,
                $guard
            )->plainTextToken;
            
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
            
            // Verify current password
            if (!Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Password saat ini salah'
                ], 400);
            }
            
            // Update password
            $user->update([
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
                    'user_id' => $user->id_admin ?? $user->id_karyawan ?? $user->id_customer ?? null,
                    'user_type' => get_class($user),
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