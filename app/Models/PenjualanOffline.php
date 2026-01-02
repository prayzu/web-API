<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PenjualanOffline extends Model
{
    use HasFactory;

    protected $table = 'penjualan_offline';
    protected $primaryKey = 'id_transaksi';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'id_transaksi',
        'id_karyawan',
        'total_harga',
        'metode_bayar',
        'bayar',
        'kembalian',
        'catatan'
    ];

    protected $casts = [
        'total_harga' => 'decimal:2',
        'bayar' => 'decimal:2',
        'kembalian' => 'decimal:2',
        'tgl_transaksi' => 'datetime'
    ];

    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class, 'id_karyawan', 'id_karyawan');
    }

    public function detail()
    {
        return $this->hasMany(DetailPenjualanOffline::class, 'id_transaksi', 'id_transaksi');
    }

    public function getTotalLabaAttribute()
    {
        return $this->detail->sum('laba');
    }
    // Di PenjualanOffline.php  
public function scopeToday($query)
{
    return $query->whereDate('tgl_transaksi', today());
}

public function scopeByKasir($query, $kasirId)
{
    return $query->where('id_karyawan', $kasirId);
}
}