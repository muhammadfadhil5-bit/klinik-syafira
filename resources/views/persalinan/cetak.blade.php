@php $ibu = $k->pasien; $lama = $p->lamaKala(); @endphp
<x-layouts.print :title="'Partograf & catatan persalinan '.$ibu->nama">
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 text-sm shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
            <div class="flex items-center gap-3">
                <x-logo-outlet class="size-12" />
                <div>
                    <div class="text-lg font-extrabold">{{ $klinik['nama'] }}</div>
                    <div class="text-xs text-slate-600">{{ $klinik['alamat'] }} @if($klinik['telepon'])· Telp. {{ $klinik['telepon'] }}@endif</div>
                </div>
            </div>
            <div class="text-right text-xs"><div class="font-mono font-bold">{{ $k->no_registrasi }}</div><div>{{ $p->statusLabel() }}</div></div>
        </div>

        <h1 class="mt-5 text-center text-base font-extrabold uppercase tracking-wider">Partograf & Catatan Persalinan</h1>

        <div class="mt-4 grid grid-cols-2 gap-x-8 gap-y-1 text-xs">
            <div class="flex"><span class="w-32 text-slate-500">Nama ibu</span><b>{{ $ibu->nama }}</b></div>
            <div class="flex"><span class="w-32 text-slate-500">No. RM</span>{{ $ibu->no_rm }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Umur</span>{{ $ibu->umur }}</div>
            <div class="flex"><span class="w-32 text-slate-500">G / P / A</span>{{ $p->gpa() }}</div>
            <div class="flex"><span class="w-32 text-slate-500">HPHT / HPL</span>{{ $p->hpht?->format('d/m/Y') ?? '—' }} / {{ $p->hpl?->format('d/m/Y') ?? '—' }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Usia kehamilan</span>{{ $p->usiaKehamilan() ?? '—' }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Masuk</span>{{ $p->masuk_at->format('d/m/Y H:i') }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Ketuban pecah</span>{{ $p->ketuban_pecah_at?->format('d/m/Y H:i') ?? ($p->ketuban === 'utuh' ? 'Utuh' : '—') }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Dokter PJ</span>{{ $k->dokter->nama }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Penolong</span>{{ $p->penolong?->name ?? '—' }}</div>
        </div>

        <div class="mt-5">@include('persalinan._partograf', ['p' => $p])</div>

        <table class="mt-5 w-full text-xs">
            <tbody class="divide-y divide-slate-100">
                <tr><td class="w-48 py-1 text-slate-500">Pembukaan lengkap</td><td>{{ $p->lengkap_at?->format('d/m/Y H:i') ?? '—' }}</td></tr>
                <tr><td class="py-1 text-slate-500">Bayi lahir</td><td>{{ $p->lahir_at?->format('d/m/Y H:i') ?? '—' }} @if($lama['kala2'] !== null)(kala II {{ $lama['kala2'] }} menit)@endif · {{ \App\Models\Persalinan::JENIS[$p->jenis_persalinan] ?? '' }}</td></tr>
                <tr><td class="py-1 text-slate-500">Plasenta lahir</td><td>{{ $p->plasenta_at?->format('d/m/Y H:i') ?? '—' }} @if($lama['kala3'] !== null)(kala III {{ $lama['kala3'] }} menit)@endif
                    @if($p->plasenta_lengkap !== null)· {{ $p->plasenta_lengkap ? 'lengkap' : 'tidak lengkap' }}@endif</td></tr>
                <tr><td class="py-1 text-slate-500">Laserasi / perdarahan</td><td>{{ $p->laserasi !== null ? 'Derajat '.$p->laserasi : '—' }} / {{ $p->perdarahan_ml !== null ? $p->perdarahan_ml.' ml' : '—' }}</td></tr>
                <tr><td class="py-1 text-slate-500">Keadaan ibu / disposisi</td><td>{{ \App\Models\Persalinan::KEADAAN_IBU[$p->keadaan_ibu] ?? '—' }} / {{ \App\Models\Persalinan::DISPOSISI[$p->disposisi] ?? '—' }} @if($p->catatan)· {{ $p->catatan }}@endif</td></tr>
            </tbody>
        </table>

        @if($p->bayis->isNotEmpty())
            <table class="mt-5 w-full text-xs">
                <thead><tr class="border-b-2 border-slate-800 text-left"><th class="py-1.5">Bayi</th><th>Lahir</th><th>JK</th><th>BB / PB / LK</th><th>APGAR</th><th>IMD · Vit K · HB0</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($p->bayis as $b)
                    <tr>
                        <td class="py-1">{{ $b->pasien?->nama ?? 'Bayi '.$b->urutan }} @if($b->pasien)<div class="text-slate-500">RM {{ $b->pasien->no_rm }}</div>@endif @if($b->keadaan !== 'hidup')<div class="font-bold">Lahir mati</div>@endif</td>
                        <td>{{ $b->lahir_at->format('d/m H:i') }}</td>
                        <td>{{ $b->jenis_kelamin }}</td>
                        <td>{{ $b->berat_gram ?? '—' }} g / {{ $b->panjang_cm ?? '—' }} / {{ $b->lingkar_kepala_cm ?? '—' }} cm</td>
                        <td>{{ $b->apgar_1 ?? '—' }}/{{ $b->apgar_5 ?? '—' }}</td>
                        <td>{{ $b->imd ? '✓' : '✗' }} · {{ $b->vit_k ? '✓' : '✗' }} · {{ $b->hb0 ? '✓' : '✗' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif

        @if($p->observasis->isNotEmpty())
            <table class="mt-5 w-full text-[10px]">
                <thead><tr class="border-b border-slate-800 text-left"><th class="py-1">Waktu</th><th>DJJ</th><th>Ø</th><th>Turun</th><th>His</th><th>Ketuban</th><th>TD</th><th>N</th><th>S</th><th>Uterus / darah</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($p->observasis as $o)
                    <tr><td class="py-0.5">{{ $o->waktu->format('d/m H:i') }}</td><td>{{ $o->djj }}</td><td>{{ $o->pembukaan }}</td><td>{{ $o->penurunan !== null ? $o->penurunan.'/5' : '' }}</td>
                        <td>{{ $o->his_per_10 !== null ? $o->his_per_10.'×'.$o->his_detik.'″' : '' }}</td><td>{{ $o->air_ketuban }}</td><td>{{ $o->td_sistolik ? $o->td_sistolik.'/'.$o->td_diastolik : '' }}</td>
                        <td>{{ $o->nadi }}</td><td>{{ $o->suhu }}</td><td>{{ $o->kontraksi_uterus }} {{ $o->perdarahan_ml !== null ? $o->perdarahan_ml.' ml' : '' }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif

        <div class="mt-10 flex justify-end text-center text-xs">
            <div>
                <div>{{ ($p->selesai_at ?? now())->translatedFormat('d F Y') }}</div>
                <div>Penolong persalinan</div>
                <div class="mt-14 font-bold underline">{{ $p->penolong?->name }}</div>
            </div>
        </div>
    </div>
</x-layouts.print>
