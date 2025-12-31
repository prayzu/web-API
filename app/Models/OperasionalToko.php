<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OperasionalToko extends Model
{
    use HasFactory;

    protected $table = 'operasional_toko';
    protected $primaryKey = 'id_operasional';

    protected $fillable = [
        'tipe_toko',
        'jam_buka',
        'jam_tutup',
        'hari_libur',
        'status',
        'updated_by'
    ];

    protected $casts = [
        'jam_buka' => 'datetime:H:i',
        'jam_tutup' => 'datetime:H:i',
        'updated_at' => 'datetime'
    ];

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'updated_by', 'id_admin');
    }

    public function isOpen()
    {
        return $this->status === 'buka';
    }

    public function isClosed()
    {
        return $this->status === 'tutup';
    }

    public function isOpenNow()
    {
        if (!$this->isOpen()) {
            return false;
        }

        $now = now();
        $jamBuka = \Carbon\Carbon::parse($this->jam_buka);
        $jamTutup = \Carbon\Carbon::parse($this->jam_tutup);
        
        // Handle kasus buka sampai lewat tengah malam
        if ($jamTutup < $jamBuka) {
            $jamTutup->addDay();
            if ($now < $jamBuka) {
                $now->addDay();
            }
        }
        
        return $now >= $jamBuka && $now <= $jamTutup;
    }

    public function isHariLibur()
    {
        $hariSekarang = now()->englishDayOfWeek;
        $hariLibur = explode(',', $this->hari_libur);
        
        return in_array(strtolower($hariSekarang), array_map('strtolower', $hariLibur));
    }


    
}
