<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Menambah suhu (DS18B20), sensor hujan, dan status pompa.
// Nama file sengaja bertanggal 2026_11_22 supaya dijalankan SETELAH migrasi devices & readings.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->float('last_suhu_c')->nullable();
            $table->boolean('last_hujan')->nullable();
            $table->boolean('last_pompa')->nullable();
        });

        Schema::table('readings', function (Blueprint $table) {
            $table->float('suhu_c')->nullable();
            $table->boolean('hujan')->nullable();
            $table->boolean('pompa')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn(['last_suhu_c', 'last_hujan', 'last_pompa']);
        });

        Schema::table('readings', function (Blueprint $table) {
            $table->dropColumn(['suhu_c', 'hujan', 'pompa']);
        });
    }
};
