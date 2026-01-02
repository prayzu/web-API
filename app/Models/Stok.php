<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Stok extends Model
{
    use HasFactory;

    protected $table = 'stok';
    protected $primaryKey = 'id_stok';
    public $timestamps = true;
    protected $fillable = [
        'id_kaos',
        'qty_tersedia',
        'qty_hold',
        'min_stok'
    ];

    protected $casts = [
        'qty_tersedia' => 'integer',
        'qty_hold' => 'integer',
        'min_stok' => 'integer',
        'last_update' => 'datetime'
    ];

    public function kaos()
    {
        return $this->belongsTo(Kaos::class, 'id_kaos', 'id_kaos');
    }

    public function getQtyAvailableAttribute()
    {
        return $this->qty_tersedia - $this->qty_hold;
    }

    public function isLowStock()
    {
        return $this->qty_tersedia <= $this->min_stok;
    }
}