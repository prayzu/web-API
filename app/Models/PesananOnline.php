<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PesananOnline extends Model
{
    use HasFactory;

    protected $table = 'pesanan_online';
    protected $primaryKey = 'id_pesanan';

    public $incrementing = false;     // PK string
    protected $keyType = 'string';
    public $timestamps = false;       // 🔥 WAJIB

    protected $fillable = [
        'id_pesanan',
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
        'verified_at',
        'catatan_customer',
        'catatan_kasir'
    ];

    protected $casts = [
        'subtotal_produk' => 'decimal:2',
        'ongkir' => 'decimal:2',
        'total_bayar' => 'decimal:2',
        'tgl_pesanan' => 'datetime',
        'verified_at' => 'datetime'
    ];

    /* ================= RELATIONS ================= */

    public function customer()
    {
        return $this->belongsTo(UserCustomer::class, 'id_customer', 'id_customer');
    }

    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class, 'id_karyawan', 'id_karyawan');
    }

    public function detail()
    {
        return $this->hasMany(DetailPesananOnline::class, 'id_pesanan', 'id_pesanan');
    }

    public function verifikasi()
    {
        return $this->hasOne(VerifikasiPembayaran::class, 'id_pesanan', 'id_pesanan');
    }

    public function resiPengiriman()
    {
        return $this->hasOne(ResiPengiriman::class, 'id_pesanan', 'id_pesanan');
    }

    public function notifikasi()
    {
        return $this->hasMany(Notifikasi::class, 'id_pesanan', 'id_pesanan');
    }

    /* ================= SCOPES ================= */

    public function scopePendingVerification($query)
    {
        return $query->where('status', 'waiting_verification');
    }

    public function scopeByCustomer($query, $customerId)
    {
        return $query->where('id_customer', $customerId);
    }
}



