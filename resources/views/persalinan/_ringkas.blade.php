{{-- Ringkasan persalinan di halaman pemeriksaan (diagnosa, tindakan partus & resep tetap diisi di pemeriksaan). --}}
<div class="card mb-6">
    <div class="card-head flex-wrap">
        <div class="flex flex-wrap items-center gap-2">
            <div class="card-title">Persalinan</div>
            <x-badge :color="$p->statusWarna()">{{ $p->statusLabel() }}</x-badge>
            <span class="text-sm font-semibold text-slate-600">{{ $p->gpa() }}</span>
            @if($p->usiaKehamilan())<span class="text-xs text-slate-500">UK {{ $p->usiaKehamilan() }}</span>@endif
        </div>
        <a href="{{ route('persalinan.show', $p) }}" class="btn btn-secondary btn-sm">Partograf & kala</a>
    </div>
    <div class="card-body grid gap-2 text-sm md:grid-cols-3">
        <div><span class="text-slate-500">Bayi lahir:</span> {{ $p->lahir_at?->format('d/m H:i') ?? '—' }} @if($p->jenis_persalinan)· {{ \App\Models\Persalinan::JENIS[$p->jenis_persalinan] }}@endif</div>
        <div><span class="text-slate-500">Plasenta:</span> {{ $p->plasenta_at?->format('H:i') ?? '—' }} @if($p->perdarahan_ml !== null)· perdarahan {{ $p->perdarahan_ml }} ml @endif</div>
        <div><span class="text-slate-500">Disposisi:</span> {{ \App\Models\Persalinan::DISPOSISI[$p->disposisi] ?? '—' }}</div>
        @foreach($p->bayis as $b)
            <div class="md:col-span-3 text-xs text-slate-600">Bayi {{ $b->urutan }}: {{ $b->jenis_kelamin }} · {{ $b->berat_gram ?? '—' }} g · APGAR {{ $b->apgar_1 ?? '—' }}/{{ $b->apgar_5 ?? '—' }}
                @if($b->pasien)· RM {{ $b->pasien->no_rm }}@endif @if($b->keadaan !== 'hidup')· lahir mati @endif</div>
        @endforeach
    </div>
</div>
