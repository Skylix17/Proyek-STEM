<?php

use App\Models\Reading;
use Illuminate\Support\Facades\Schedule;

// Hapus riwayat lama tiap hari (butuh cron `schedule:run` di server)
Schedule::call(function () {
    Reading::where('created_at', '<', now()->subDays(config('sensor.retention_days')))->delete();
})->daily()->name('hapus-riwayat-lama');
