<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Karyawan extends Authenticatable
{
    use HasFactory, HasApiTokens;

    protected $table = 'karyawan';
    protected $primaryKey = 'id_karyawan';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id_karyawan',
        'id_admin',
        'nama',
        'alamat',
        'no_telepon',
        'nik',
        'foto_karyawan',
        'username',
        'password',
        'role',
        'status',
        'last_login'
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'last_login' => 'datetime',
        'id_karyawan' => 'string',
    ];

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'id_admin', 'id_admin');
    }

    public function penjualanOffline()
    {
        return $this->hasMany(PenjualanOffline::class, 'id_karyawan', 'id_karyawan');
    }

    public function isAdmin()
    {
        return $this->role === 'admin';
    }

    public function isKasir()
    {
        return $this->role === 'kasir';
    }

    public function isCS()
    {
        return $this->role === 'cs';
    }

    public function isActive()
    {
        return $this->status === 'aktif';
    }
}