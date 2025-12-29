<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\HasApiTokens;

class Karyawan extends Model
{
    use HasApiTokens;
    protected $table = 'karyawan'; // PENTING
    protected $guarded = [];
    public $timestamps = false;
}
