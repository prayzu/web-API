<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kaos extends Model
{
    protected $table = 'kaos';
    protected $primaryKey = 'id_kaos';

    protected $fillable = [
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
}