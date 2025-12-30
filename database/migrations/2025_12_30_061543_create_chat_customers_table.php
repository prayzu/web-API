<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cek dulu apakah tabel sudah ada (prevent duplicate)
        if (!Schema::hasTable('chat_customers')) {
            Schema::create('chat_customers', function (Blueprint $table) {
                $table->id('id_chat');
                $table->integer('id_customer')->nullable(); // Sesuai dengan tipe di user_customer
                $table->string('id_karyawan', 20)->nullable(); // varchar(20) sesuai karyawan
                $table->string('nama_pengirim', 100);
                $table->string('email_pengirim', 100);
                $table->string('telepon_pengirim', 20)->nullable();
                $table->string('subject', 200);
                $table->text('pesan');
                $table->enum('tipe', ['incoming', 'outgoing']);
                $table->enum('status', ['unread', 'read', 'pending', 'responded', 'closed'])->default('unread');
                $table->string('dibaca_oleh', 20)->nullable();
                $table->timestamp('dibaca_pada')->nullable();
                $table->timestamps();
                
                // Foreign keys - SESUAIKAN DENGAN DATABASE ANDA
                $table->foreign('id_customer')->references('id_customer')->on('user_customer')->onDelete('cascade');
                $table->foreign('id_karyawan')->references('id_karyawan')->on('karyawan')->onDelete('set null');
                $table->foreign('dibaca_oleh')->references('id_karyawan')->on('karyawan')->onDelete('set null');
                
                // Indexes
                $table->index('id_customer');
                $table->index('status');
                $table->index('tipe');
                $table->index('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_customers');
    }
};