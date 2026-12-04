<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->char('token_hash', 64)->unique(); // sha256 dari token
            $table->float('tinggi_cm')->default(10);
            $table->unsignedTinyInteger('waspada_persen')->default(54);
            $table->unsignedTinyInteger('bahaya_persen')->default(74);

            // Data terakhir (untuk halaman web)
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_stored_at')->nullable();
            $table->float('last_jarak_cm')->nullable();
            $table->float('last_tinggi_cm')->nullable();
            $table->float('last_persen')->nullable();
            $table->string('last_status', 10)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
