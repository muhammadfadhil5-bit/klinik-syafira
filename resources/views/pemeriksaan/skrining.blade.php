{{-- Ringkasan skrining awal dari loket pendaftaran (hanya baca) untuk perawat & dokter. --}}
@php
    use App\Models\Skrining;
    [, , $labelJatuh, $warnaJatuh] = $s->punyaRincian() ? $s->interpretasiJatuh() : [null, null, null, null];
    $gejala = collect([
        'batuk_2_minggu' => 'batuk ≥ 2 minggu', 'demam' => 'demam', 'keringat_malam' => 'keringat malam',
        'bb_turun' => 'BB turun', 'riwayat_wabah' => 'dari daerah wabah', 'obat_jangka_panjang' => 'obat jangka panjang', 'ruam' => 'ruam',
    ])->filter(fn ($label, $kolom) => $s->{$kolom});
    if ($s->batuk && ! $s->batuk_2_minggu) {
        $gejala->prepend('batuk', 'batuk');
    }
@endphp
<div @class(['card mb-6 overflow-hidden', 'ring-2 ring-rose-500' => $s->gawat()])>
    @if($s->gawat())
        <div class="bg-rose-600 px-5 py-2.5 text-sm font-bold text-white">
            GAWAT DARURAT{{ $s->tanda_gawat ? ': '.collect($s->tanda_gawat)->map(fn ($k) => Skrining::TANDA_GAWAT[$k] ?? $k)->implode(', ') : ' — '.Skrining::VISUAL[3][0] }}
        </div>
    @endif
    <div class="flex flex-wrap items-start gap-x-8 gap-y-3 px-5 py-4 text-sm">
        <div>
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Skrining loket</div>
            <div class="text-xs text-slate-500">{{ $s->petugas?->name }} · {{ $s->created_at->format('H:i') }}</div>
        </div>
        @if($s->visual)
            <div class="min-w-0 flex-1">
                <div class="text-xs text-slate-500">Skrining visual</div>
                <x-badge :color="Skrining::VISUAL[$s->visual][2]">{{ $s->visual }}. {{ Skrining::VISUAL[$s->visual][1] }}</x-badge>
                <div class="mt-0.5 text-xs text-slate-600">{{ Skrining::VISUAL[$s->visual][0] }}</div>
            </div>
        @endif
        @if($s->punyaRincian())
        <div>
            <div class="text-xs text-slate-500">Risiko jatuh ({{ $s->skala_jatuh === 'morse' ? 'Morse' : 'Humpty Dumpty' }})</div>
            <x-badge :color="$warnaJatuh">{{ $labelJatuh }} · skor {{ $s->skor_jatuh }}</x-badge>
        </div>
        <div>
            <div class="text-xs text-slate-500">Nyeri</div>
            @if($s->nyeri)
                <x-badge :color="$s->nyeriBerat() ? 'rose' : 'amber'">{{ $s->skor_nyeri }}/10 ({{ $s->skala_nyeri === 'wong_baker' ? 'Wong-Baker' : 'NRS' }})</x-badge>
                @if($s->lokasi_nyeri)<span class="text-xs text-slate-600">{{ $s->lokasi_nyeri }}</span>@endif
            @else
                <span class="text-slate-600">Tidak ada</span>
            @endif
        </div>
        <div>
            <div class="text-xs text-slate-500">Batuk / infeksi</div>
            @if($s->infeksius())<x-badge color="orange">Suspek infeksius</x-badge>@endif
            <span class="text-slate-600">{{ $gejala->isNotEmpty() ? $gejala->implode(', ') : 'Tidak ada gejala' }}</span>
        </div>
        @endif
        @if($s->prioritas)
            <div>
                <div class="text-xs text-slate-500">Prioritas</div>
                <span class="text-slate-700">{{ collect($s->prioritas)->map(fn ($p) => Skrining::PRIORITAS[$p] ?? $p)->implode(', ') }}</span>
            </div>
        @endif
        @if($s->catatan)
            <div class="basis-full text-xs text-slate-600"><span class="text-slate-400">Catatan:</span> {{ $s->catatan }}</div>
        @endif
    </div>
</div>
