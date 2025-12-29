<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_customer', function (Blueprint $table) {
            // Cek dulu kolom apa saja yang sudah ada, lalu tambahkan yang belum
            if (!Schema::hasColumn('user_customer', 'nama')) {
                $table->string('nama')->after('id_customer');
            }
            
            if (!Schema::hasColumn('user_customer', 'email')) {
                $table->string('email')->unique()->after('nama');
            }
            
            if (!Schema::hasColumn('user_customer', 'password')) {
                $table->string('password')->after('email');
            }
            
            if (!Schema::hasColumn('user_customer', 'no_telepon')) {
                $table->string('no_telepon')->nullable()->after('password');
            }
            
            if (!Schema::hasColumn('user_customer', 'alamat')) {
                $table->text('alamat')->nullable()->after('no_telepon');
            }
            
            if (!Schema::hasColumn('user_customer', 'status')) {
                $table->enum('status', ['aktif', 'nonaktif'])->default('aktif')->after('alamat');
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_customer', function (Blueprint $table) {
            // Hapus kolom jika ingin rollback
            $table->dropColumn(['nama', 'email', 'password', 'no_telepon', 'alamat', 'status']);
        });
    }
};