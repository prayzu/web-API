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

    // Relationship with Stok
    public function stok()
    {
        return $this->hasOne(Stok::class, 'id_kaos', 'id_kaos');
    }

    // Relationship with DetailPenjualanOffline
    public function detailPenjualanOffline()
    {
        return $this->hasMany(DetailPenjualanOffline::class, 'id_kaos', 'id_kaos');
    }

    // Relationship with DetailPesananOnline
    public function detailPesananOnline()
    {
        return $this->hasMany(DetailPesananOnline::class, 'id_kaos', 'id_kaos');
    }

    // Accessor for foto URL
    public function getFotoUrlAttribute()
    {
        if ($this->foto_kaos) {
            return asset('storage/' . $this->foto_kaos);
        }
        return null;
    }

    // Accessor for laba per item
    public function getLabaPerItemAttribute()
    {
        return $this->harga_jual - $this->harga_pokok;
    }

    // Accessor for margin percentage
    public function getMarginPersentaseAttribute()
    {
        if ($this->harga_pokok == 0) {
            return 0;
        }
        return ($this->laba_per_item / $this->harga_pokok) * 100;
    }

    // Scope for active products
    public function scopeActive($query)
    {
        return $query->where('status', 'aktif');
    }

    // Scope for inactive products
    public function scopeInactive($query)
    {
        return $query->where('status', 'nonaktif');
    }

    // Scope for search
    public function scopeSearch($query, $keyword)
    {
        return $query->where(function($q) use ($keyword) {
            $q->where('merek_kaos', 'like', "%$keyword%")
              ->orWhere('id_kaos', 'like', "%$keyword%")
              ->orWhere('warna_kaos', 'like', "%$keyword%")
              ->orWhere('size', 'like', "%$keyword%")
              ->orWhere('type_kaos', 'like', "%$keyword%");
        });
    }
}