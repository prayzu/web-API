<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LogAktivitas extends Model
{
    use HasFactory;

    protected $table = 'log_aktivitas';
    protected $primaryKey = 'id_log';
    
    // TAMBAHKAN INI: Nonaktifkan timestamps default
    public $timestamps = false;
    
    // TAMBAHKAN INI: Kolom timestamp custom
    const CREATED_AT = 'timestamp';
    const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'user_type',
        'aktivitas',
        'modul',
        'detail',
        'ip_address'
        // JANGAN tambahkan 'timestamp' di sini
    ];

    protected $casts = [
        'timestamp' => 'datetime'
    ];

    public function user()
    {
        if ($this->user_type === 'admin') {
            return $this->belongsTo(Admin::class, 'user_id', 'id_admin');
        } else {
            return $this->belongsTo(Karyawan::class, 'user_id', 'id_karyawan');
        }
    }
}