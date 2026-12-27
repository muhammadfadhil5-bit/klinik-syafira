{{-- Ringkasan triase IGD & disposisi di halaman pemeriksaan dokter. --}}
<div class="card mb-6">
    <div class="card-head flex-wrap">
        <div class="flex flex-wrap items-center gap-2">
            <div class="card-title">Triase IGD</div>
            @if($t->level !== null)<x-badge :color="$t->levelWarna()">{{ $t->level ?: 'DOA' }} · {{ $t->levelLabel() }}</x-badge>@else<x-badge color="slate">Belum ditriase</x-badge>@endif
            <span class="text-xs text-slate-500">Tiba {{ $t->tiba_at->format('H:i') }}@if($t->waktuTanggap() !== null) · tanggap {{ $t->waktuTanggap() }} menit @endif</span>
        </div>
        <a href="{{ route('igd.triase', $kunjungan) }}" class="btn btn-secondary btn-sm">Ubah triase</a>
    </div>
    <div class="card-body grid gap-4 text-sm md:grid-cols-3">
        <div class="space-y-1">
            <div><span class="text-slate-500">A/B/C:</span> {{ \App\Models\IgdTriase::AIRWAY[$t->airway] ?? '—' }} / {{ \App\Models\IgdTriase::BREATHING[$t->breathing] ?? '—' }} / {{ \App\Models\IgdTriase::CIRCULATION[$t->circulation] ?? '—' }}</div>
            <div><span class="text-slate-500">GCS:</span> {{ $t->gcs() ? $t->gcs().' (E'.$t->gcs_e.'V'.$t->gcs_v.'M'.$t->gcs_m.')' : '—' }} · <span class="text-slate-500">Nyeri:</span> {{ $t->nyeri ?? '—' }}</div>
            @if($t->jenis_kasus === 'trauma')<div><span class="text-slate-500">Trauma:</span> {{ $t->mekanisme ?: '—' }}</div>@endif
        </div>
        <div class="space-y-1">
            <div><span class="text-slate-500">TD</span> {{ $t->td_sistolik ? $t->td_sistolik.'/'.$t->td_diastolik : '—' }} · <span class="text-slate-500">N</span> {{ $t->nadi ?? '—' }} · <span class="text-slate-500">RR</span> {{ $t->respirasi ?? '—' }}</div>
            <div><span class="text-slate-500">Suhu</span> {{ $t->suhu ?? '—' }} · <span class="text-slate-500">SpO₂</span> {{ $t->spo2 ?? '—' }}</div>
            <div class="text-xs text-slate-500">{{ \App\Models\IgdTriase::CARA_DATANG[$t->cara_datang] ?? '' }}@if($t->rujukan_dari) · dari {{ $t->rujukan_dari }}@endif</div>
        </div>
        <form method="POST" action="{{ route('igd.disposisi', $kunjungan) }}" class="space-y-2" x-data="{ d: @js(old('disposisi', $t->disposisi ?? 'pulang')) }"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
            @csrf @method('PATCH')
            <label class="label">Disposisi</label>
            <select name="disposisi" x-model="d" class="input py-1.5">
                @foreach(\App\Models\IgdTriase::DISPOSISI as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select>
            <input name="catatan_disposisi" value="{{ old('catatan_disposisi', $t->catatan_disposisi) }}" class="input py-1.5" :placeholder="{ rujuk: 'Tujuan rujukan', meninggal: 'Waktu & sebab kematian', aps: 'Alasan pulang paksa' }[d] || 'Keterangan (opsional)'">
            @error('catatan_disposisi')<p class="error">{{ $message }}</p>@enderror
            <label class="label">Riwayat perjalanan penyakit</label>
            <textarea name="riwayat_perjalanan" rows="2" class="input py-1.5" placeholder="Perkembangan penyakit pasien (opsional)">{{ old('riwayat_perjalanan', $t->riwayat_perjalanan) }}</textarea>
            <label class="label">Rasional klinis</label>
            <textarea name="rasional_klinis" rows="2" class="input py-1.5" placeholder="Dasar penegakan diagnosis (opsional)">{{ old('rasional_klinis', $t->rasional_klinis) }}</textarea>
            <label class="label">Kriteria perencanaan pemulangan</label>
            <select name="kriteria_pulang" class="input py-1.5">
                <option value="">—</option>
                @foreach(config('satusehat_igd.kriteria_pulang') as $v => $kr)<option value="{{ $v }}" @selected(old('kriteria_pulang', $t->kriteria_pulang) === $v)>{{ $kr[2] }}</option>@endforeach
            </select>
            <textarea name="rencana_pulang" rows="2" class="input py-1.5" placeholder="Rencana pemulangan (opsional)">{{ old('rencana_pulang', $t->rencana_pulang) }}</textarea>
            <button class="btn btn-secondary btn-sm w-full" x-text="d === 'rawat_inap' ? 'Simpan & admisi rawat inap' : 'Simpan disposisi'"></button>
            @if($t->disposisi_at)<p class="text-xs text-slate-500">Dicatat {{ $t->disposisi_at->format('d/m H:i') }}</p>@endif
        </fieldset></form>
    </div>
</div>
