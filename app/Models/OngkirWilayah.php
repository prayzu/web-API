<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OngkirWilayah extends Model
{
    use HasFactory;

    protected $table = 'ongkir_wilayah';
    protected $primaryKey = 'id_ongkir';

    protected $fillable = [
        'nama_wilayah',
        'tarif_per_kg',
        'status'
    ];

    protected $casts = [
        'tarif_per_kg' => 'decimal:2',
        'updated_at' => 'datetime'
    ];

    public function pesanan()
    {
        return $this->hasMany(PesananOnline::class, 'wilayah_pengiriman', 'nama_wilayah');
    }

    public function isActive()
    {
        return $this->status === 'aktif';
    }

    public function calculateOngkir($beratKg)
    {
        return $this->tarif_per_kg * $beratKg;
    }
}