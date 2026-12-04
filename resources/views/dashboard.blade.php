<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pantau Ketinggian Air</title>
    <meta name="color-scheme" content="light dark">
    <script>
        // Terapkan tema sebelum halaman digambar agar tidak berkedip.
        // Urutan: pilihan tersimpan -> pengaturan sistem (HP/laptop).
        (function () {
            var gelap = false;
            try { gelap = matchMedia('(prefers-color-scheme: dark)').matches; } catch (e) {}
            try { var t = localStorage.getItem('tema'); if (t) gelap = (t === 'gelap'); } catch (e) {}
            document.documentElement.classList.toggle('dark', gelap);
        })();
    </script>
    <style>.dark { color-scheme: dark; }</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
    <main class="mx-auto max-w-3xl px-4 py-8">
        <header class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-semibold">Pantau Ketinggian Air</h1>
            <div class="flex items-center gap-3">
                <span id="koneksi" class="text-xs text-slate-500 dark:text-slate-400">Memuat…</span>
                <button id="tema" type="button" class="whitespace-nowrap rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200"></button>
            </div>
        </header>

        <div id="daftar" class="grid gap-4 sm:grid-cols-2"></div>
        <p id="kosong" class="hidden text-center text-slate-500 dark:text-slate-400">Belum ada alat terdaftar.</p>

        <!-- ================= RIWAYAT ================= -->
        <section id="panel-riwayat" class="mt-8 hidden rounded-2xl bg-white p-5 shadow-sm dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-medium">Riwayat</h2>
                <div class="flex gap-2">
                    <select id="pilih-alat" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100"></select>
                    <select id="pilih-rentang" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100">
                        <option value="1">1 jam</option>
                        <option value="6" selected>6 jam</option>
                        <option value="24">24 jam</option>
                        <option value="72">3 hari</option>
                    </select>
                </div>
            </div>

            <p id="riwayat-error" class="mt-3 hidden rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300"></p>

            <h3 class="mt-4 text-sm font-medium text-slate-600 dark:text-slate-300">Ketinggian air</h3>
            <div id="grafik" class="mt-1"></div>
            <p id="grafik-kosong" class="mt-2 hidden text-center text-sm text-slate-500 dark:text-slate-400">Belum ada data pada rentang ini.</p>
            <p class="mt-1 text-xs text-slate-400">
                <span class="inline-block h-2 w-3 rounded-sm bg-sky-200 align-middle dark:bg-sky-800"></span> Area biru muda = pompa menyala.
                Garis putus-putus kuning = batas waspada, merah = batas bahaya.
            </p>

            <h3 class="mt-6 text-sm font-medium text-slate-600 dark:text-slate-300">Suhu</h3>
            <div id="grafik-suhu" class="mt-1"></div>
            <p id="suhu-kosong" class="mt-2 hidden text-center text-sm text-slate-500 dark:text-slate-400">Belum ada data suhu pada rentang ini.</p>

            <h3 class="mt-6 text-sm font-medium text-slate-600 dark:text-slate-300">20 catatan terbaru</h3>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full min-w-[30rem] text-left text-sm">
                    <thead class="text-xs text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="py-1 pr-3 font-medium">Waktu</th>
                            <th class="py-1 pr-3 font-medium">Air</th>
                            <th class="py-1 pr-3 font-medium">Suhu</th>
                            <th class="py-1 pr-3 font-medium">Hujan</th>
                            <th class="py-1 pr-3 font-medium">Pompa</th>
                            <th class="py-1 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody id="tabel" class="divide-y divide-slate-100 dark:divide-slate-800 whitespace-nowrap"></tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-slate-400">Riwayat dicatat tiap 30 detik atau saat status, hujan, atau pompa berubah.</p>
        </section>
    </main>

    <script>
        // Kelas Tailwind ditulis lengkap agar terdeteksi saat build.
        const WARNA = {
            AMAN:    { badge: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300', bar: 'bg-emerald-500', teks: 'Aman' },
            WASPADA: { badge: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',     bar: 'bg-amber-500',   teks: 'Waspada' },
            BAHAYA:  { badge: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',         bar: 'bg-red-500',     teks: 'Bahaya' },
            ERROR:   { badge: 'bg-purple-100 text-purple-800 dark:bg-purple-900/40 dark:text-purple-300',   bar: 'bg-purple-400',  teks: 'Sensor error' },
            OFFLINE: { badge: 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200',     bar: 'bg-slate-400',   teks: 'Offline' },
        };

        function el(tag, kelas, teks) {
            const e = document.createElement(tag);
            if (kelas) e.className = kelas;
            if (teks !== undefined) e.textContent = teks;
            return e;
        }

        function fmt(n, digit = 1) {
            return n === null || n === undefined ? '–' : Number(n).toFixed(digit);
        }

        const kosong = v => v === null || v === undefined;
        const teksHujan = v => kosong(v) ? '–' : (v ? 'Hujan' : 'Kering');
        const teksPompa = v => kosong(v) ? '–' : (v ? 'ON' : 'OFF');
        const teksSuhu = v => kosong(v) ? '–' : fmt(v) + ' °C';

        // ---------- Kartu status ----------
        function tile(label, nilai, kelas) {
            const t = el('div', 'rounded-xl px-2 py-2 ' + kelas);
            t.append(el('div', 'text-[11px] text-slate-500 dark:text-slate-400', label), el('div', 'text-sm font-semibold tabular-nums', nilai));
            return t;
        }

        function kartu(d) {
            const w = WARNA[d.status] || WARNA.OFFLINE;
            const persen = d.persen ?? 0;

            const card = el('section', 'rounded-2xl bg-white p-5 shadow-sm dark:bg-slate-900');

            const atas = el('div', 'flex items-start justify-between gap-2');
            atas.append(el('h2', 'font-medium', d.name), el('span', 'rounded-full px-3 py-1 text-xs font-semibold ' + w.badge, w.teks));
            card.append(atas);

            const angka = el('div', 'mt-4 flex items-end gap-2');
            angka.append(el('span', 'text-5xl font-bold tabular-nums', fmt(d.tinggi_cm)), el('span', 'pb-1 text-slate-500 dark:text-slate-400', 'cm'));
            card.append(angka);

            const track = el('div', 'relative mt-4 h-4 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700');
            const isi = el('div', 'h-full rounded-full transition-all duration-500 ' + w.bar);
            isi.style.width = Math.max(0, Math.min(100, persen)) + '%';
            track.append(isi);
            card.append(track);

            const info = el('div', 'mt-2 flex justify-between text-xs text-slate-500 dark:text-slate-400');
            info.append(
                el('span', null, fmt(d.persen, 0) + '% dari ' + fmt(d.kapasitas_cm, 0) + ' cm'),
                el('span', null, 'Jarak sensor ' + fmt(d.jarak_cm) + ' cm')
            );
            card.append(info);

            // Sensor tambahan: suhu, hujan, pompa
            const tiles = el('div', 'mt-4 grid grid-cols-3 gap-2 text-center');
            tiles.append(
                tile('Suhu', teksSuhu(d.suhu_c), 'bg-slate-50 text-slate-700 dark:bg-slate-800 dark:text-slate-200'),
                tile('Hujan', teksHujan(d.hujan), d.hujan ? 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200' : 'bg-slate-50 text-slate-700 dark:bg-slate-800 dark:text-slate-200'),
                tile('Pompa', teksPompa(d.pompa), d.pompa ? 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200' : 'bg-slate-50 text-slate-700 dark:bg-slate-800 dark:text-slate-200')
            );
            card.append(tiles);

            card.append(el('p', 'mt-3 text-xs text-slate-400',
                d.last_seen_text ? 'Data terakhir ' + d.last_seen_text : 'Belum pernah mengirim data'));
            return card;
        }

        // ---------- Pilihan alat untuk riwayat ----------
        let tandaAlat = '';
        function isiPilihanAlat(devices) {
            const pilih = document.getElementById('pilih-alat');
            const tanda = devices.map(d => d.id + ':' + d.name).join('|');
            if (tanda === tandaAlat) return;
            tandaAlat = tanda;

            const dipilih = pilih.value;
            pilih.replaceChildren(...devices.map(d => {
                const o = el('option', null, d.name);
                o.value = d.id;
                return o;
            }));
            if (dipilih && devices.some(d => String(d.id) === dipilih)) pilih.value = dipilih;
            document.getElementById('panel-riwayat').classList.toggle('hidden', devices.length === 0);
            muatRiwayat();
        }

        async function muat() {
            const status = document.getElementById('koneksi');
            try {
                const res = await fetch('/api/latest', { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!res.ok) throw new Error(res.status);
                const { devices } = await res.json();

                document.getElementById('daftar').replaceChildren(...devices.map(kartu));
                document.getElementById('kosong').classList.toggle('hidden', devices.length > 0);
                isiPilihanAlat(devices);

                status.textContent = 'Diperbarui ' + new Date().toLocaleTimeString('id-ID');
                status.className = 'text-xs text-slate-500 dark:text-slate-400';
            } catch (e) {
                status.textContent = 'Koneksi ke server terputus, mencoba lagi…';
                status.className = 'text-xs text-red-600 dark:text-red-400';
            }
        }

        // ---------- Grafik (SVG tanpa library) ----------
        const NS = 'http://www.w3.org/2000/svg';
        function svgEl(tag, attrs) {
            const e = document.createElementNS(NS, tag);
            for (const k in attrs) e.setAttribute(k, attrs[k]);
            return e;
        }

        // o = { kunci, min, max, desimal, satuan, kelasGaris, kelasTitik, batas:[{nilai,kelas}], areaPompa }
        function gambarGrafik(h, o) {
            const W = 640, H = 230, L = 46, R = 14, T = 20, B = 32;
            const t0 = new Date(h.since).getTime();
            const t1 = new Date(h.until).getTime();
            const x = t => L + ((t - t0) / (t1 - t0)) * (W - L - R);
            const y = v => T + (1 - (Math.max(o.min, Math.min(o.max, v)) - o.min) / (o.max - o.min)) * (H - T - B);
            const batasPutus = (h.gap_seconds || 120) * 1000;

            const svg = svgEl('svg', { viewBox: `0 0 ${W} ${H}`, class: 'w-full h-auto', role: 'img' });

            // garis bantu + label sumbu Y
            [0, 0.25, 0.5, 0.75, 1].forEach(f => {
                const nilai = o.min + (o.max - o.min) * f;
                const yy = y(nilai);
                svg.append(svgEl('line', { x1: L, x2: W - R, y1: yy, y2: yy, class: 'stroke-slate-200 dark:stroke-slate-700', 'stroke-width': 1 }));
                const t = svgEl('text', { x: L - 6, y: yy + 3, 'text-anchor': 'end', class: 'fill-slate-400', 'font-size': 13 });
                t.textContent = nilai.toFixed(o.desimal);
                svg.append(t);
            });

            // area saat pompa menyala (hanya grafik air)
            if (o.areaPompa) {
                h.points.forEach((p, i) => {
                    if (!p.pompa) return;
                    const a = new Date(p.t).getTime();
                    const berikut = h.points[i + 1] ? new Date(h.points[i + 1].t).getTime() : Math.min(t1, a + batasPutus);
                    const b = (berikut - a) <= batasPutus ? berikut : a;
                    if (b <= a) return;
                    svg.append(svgEl('rect', { x: x(a), y: T, width: Math.max(1, x(b) - x(a)), height: H - T - B, class: 'fill-sky-200 dark:fill-sky-800', 'fill-opacity': 0.7 }));
                });
            }

            // garis batas (waspada / bahaya)
            (o.batas || []).forEach(b => {
                const yy = y(b.nilai);
                svg.append(svgEl('line', { x1: L, x2: W - R, y1: yy, y2: yy, class: b.kelas, 'stroke-width': 1, 'stroke-dasharray': '4 4' }));
            });

            // label sumbu X (waktu)
            for (let i = 0; i <= 4; i++) {
                const t = t0 + (t1 - t0) * i / 4;
                const tx = svgEl('text', { x: x(t), y: H - 8, 'text-anchor': i === 0 ? 'start' : i === 4 ? 'end' : 'middle', class: 'fill-slate-400', 'font-size': 13 });
                tx.textContent = new Date(t).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
                svg.append(tx);
            }

            // garis data; diputus bila ada jeda panjang atau sensor tidak terbaca
            let d = '', sebelumnya = null;
            h.points.forEach(p => {
                const t = new Date(p.t).getTime();
                const v = p[o.kunci];
                if (kosong(v)) { sebelumnya = null; return; }
                const awal = sebelumnya === null || (t - sebelumnya) > batasPutus;
                d += (awal ? 'M' : 'L') + x(t).toFixed(1) + ' ' + y(v).toFixed(1) + ' ';
                sebelumnya = t;
            });
            if (d) {
                svg.append(svgEl('path', { d, fill: 'none', class: o.kelasGaris, 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }));
            }

            // titik terakhir
            const terakhir = [...h.points].reverse().find(p => !kosong(p[o.kunci]));
            if (terakhir) {
                svg.append(svgEl('circle', { cx: x(new Date(terakhir.t).getTime()), cy: y(terakhir[o.kunci]), r: 3.5, class: o.kelasTitik }));
            }

            const satuan = svgEl('text', { x: L, y: T - 3, class: 'fill-slate-400', 'font-size': 13 });
            satuan.textContent = o.satuan;
            svg.append(satuan);

            return svg;
        }

        function opsiAir(h) {
            const kap = Number(h.device.kapasitas_cm) || 10;
            return {
                kunci: 'tinggi_cm', min: 0, max: kap, desimal: 1, satuan: 'cm',
                kelasGaris: 'stroke-sky-600 dark:stroke-sky-400', kelasTitik: 'fill-sky-600 dark:fill-sky-400', areaPompa: true,
                batas: [
                    { nilai: kap * h.device.waspada_persen / 100, kelas: 'stroke-amber-500' },
                    { nilai: kap * h.device.bahaya_persen / 100, kelas: 'stroke-red-500' },
                ],
            };
        }

        function opsiSuhu(h) {
            const nilai = h.points.map(p => p.suhu_c).filter(v => !kosong(v));
            let lo = Math.min(...nilai), hi = Math.max(...nilai);
            if (hi - lo < 4) { const tengah = (hi + lo) / 2; lo = tengah - 2; hi = tengah + 2; }
            lo = Math.floor(lo - 0.5); hi = Math.ceil(hi + 0.5);
            return {
                kunci: 'suhu_c', min: lo, max: hi, desimal: (hi - lo) < 8 ? 1 : 0, satuan: '°C',
                kelasGaris: 'stroke-orange-500', kelasTitik: 'fill-orange-500', areaPompa: false, batas: [],
            };
        }

        function baris(r) {
            const w = WARNA[r.status] || WARNA.OFFLINE;
            const tr = el('tr');
            const waktu = new Date(r.t).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit' });
            tr.append(
                el('td', 'py-1.5 pr-3 text-slate-600 dark:text-slate-300', waktu),
                el('td', 'py-1.5 pr-3 tabular-nums', kosong(r.tinggi_cm) ? '–' : fmt(r.tinggi_cm) + ' cm (' + fmt(r.persen, 0) + '%)'),
                el('td', 'py-1.5 pr-3 tabular-nums', teksSuhu(r.suhu_c)),
                el('td', 'py-1.5 pr-3', teksHujan(r.hujan)),
                el('td', 'py-1.5 pr-3', teksPompa(r.pompa))
            );
            const td = el('td', 'py-1.5');
            td.append(el('span', 'rounded-full px-2 py-0.5 text-xs font-semibold ' + w.badge, w.teks));
            tr.append(td);
            return tr;
        }

        let sedangMuat = false;
        async function muatRiwayat() {
            const alat = document.getElementById('pilih-alat').value;
            const jam = document.getElementById('pilih-rentang').value;
            if (!alat || sedangMuat) return;
            sedangMuat = true;
            try {
                const res = await fetch(`/api/history?device=${encodeURIComponent(alat)}&hours=${encodeURIComponent(jam)}`,
                    { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!res.ok) throw new Error(res.status);
                const h = await res.json();
                document.getElementById('riwayat-error').classList.add('hidden');

                const adaAir = h.points.some(p => !kosong(p.tinggi_cm));
                document.getElementById('grafik-kosong').classList.toggle('hidden', adaAir);
                document.getElementById('grafik').replaceChildren(...(adaAir ? [gambarGrafik(h, opsiAir(h))] : []));

                const adaSuhu = h.points.some(p => !kosong(p.suhu_c));
                document.getElementById('suhu-kosong').classList.toggle('hidden', adaSuhu);
                document.getElementById('grafik-suhu').replaceChildren(...(adaSuhu ? [gambarGrafik(h, opsiSuhu(h))] : []));

                document.getElementById('tabel').replaceChildren(...h.recent.map(baris));
            } catch (e) {
                const pesan = document.getElementById('riwayat-error');
                pesan.textContent = 'Gagal memuat riwayat (' + e.message + '). Buka /api/history?device=' + alat + ' di browser untuk melihat penyebabnya.';
                pesan.classList.remove('hidden');
            } finally {
                sedangMuat = false;
            }
        }

        document.getElementById('pilih-alat').addEventListener('change', muatRiwayat);
        document.getElementById('pilih-rentang').addEventListener('change', muatRiwayat);

        // ---------- Mode gelap / terang ----------
        const tombolTema = document.getElementById('tema');
        const gelapSekarang = () => document.documentElement.classList.contains('dark');
        function labelTema() { tombolTema.textContent = gelapSekarang() ? 'Mode terang' : 'Mode gelap'; }
        tombolTema.addEventListener('click', () => {
            const gelap = !gelapSekarang();
            document.documentElement.classList.toggle('dark', gelap);
            try { localStorage.setItem('tema', gelap ? 'gelap' : 'terang'); } catch (e) {}
            labelTema();
        });
        labelTema();

        muat();
        setInterval(muat, 3000);
        setInterval(muatRiwayat, 10000);
    </script>
</body>
</html>