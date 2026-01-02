<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $tables = [
            'penjualan_offline' => ['created_at', 'updated_at'],
            'detail_penjualan_offline' => ['created_at', 'updated_at'],
            'detail_pesanan_online' => ['created_at', 'updated_at'],
            'stok' => ['created_at'],
            'resi_pengiriman' => ['created_at', 'updated_at'],
            'verifikasi_pembayaran' => ['created_at', 'updated_at'],
            'chat_customers' => ['created_at', 'updated_at'],
            'notifikasi' => ['created_at', 'updated_at'],
            'laporan_keuangan' => ['created_at', 'updated_at']
        ];
        
        foreach ($tables as $table => $columns) {
            if (Schema::hasTable($table)) {
                Schema::table($table, function (Blueprint $tableSchema) use ($columns) {
                    foreach ($columns as $column) {
                        if (!Schema::hasColumn($tableSchema->getTable(), $column)) {
                            if ($column === 'created_at') {
                                $tableSchema->timestamp($column)->nullable()->useCurrent();
                            } elseif ($column === 'updated_at') {
                                $tableSchema->timestamp($column)->nullable()->useCurrentOnUpdate();
                            }
                        }
                    }
                });
            }
        }
    }
    
    public function down()
    {
        // Optional: remove columns if needed
    }
};