<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Kaos extends Model
{
    use HasFactory;

    protected $table = 'kaos';
    protected $primaryKey = 'id_kaos';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id_kaos',
        'merek_kaos',
        'type_kaos',
        'warna_kaos',
        'size',
        'harga_jual',
        'harga_pokok',
        'foto_kaos',
        'deskripsi',
        'status'
    ];

    protected $casts = [
        'harga_jual' => 'decimal:2',
        'harga_pokok' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    public function stok()
    {
        return $this->hasOne(Stok::class, 'id_kaos', 'id_kaos');
    }

    public function detailPenjualanOffline()
    {
        return $this->hasMany(DetailPenjualanOffline::class, 'id_kaos', 'id_kaos');
    }

    public function detailPesananOnline()
    {
        return $this->hasMany(DetailPesananOnline::class, 'id_kaos', 'id_kaos');
    }

    public function getLabaAttribute()
    {
        return $this->harga_jual - $this->harga_pokok;
    }
}