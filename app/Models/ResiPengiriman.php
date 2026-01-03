<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\PesananOnline;

class ResiPengiriman extends Model
{
    use HasFactory;

    protected $table = 'resi_pengiriman';
    protected $primaryKey = 'id_resi';

    protected $fillable = [
        'id_pesanan',
        'no_resi',
        'ekspedisi',
        'tgl_kirim',
        'dikirim_oleh',
        'status_kirim',
        'tgl_terima'
    ];

    protected $casts = [
        'tgl_kirim' => 'date',
        'tgl_terima' => 'date'
    ];

    public function pesanan()
    {
        return $this->belongsTo(PesananOnline::class, 'id_pesanan', 'id_pesanan');
    }

    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class, 'dikirim_oleh', 'id_karyawan');
    }

    public function isDelivered()
    {
        return $this->status_kirim === 'terkirim';
    }

    public function isInTransit()
    {
        return $this->status_kirim === 'dalam_perjalanan';
    }
}