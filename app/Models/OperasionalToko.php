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
        $today = strtolower($now->englishDayOfWeek);

        // Cek hari libur
        if ($this->hari_libur && in_array($today, explode(',', strtolower($this->hari_libur)))) {
            return false;
        }

        // Cek jam operasional
        $jamBuka = \Carbon\Carbon::parse($this->jam_buka);
        $jamTutup = \Carbon\Carbon::parse($this->jam_tutup);

        return $now->between($jamBuka, $jamTutup);
    }
}