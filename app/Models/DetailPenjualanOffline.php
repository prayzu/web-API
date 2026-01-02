<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DetailPenjualanOffline extends Model
{
    use HasFactory;

    protected $table = 'detail_penjualan_offline';
    protected $primaryKey = 'id_detail';
    public $timestamps = true;
    protected $fillable = [
        'id_transaksi',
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

    public function transaksi()
    {
        return $this->belongsTo(PenjualanOffline::class, 'id_transaksi', 'id_transaksi');
    }

    public function kaos()
    {
        return $this->belongsTo(Kaos::class, 'id_kaos', 'id_kaos');
    }
}