<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\HasApiTokens;

class Admin extends Model
{
    use HasApiTokens;

    protected $table = 'admin';
    protected $primaryKey = 'id_admin';
    
    protected $fillable = [
        'username',
        'password',
        'nama_lengkap',
        'email',
        'no_telepon',
    ];
    
    protected $hidden = [
        'password',
    ];
    
    // Helper method untuk mendapatkan ID
    public function getIdAttribute()
    {
        return $this->id_admin;
    }
}