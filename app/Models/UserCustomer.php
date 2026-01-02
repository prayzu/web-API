<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class UserCustomer extends Authenticatable
{
    use HasFactory, HasApiTokens;

    protected $table = 'user_customer';
    protected $primaryKey = 'id_customer';

public $timestamps = false; 
    
    protected $fillable = [
        'nama',
        'username',
        'password',
        'nama_lengkap',
        'email',
        'no_telepon',
        'alamat',
        'alamat_lengkap',
        'kota',
        'provinsi',
        'status',
        'last_login'
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'registered_at' => 'datetime',
        'last_login' => 'datetime'
    ];

    public function pesananOnline()
    {
        return $this->hasMany(PesananOnline::class, 'id_customer', 'id_customer');
    }

    public function notifikasi()
    {
        return $this->hasMany(Notifikasi::class, 'id_customer', 'id_customer');
    }

    public function isActive()
    {
        return $this->status === 'aktif';
    }
}