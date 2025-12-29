<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Kaos;

class ProdukController extends Controller
{
    public function index(Request $request)
    {
        // Filter produk aktif saja untuk customer
        $query = Kaos::where('status', 'aktif');

        // Filter berdasarkan size jika ada
        if ($request->has('size')) {
            $query->where('size', $request->size);
        }

        // Filter berdasarkan type
        if ($request->has('type')) {
            $query->where('type_kaos', $request->type);
        }

        // Filter berdasarkan merek
        if ($request->has('merek')) {
            $query->where('merek_kaos', 'like', '%' . $request->merek . '%');
        }

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('merek_kaos', 'like', '%' . $search . '%')
                  ->orWhere('deskripsi', 'like', '%' . $search . '%');
            });
        }

        $produk = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $produk
        ]);
    }

    public function show($id)
    {
        $produk = Kaos::where('id_kaos', $id)
                    ->where('status', 'aktif')
                    ->first();

        if (!$produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $produk
        ]);
    }
}