<?php

return [
    // Alat dianggap OFFLINE bila tidak mengirim data lebih dari X detik
    'offline_after' => (int) env('SENSOR_OFFLINE_AFTER', 30),

    // Riwayat disimpan paling cepat tiap X detik (atau langsung bila status berubah)
    'store_interval' => (int) env('SENSOR_STORE_INTERVAL', 30),

    // Riwayat lebih lama dari X hari dihapus otomatis
    'retention_days' => (int) env('SENSOR_RETENTION_DAYS', 30),
];
