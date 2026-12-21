@php $pasien = $k->pasien; $imt = $m->imt(); $fisik = $m->fisik ?? []; @endphp
<x-layouts.print :title="'Hasil MCU '.$pasien->nama">
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 text-sm shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
            <div class="flex items-center gap-3">
                <x-logo-outlet class="size-12" />
                <div>
                    <div class="text-lg font-extrabold">{{ $klinik['nama'] }}</div>
                    <div class="text-xs text-slate-600">{{ $klinik['alamat'] }} @if($klinik['telepon'])· Telp. {{ $klinik['telepon'] }}@endif</div>
                </div>
            </div>
            <div class="text-right text-xs"><div class="font-mono font-bold">{{ $k->no_registrasi }}</div><div>{{ $k->tanggal->format('d/m/Y') }}</div></div>
        </div>

        <h1 class="mt-5 text-center text-base font-extrabold uppercase tracking-wider">Laporan Hasil Medical Check-up</h1>

        <div class="mt-4 grid grid-cols-2 gap-x-8 gap-y-1 text-xs">
            <div class="flex"><span class="w-32 text-slate-500">Nama</span><b>{{ $pasien->nama }}</b></div>
            <div class="flex"><span class="w-32 text-slate-500">No. RM</span>{{ $pasien->no_rm }}</div>
            <div class="flex"><span class="w-32 text-slate-500">TTL</span>{{ $pasien->tempat_lahir ? $pasien->tempat_lahir.', ' : '' }}{{ $pasien->tanggal_lahir?->format('d/m/Y') }} ({{ $pasien->umur }})</div>
            <div class="flex"><span class="w-32 text-slate-500">Jenis kelamin</span>{{ $pasien->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Instansi</span>{{ $m->instansi ?? '—' }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Jabatan</span>{{ $m->jabatan ?? '—' }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Paket</span>{{ $m->paket->nama }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Keperluan</span>{{ \App\Models\McuPemeriksaan::KEPERLUAN[$m->keperluan] ?? '' }}</div>
        </div>

        <div class="mt-5 grid grid-cols-2 gap-6">
            <div>
                <div class="border-b border-slate-800 pb-1 text-xs font-bold uppercase">Anamnesis</div>
                <table class="mt-1 w-full text-xs"><tbody class="divide-y divide-slate-100 align-top">
                    @foreach(\App\Models\McuPemeriksaan::ANAMNESIS as $kode => $label)
                        <tr><td class="w-40 py-0.5 text-slate-500">{{ $label }}</td><td>{{ $m->anamnesis[$kode] ?? '—' }}</td></tr>
                    @endforeach
                    @foreach($m->ringkasPekerjaan() as $label => $nilai)
                        <tr><td class="w-40 py-0.5 text-slate-500">{{ $label }}</td><td>{{ $nilai }}</td></tr>
                    @endforeach
                </tbody></table>
            </div>
            <div>
                <div class="border-b border-slate-800 pb-1 text-xs font-bold uppercase">Pemeriksaan fisik</div>
                <table class="mt-1 w-full text-xs"><tbody class="divide-y divide-slate-100 align-top">
                    @foreach(\App\Models\McuPemeriksaan::FISIK as $kode => [$label, $satuan])
                        @php
                            $v = $fisik[$kode] ?? null;
                            if ($kode === 'gigi' && ! empty($fisik['gigi_kondisi'])) {
                                $v = collect($fisik['gigi_kondisi'])->map(fn ($x) => config("satusehat_mcu.gigi.$x.0"))->join(', ').($v ? ' — '.$v : '');
                            }
                            if ($kode === 'pendengaran' && (! empty($fisik['pendengaran_kanan']) || ! empty($fisik['pendengaran_kiri']))) {
                                $v = 'Kanan: '.(config('satusehat_mcu.pendengaran.'.($fisik['pendengaran_kanan'] ?? '').'.0') ?? '—').'; kiri: '.(config('satusehat_mcu.pendengaran.'.($fisik['pendengaran_kiri'] ?? '').'.0') ?? '—').($v ? ' — '.$v : '');
                            }
                        @endphp
                        <tr><td class="w-40 py-0.5 text-slate-500">{{ $label }}</td><td>{{ $v === null ? '—' : ($kode === 'buta_warna' ? (\App\Models\McuPemeriksaan::BUTA_WARNA[$v] ?? $v) : $v.(in_array($kode, ['tinggi', 'berat', 'lingkar_perut', 'nadi', 'respirasi', 'suhu'], true) ? ' '.$satuan : ($kode === 'td' ? ' mmHg' : ''))) }}</td></tr>
                    @endforeach
                    @foreach($m->ringkasRinci() as $labelRinci => $nilaiRinci)<tr><td class="w-40 py-0.5 text-slate-500">{{ $labelRinci }}</td><td>{{ $nilaiRinci }}</td></tr>@endforeach
                    @if($imt)<tr><td class="py-0.5 text-slate-500">IMT</td><td>{{ $imt['nilai'] }} kg/m² ({{ $imt['kategori'] }})</td></tr>@endif
                </tbody></table>
            </div>
        </div>

        @if($orders->isNotEmpty())
            <div class="mt-5 border-b border-slate-800 pb-1 text-xs font-bold uppercase">Pemeriksaan penunjang</div>
            <div class="mt-2">@include('mcu._hasil', ['orders' => $orders, 'cetak' => true])</div>
        @endif

        <div class="mt-5 rounded border-2 border-slate-800 p-3">
            <div class="text-xs font-bold uppercase">Kesimpulan</div>
            <div class="mt-1 text-lg font-extrabold">{{ strtoupper($m->kategoriLabel()) }}</div>
            @if($m->temuan)<div class="mt-1 text-xs"><b>Temuan:</b> <span class="whitespace-pre-line">{{ $m->temuan }}</span></div>@endif
            @if($m->saran)<div class="mt-1 text-xs"><b>Saran:</b> <span class="whitespace-pre-line">{{ $m->saran }}</span></div>@endif
        </div>

        <div class="mt-10 flex justify-end text-center text-xs">
            <div>
                <div>{{ $m->divalidasi_at->translatedFormat('d F Y') }}</div>
                <div>Dokter pemeriksa</div>
                <div class="mt-14 font-bold underline">{{ $m->validator?->name ?? $k->dokter->nama }}</div>
            </div>
        </div>
    </div>
</x-layouts.print>
