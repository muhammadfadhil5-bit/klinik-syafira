    {{-- Riwayat kunjungan dari PCare: ditarik lewat tombol, baca saja, tidak disimpan --}}
    @if(\App\Models\Outlet::aktif()->modul('bpjs') && auth()->user()->role === 'admin' && $pasien->kartuBpjs())
        <div class="card mb-6" x-show="muat || riwayat || galat" x-cloak @tarik-riwayat.window="tarik()" x-data="{
                muat: false, riwayat: null, galat: '', simulasi: false,
                async tarik() {
                    this.muat = true; this.galat = '';
                    try {
                        const r = await fetch(@js(route('bpjs.riwayat', $pasien)), { headers: { Accept: 'application/json' } });
                        const d = await r.json();
                        if (! r.ok) throw new Error(d.error || d.message || 'Gagal menarik riwayat.');
                        this.riwayat = d.riwayat; this.simulasi = d.simulasi;
                    } catch (e) { this.galat = e.message; }
                    this.muat = false;
                } }">
            <div class="card-head">
                <div class="card-title">Riwayat dari PCare</div>
                <span x-show="muat" class="text-sm text-slate-500">Menarik…</span>
            </div>
            <p x-show="galat" x-cloak class="px-5 py-3 text-sm text-red-600" x-text="galat"></p>
            <p x-show="simulasi" x-cloak class="px-5 py-2 text-xs text-amber-700">Mode simulasi: ini data contoh, bukan dari BPJS.</p>
            <p x-show="riwayat && ! riwayat.length" x-cloak class="px-5 py-3 text-sm text-slate-500">Tidak ada riwayat di PCare.</p>
            <div x-show="riwayat && riwayat.length" x-cloak class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
                <template x-for="(r, i) in riwayat || []" :key="i">
                    <div class="px-5 py-3 text-sm">
                        <div class="font-semibold text-slate-800" x-text="[r.tanggal, r.poli, r.faskes].filter(Boolean).join(' · ')"></div>
                        <div x-show="r.diagnosa.length" class="text-slate-700" x-text="r.diagnosa.join('; ')"></div>
                        <div x-show="r.keluhan" class="text-slate-500" x-text="'Keluhan: ' + r.keluhan"></div>
                        <div class="text-xs text-slate-400" x-text="[r.tensi && 'TD ' + r.tensi, r.nadi && 'Nadi ' + r.nadi, r.napas && 'RR ' + r.napas, r.berat && 'BB ' + r.berat + ' kg', r.tinggi && 'TB ' + r.tinggi + ' cm', r.dokter, r.status, r.rujukan && 'Rujuk: ' + r.rujukan].filter(Boolean).join(' · ')"></div>
                    </div>
                </template>
            </div>
        </div>
    @endif
