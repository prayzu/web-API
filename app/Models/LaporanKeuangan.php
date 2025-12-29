<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LaporanKeuangan extends Model
{
    use HasFactory;

    protected $table = 'laporan_keuangan';
    protected $primaryKey = 'id_laporan';

    protected $fillable = [
        'tanggal',
        'tipe_transaksi',
        'ref_transaksi',
        'total_penjualan',
        'total_laba',
        'total_rugi',
        'jumlah_transaksi'
    ];

    protected $casts = [
        'tanggal' => 'date',
        'total_penjualan' => 'decimal:2',
        'total_laba' => 'decimal:2',
        'total_rugi' => 'decimal:2',
        'created_at' => 'datetime'
    ];

    public function isOffline()
    {
        return $this->tipe_transaksi === 'offline';
    }

    public function isOnline()
    {
        return $this->tipe_transaksi === 'online';
    }
}