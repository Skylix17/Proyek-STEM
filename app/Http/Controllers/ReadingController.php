<?php

namespace App\Http\Controllers;

use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReadingController extends Controller
{
    /** Kolom yang dikirim ke grafik/tabel riwayat */
    private const KOLOM_RIWAYAT = ['tinggi_cm', 'persen', 'status', 'suhu_c', 'hujan', 'pompa', 'created_at'];

    /**
     * Menerima data dari ESP32. Dilindungi token alat (Authorization: Bearer ...).
     */
    public function store(Request $request): JsonResponse
    {
        $token = $request->bearerToken();
        $device = $token ? Device::where('token_hash', Device::hashToken($token))->first() : null;

        if (! $device) {
            return response()->json(['ok' => false, 'message' => 'Token tidak valid'], 401);
        }

        $data = $request->validate([
            'jarak_cm' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'tinggi_cm' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['required', 'in:AMAN,WASPADA,BAHAYA,ERROR'],
            // sensor tambahan (opsional; firmware lama tanpa field ini tetap diterima)
            'suhu_c' => ['nullable', 'numeric', 'min:-55', 'max:125'],
            'hujan' => ['nullable', 'boolean'],
            'pompa' => ['nullable', 'boolean'],
        ]);

        $suhu = $data['suhu_c'] ?? null;
        $hujan = isset($data['hujan']) ? filter_var($data['hujan'], FILTER_VALIDATE_BOOLEAN) : null;
        $pompa = isset($data['pompa']) ? filter_var($data['pompa'], FILTER_VALIDATE_BOOLEAN) : null;

        $now = now();

        // Simpan riwayat bila: status berubah, hujan/pompa berubah, atau sudah lewat interval
        $berubah = $device->last_status !== $data['status']
            || ($hujan !== null && $device->last_hujan !== $hujan)
            || ($pompa !== null && $device->last_pompa !== $pompa);

        $sudahWaktunya = $device->last_stored_at === null
            || $device->last_stored_at->lte($now->copy()->subSeconds(config('sensor.store_interval')));

        $simpan = $berubah || $sudahWaktunya;

        if ($simpan) {
            $device->readings()->create([
                'jarak_cm' => $data['jarak_cm'] ?? null,
                'tinggi_cm' => $data['tinggi_cm'] ?? null,
                'persen' => $data['persen'] ?? null,
                'status' => $data['status'],
                'suhu_c' => $suhu,
                'hujan' => $hujan,
                'pompa' => $pompa,
            ]);
        }

        $device->forceFill([
            'last_seen_at' => $now,
            'last_jarak_cm' => $data['jarak_cm'] ?? null,
            'last_tinggi_cm' => $data['tinggi_cm'] ?? null,
            'last_persen' => $data['persen'] ?? null,
            'last_status' => $data['status'],
            'last_suhu_c' => $suhu,
            'last_hujan' => $hujan,
            'last_pompa' => $pompa,
            'last_stored_at' => $simpan ? $now : $device->last_stored_at,
        ])->save();

        return response()->json(['ok' => true, 'stored' => $simpan]);
    }

    /**
     * Data terbaru semua alat untuk halaman web (publik, hanya baca).
     */
    public function latest(): JsonResponse
    {
        $devices = Device::orderBy('id')->get()->map(function (Device $d) {
            $online = $d->isOnline();

            return [
                'id' => $d->id,
                'name' => $d->name,
                'online' => $online,
                'status' => $online ? $d->last_status : 'OFFLINE',
                'jarak_cm' => $d->last_jarak_cm,
                'tinggi_cm' => $d->last_tinggi_cm,
                'persen' => $d->last_persen,
                'suhu_c' => $d->last_suhu_c,
                'hujan' => $d->last_hujan,
                'pompa' => $d->last_pompa,
                'kapasitas_cm' => $d->tinggi_cm,
                'waspada_persen' => $d->waspada_persen,
                'bahaya_persen' => $d->bahaya_persen,
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                'last_seen_text' => $d->last_seen_at?->diffForHumans(),
            ];
        });

        return response()->json(['devices' => $devices, 'server_time' => now()->toIso8601String()]);
    }

    /**
     * Riwayat satu alat: titik grafik (maks ~300) dan 20 kejadian terbaru.
     * GET /api/history?device=1&hours=6
     */
    public function history(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device' => ['required', 'integer', 'exists:devices,id'],
            'hours' => ['nullable', 'integer', 'min:1', 'max:72'],
        ]);

        $hours = (int) ($data['hours'] ?? 6);
        $device = Device::findOrFail($data['device']);
        $until = now();
        $since = $until->copy()->subHours($hours);

        // Ambil yang terbaru dulu (batas 10.000 baris), lalu balik urutannya
        $rows = $device->readings()
            ->where('created_at', '>=', $since)
            ->orderByDesc('created_at')
            ->limit(10000)
            ->get(self::KOLOM_RIWAYAT)
            ->reverse()
            ->values();

        // Kurangi jumlah titik agar grafik ringan
        $n = $rows->count();
        $step = max(1, (int) ceil($n / 300));

        $points = $rows
            ->filter(fn ($r, $i) => $i % $step === 0 || $i === $n - 1)
            ->values()
            ->map(fn ($r) => $this->bentukBaris($r));

        $recent = $device->readings()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get(self::KOLOM_RIWAYAT)
            ->map(fn ($r) => $this->bentukBaris($r));

        return response()->json([
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
                'kapasitas_cm' => $device->tinggi_cm,
                'waspada_persen' => $device->waspada_persen,
                'bahaya_persen' => $device->bahaya_persen,
            ],
            'since' => $since->toIso8601String(),
            'until' => $until->toIso8601String(),
            // Jeda antar titik di atas ini dianggap alat mati (garis grafik diputus)
            'gap_seconds' => max(120, $step * (int) config('sensor.store_interval') * 3),
            'points' => $points,
            'recent' => $recent,
        ]);
    }

    private function bentukBaris($r): array
    {
        return [
            't' => $r->created_at->toIso8601String(),
            'tinggi_cm' => $r->tinggi_cm,
            'persen' => $r->persen,
            'status' => $r->status,
            'suhu_c' => $r->suhu_c,
            'hujan' => $r->hujan,
            'pompa' => $r->pompa,
        ];
    }
}
