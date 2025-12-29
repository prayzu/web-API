<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DetailPesananOnline extends Model
{
    use HasFactory;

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

    protected $casts = [
        'harga_satuan' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'laba' => 'decimal:2'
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