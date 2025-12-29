<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetailPesananOnline extends Model
{
    protected $table = 'detail_pesanan_online';
    protected $primaryKey = 'id_detail';

    protected $fillable = [
        'id_pesanan',
        'id_kaos',
        'qty',
        'harga_satuan',
        'subtotal',
        'laba'
    ];

    public function pesanan()
    {
        return $this->belongsTo(PesananOnline::class, 'id_pesanan', 'id_pesanan');
    }

    public function kaos()
    {
        return $this->belongsTo(Kaos::class, 'id_kaos', 'id_kaos');
    }
}