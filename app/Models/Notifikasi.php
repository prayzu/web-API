<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notifikasi extends Model
{
    use HasFactory;

    protected $table = 'notifikasi';
    protected $primaryKey = 'id_notifikasi';

    protected $fillable = [
        'id_customer',
        'id_pesanan',
        'tipe',
        'judul',
        'pesan',
        'status_baca',
        'read_at'
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'read_at' => 'datetime'
    ];

    public function customer()
    {
        return $this->belongsTo(UserCustomer::class, 'id_customer', 'id_customer');
    }

    public function pesanan()
    {
        return $this->belongsTo(PesananOnline::class, 'id_pesanan', 'id_pesanan');
    }

    public function isRead()
    {
        return $this->status_baca === 'read';
    }

    public function isUnread()
    {
        return $this->status_baca === 'unread';
    }

    public function markAsRead()
    {
        $this->update([
            'status_baca' => 'read',
            'read_at' => now()
        ]);
    }
}