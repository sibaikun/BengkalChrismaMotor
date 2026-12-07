<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bayar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nota_id')->constrained()->cascadeOnDelete();
            $table->string('kode')->unique();   // dipakai sebagai order_id di Midtrans
            $table->enum('metode', ['cash', 'transfer']);
            $table->enum('status', ['menunggu', 'lunas', 'gagal', 'kedaluwarsa'])->default('menunggu');
            $table->unsignedBigInteger('jumlah');
            $table->string('snap_token')->nullable();
            $table->timestamp('dibayar_pada')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bayars');
    }
};
