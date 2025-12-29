<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PesananOnline extends Model
{
    protected $table = 'pesanan_online';
    protected $primaryKey = 'id_pesanan';

    protected $fillable = [
        'id_customer',
        'status',
        'subtotal_produk',
        'wilayah_pengiriman',
        'ongkir',
        'total_bayar',
        'alamat_pengiriman',
        'nama_penerima',
        'no_telepon_penerima',
        'id_karyawan',
        'catatan_customer',
        'catatan_kasir'
    ];

    public function customer()
    {
        return $this->belongsTo(UserCustomer::class, 'id_customer', 'id_customer');
    }

    public function detailPesanan()
    {
        return $this->hasMany(DetailPesananOnline::class, 'id_pesanan', 'id_pesanan');
    }
}