<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\Admin;
use App\Models\Karyawan;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        // TEST DULU: cek request masuk
        if (!$request->has('username')) {
            return response()->json(['error' => 'request masuk']);
        }

        // Cek admin
        $admin = Admin::where('username', $request->username)->first();
        if ($admin && Hash::check($request->password, $admin->password)) {
            return response()->json([
                'success' => true,
                'role' => 'admin',
                'data' => $admin
            ]);
        }

        // Cek kasir
        $kasir = Karyawan::where('username', $request->username)->first();
        if ($kasir && Hash::check($request->password, $kasir->password)) {
            return response()->json([
                'success' => true,
                'role' => 'kasir',
                'data' => $kasir
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Username atau password salah'
        ], 401);
    }
}
