<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PesananOnline;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PesananOnlineController extends Controller
{
    /**
     * =========================
     * CUSTOMER SECTION
     * =========================
     */

    // Customer membuat pesanan
    public function store(Request $request)
    {
        $request->validate([
            'subtotal_produk' => 'required|numeric|min:0'
        ]);

        $pesanan = PesananOnline::create([
            'id_customer'     => Auth::id(),
            'subtotal_produk' => $request->subtotal_produk,
            'status'          => 'pending_payment'
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil dibuat',
            'data'    => $pesanan
        ], 201);
    }

    // List pesanan milik customer
    public function index()
    {
        $pesanan = PesananOnline::where('id_customer', Auth::id())
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $pesanan
        ]);
    }

    // Detail pesanan customer
    public function show($id)
    {
        $pesanan = PesananOnline::where('id_customer', Auth::id())
            ->where('id', $id)
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data'    => $pesanan
        ]);
    }

    /**
     * =========================
     * KASIR / ADMIN SECTION
     * =========================
     */

    // List pesanan yang menunggu verifikasi kasir
    public function listVerification()
    {
        $pesanan = PesananOnline::where('status', 'waiting_verification')
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $pesanan
        ]);
    }

    // Kasir ACC / verifikasi pesanan
    public function verify($id)
{
    try {
        $pesanan = PesananOnline::findOrFail($id);

        if ($pesanan->status !== 'waiting_verification') {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak dalam status menunggu verifikasi'
            ], 400);
        }

        DB::transaction(function () use ($pesanan) {

            $details = DB::table('detail_pesanan_online')
                ->where('id_pesanan_online', $pesanan->id)
                ->get();

            foreach ($details as $item) {

                $stok = DB::table('stok')
                    ->where('id_kaos', $item->id_kaos)
                    ->lockForUpdate()
                    ->first();

                if (!$stok || $stok->qty_tersedia < $item->qty) {
                    throw new \Exception('Stok tidak mencukupi');
                }

                DB::table('stok')
                    ->where('id_kaos', $item->id_kaos)
                    ->update([
                        'qty_tersedia' => $stok->qty_tersedia - $item->qty
                    ]);
            }

            $pesanan->status = 'verified';
            $pesanan->verified_at = now();
            $pesanan->verified_by = Auth::id();
            $pesanan->save();

            DB::table('log_aktivitas')->insert([
                'user_id'    => Auth::id(),
                'aktivitas'  => 'Verifikasi pesanan online ID ' . $pesanan->id,
                'created_at' => now()
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil diverifikasi dan stok diperbarui'
        ]);

    } catch (\Exception $e) {

        return response()->json([
            'success' => false,
            'message' => $e->getMessage()
        ], 400);
    }
}

    // Kasir menolak pesanan
    public function reject($id)
    {
        $pesanan = PesananOnline::findOrFail($id);

        if ($pesanan->status !== 'waiting_verification') {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak dapat ditolak'
            ], 400);
        }

        $pesanan->status = 'rejected';
        $pesanan->rejected_at = now();
        $pesanan->rejected_by = Auth::id();
        $pesanan->save();

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil ditolak'
        ]);
    }
}
