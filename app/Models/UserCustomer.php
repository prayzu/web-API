<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class UserCustomer extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'user_customer';
    protected $primaryKey = 'id_customer';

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
        'status'
    ];

    protected $hidden = [
        'password'
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
    ];
}