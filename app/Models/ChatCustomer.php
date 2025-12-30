<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChatCustomer extends Model
{
    use HasFactory;

    protected $table = 'chat_customers';
    protected $primaryKey = 'id_chat';
    
    // Non-incrementing karena id_chat adalah int biasa
    public $incrementing = true;
    protected $keyType = 'int';
    
    protected $fillable = [
        'id_customer',
        'id_karyawan',
        'nama_pengirim',
        'email_pengirim',
        'telepon_pengirim',
        'subject',
        'pesan',
        'tipe',
        'status',
        'dibaca_oleh',
        'dibaca_pada'
    ];
    
    protected $casts = [
        'dibaca_pada' => 'datetime'
    ];
    
    // Relationships
    public function customer()
    {
        return $this->belongsTo(UserCustomer::class, 'id_customer', 'id_customer');
    }
    
    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class, 'id_karyawan', 'id_karyawan');
    }
    
    public function reader()
    {
        return $this->belongsTo(Karyawan::class, 'dibaca_oleh', 'id_karyawan');
    }
}