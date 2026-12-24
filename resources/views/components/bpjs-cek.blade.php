{{-- Tombol + hasil cek kepesertaan BPJS. $model: ekspresi Alpine yang berisi nomor (kartu atau NIK); $onFill: aksi Alpine saat tombol "Isi data" diklik; $onResult: aksi Alpine yang jalan otomatis begitu peserta ditemukan; keduanya memakai variabel `r` --}}
@props(['model' => 'noKartu', 'jenis' => 'kartu', 'onFill' => null, 'onResult' => null, 'compact' => false, 'pasienId' => null, 'auto' => null])
<div x-data="{
        cek: { loading: false, r: null, err: null },
        sudahCek: false,
        kodeFaskes: @js(\App\Models\Outlet::aktif()->kode_faskes_bpjs),
        get faskesLain() { return !! (this.cek.r && this.kodeFaskes && String(this.cek.r.kdProvider || '') !== String(this.kodeFaskes)) },
        async jalankanCek(nomor) {
            this.cek = { loading: true, r: null, err: null };
            try {
                const res = await fetch('{{ route('bpjs.peserta') }}?' + @if($pasienId) 'pasien_id=' + encodeURIComponent(nomor) @else 'jenis={{ $jenis }}&nomor=' + encodeURIComponent(nomor || '') @endif, { headers: { Accept: 'application/json' } });
                const j = await res.json();
                if (j.error) this.cek.err = j.error; else if (!j.ditemukan) this.cek.err = j.pesan || 'Peserta tidak ditemukan.'; else { this.cek.r = j;@if($onResult) ((r) => { {{ $onResult }} })(j);@endif }
            } catch (e) { this.cek.err = 'Gagal menghubungi server.'; }
            this.cek.loading = false;
        }
    }"@if($auto) x-effect="if (({{ $auto }}) && ! sudahCek) { sudahCek = true; $nextTick(() => jalankanCek({{ $pasienId ?: $model }})) }"@endif>
    <button type="button" @click="jalankanCek({{ $pasienId ?: $model }})" :disabled="cek.loading" class="btn btn-secondary {{ $compact ? 'btn-sm' : '' }} whitespace-nowrap">
        <x-icon name="shield" class="size-4 text-emerald-600" /><span x-text="cek.loading ? 'Mengecek…' : 'Cek BPJS'"></span>
    </button>
    <template x-if="cek.err"><p class="error mt-2" x-text="cek.err"></p></template>
    @if($auto)
        <template x-if="cek.err || (cek.r && (! cek.r.aktif || faskesLain))">
            <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900 ring-1 ring-amber-200">
                <span x-show="cek.r && ! cek.r.aktif">Peserta BPJS tidak aktif. </span><span x-show="faskesLain">Faskes peserta bukan klinik ini. </span>Pendaftaran tetap bisa disimpan; periksa lagi atau ganti cara bayar.
            </p>
        </template>
    @endif
    <template x-if="cek.r">
        <div class="mt-2 rounded-xl p-3 text-xs ring-1" :class="cek.r.aktif ? 'bg-emerald-50 ring-emerald-200 text-emerald-900' : 'bg-rose-50 ring-rose-200 text-rose-900'">
            <div class="flex items-center justify-between gap-2">
                <b class="text-sm" x-text="cek.r.nama"></b>
                <span class="badge" :class="cek.r.aktif ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'" x-text="cek.r.ketAktif"></span>
            </div>
            <div class="mt-1 grid grid-cols-2 gap-x-3 gap-y-0.5">
                <span>No. kartu: <b class="font-mono" x-text="cek.r.noKartu"></b></span>
                <span x-show="cek.r.nik">NIK: <b class="font-mono" x-text="cek.r.nik"></b></span>
                <span x-text="cek.r.jenisPeserta"></span><span x-text="cek.r.kelas"></span>
                <span class="col-span-2">Faskes: <b x-text="(cek.r.kdProvider || '') + ' ' + (cek.r.provider || '')"></b></span>
            </div>
            @if($onFill)
                <button type="button" @click="(r => { {{ $onFill }} })(cek.r)" class="mt-2 font-semibold text-brand-700 hover:underline">Isi data pasien dari BPJS →</button>
            @endif
        </div>
    </template>
</div>
