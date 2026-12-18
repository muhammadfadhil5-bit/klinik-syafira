<x-layouts.print :title="'Rekap MCU '.$instansi">
    <div class="mx-auto my-6 max-w-5xl bg-white p-10 text-sm shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
            <div class="flex items-center gap-3">
                <x-logo-outlet class="size-12" />
                <div>
                    <div class="text-lg font-extrabold">{{ $klinik['nama'] }}</div>
                    <div class="text-xs text-slate-600">{{ $klinik['alamat'] }}</div>
                </div>
            </div>
            <div class="text-right text-xs">{{ $dari->format('d/m/Y') }} – {{ $sampai->format('d/m/Y') }}</div>
        </div>
        <h1 class="mt-5 text-center text-base font-extrabold uppercase tracking-wider">Rekapitulasi Hasil MCU — {{ $instansi }}</h1>

        @php $kat = $mcu->countBy(fn ($m) => $m->kategori ?? 'belum'); @endphp
        <div class="mt-4 grid grid-cols-5 gap-2 text-center text-xs">
            <div class="rounded border border-slate-300 p-2"><div class="text-slate-500">Peserta</div><div class="text-lg font-bold">{{ $mcu->count() }}</div></div>
            @foreach(\App\Models\McuPemeriksaan::KATEGORI as $v => [$l, $w])
                <div class="rounded border border-slate-300 p-2"><div class="text-slate-500">{{ $l }}</div><div class="text-lg font-bold">{{ $kat[$v] ?? 0 }}</div></div>
            @endforeach
        </div>
        @if(($kat['belum'] ?? 0) > 0)<p class="mt-2 text-xs text-slate-500">{{ $kat['belum'] }} peserta belum ada kesimpulan.</p>@endif

        <div class="overflow-x-auto"><table class="mt-5 w-full text-xs">
            <thead><tr class="border-b-2 border-slate-800 text-left"><th class="py-1.5">No</th><th>Nama</th><th>JK / Umur</th><th>Jabatan</th><th>Tanggal</th><th>Paket</th><th>IMT</th><th>TD</th><th>Kesimpulan</th><th>Temuan / saran</th></tr></thead>
            <tbody class="divide-y divide-slate-100 align-top">
            @foreach($mcu as $i => $m)
                @php $imt = $m->imt(); @endphp
                <tr>
                    <td class="py-1">{{ $i + 1 }}</td><td class="font-semibold">{{ $m->kunjungan->pasien->nama }}</td>
                    <td>{{ $m->kunjungan->pasien->jenis_kelamin }} / {{ $m->kunjungan->pasien->umur }}</td><td>{{ $m->jabatan }}</td>
                    <td>{{ $m->kunjungan->tanggal->format('d/m') }}</td><td>{{ $m->paket->nama }}</td>
                    <td>{{ $imt['nilai'] ?? '—' }}</td><td>{{ $m->fisik['td'] ?? '—' }}</td>
                    <td class="font-semibold">{{ $m->kategoriLabel() ?? 'Belum' }}</td>
                    <td>{{ $m->temuan }}@if($m->saran)<div class="text-slate-500">{{ $m->saran }}</div>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <p class="mt-4 text-[10px] text-slate-500">Dokumen ini berisi data kesehatan peserta dan bersifat rahasia; hanya untuk keperluan kesehatan kerja instansi pemohon.</p>
    </div>
</x-layouts.print>
