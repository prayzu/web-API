<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VerifikasiPembayaran extends Model
{
    use HasFactory;

    protected $table = 'verifikasi_pembayaran';
    protected $primaryKey = 'id_verifikasi';

    protected $fillable = [
        'id_pesanan',
        'bukti_transfer',
        'status_verifikasi',
        'verified_by',
        'alasan_reject'
    ];

    protected $casts = [
        'upload_at' => 'datetime',
        'verified_at' => 'datetime'
    ];

    public function pesanan()
    {
        return $this->belongsTo(PesananOnline::class, 'id_pesanan', 'id_pesanan');
    }

    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class, 'verified_by', 'id_karyawan');
    }

    public function isPending()
    {
        return $this->status_verifikasi === 'pending';
    }

    public function isApproved()
    {
        return $this->status_verifikasi === 'approved';
    }

    public function isRejected()
    {
        return $this->status_verifikasi === 'rejected';
    }
}