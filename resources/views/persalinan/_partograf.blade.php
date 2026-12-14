{{--
    Grafik partograf: pembukaan serviks (×) & penurunan kepala (○, perlimaan) terhadap jam sejak observasi pertama,
    dengan garis waspada (mulai 4 cm, 1 cm/jam) dan garis bertindak (4 jam di kanan garis waspada). DJJ di grafik atas.
--}}
@php
    $obs = $p->observasis;
    $t0 = $obs->first()?->waktu ?? $p->masuk_at;
    $jamMaks = max(12, (int) ceil($obs->isEmpty() ? 0 : $t0->diffInMinutes($obs->last()->waktu) / 60) + 1);
    $W = 640; $kiri = 34; $lebar = $W - $kiri - 10;
    $x = fn ($waktu) => $kiri + min($jamMaks, $t0->diffInMinutes($waktu) / 60) / $jamMaks * $lebar;
    $xJam = fn ($jam) => $kiri + $jam / $jamMaks * $lebar;
    // Grafik serviks: tinggi 220, 0–10 cm
    $H = 220; $yCm = fn ($cm) => 10 + (10 - $cm) / 10 * ($H - 20);
    // Grafik DJJ: tinggi 110, 90–190
    $HD = 110; $yDjj = fn ($v) => 8 + (190 - max(90, min(190, $v))) / 100 * ($HD - 16);
    $awal = $obs->whereNotNull('pembukaan')->first(fn ($o) => $o->pembukaan >= 4);
    $pembukaan = $obs->whereNotNull('pembukaan')->values();
    $penurunan = $obs->whereNotNull('penurunan')->values();
    $djj = $obs->whereNotNull('djj')->values();
@endphp
<div class="space-y-1 overflow-x-auto">
    <div class="text-xs font-semibold text-slate-500">Denyut jantung janin (normal 110–160)</div>
    <svg viewBox="0 0 {{ $W }} {{ $HD }}" class="w-full min-w-[520px]" role="img" aria-label="Grafik DJJ">
        <rect x="{{ $kiri }}" y="{{ $yDjj(160) }}" width="{{ $lebar }}" height="{{ $yDjj(110) - $yDjj(160) }}" class="fill-emerald-50" />
        @foreach([100, 120, 140, 160, 180] as $v)
            <line x1="{{ $kiri }}" x2="{{ $W - 10 }}" y1="{{ $yDjj($v) }}" y2="{{ $yDjj($v) }}" class="stroke-slate-200" stroke-width="1" />
            <text x="{{ $kiri - 4 }}" y="{{ $yDjj($v) + 3 }}" text-anchor="end" class="fill-slate-400 text-[9px]">{{ $v }}</text>
        @endforeach
        @if($djj->count() > 1)
            <polyline fill="none" class="stroke-sky-500" stroke-width="1.5" points="{{ $djj->map(fn ($o) => round($x($o->waktu), 1).','.round($yDjj($o->djj), 1))->join(' ') }}" />
        @endif
        @foreach($djj as $o)
            <circle cx="{{ $x($o->waktu) }}" cy="{{ $yDjj($o->djj) }}" r="3" @class(['fill-sky-500' => $o->djj >= 110 && $o->djj <= 160, 'fill-rose-600' => $o->djj < 110 || $o->djj > 160])><title>{{ $o->waktu->format('H:i') }} · DJJ {{ $o->djj }}</title></circle>
        @endforeach
    </svg>

    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-2 text-xs font-semibold text-slate-500">
        <span>Pembukaan serviks (cm) & penurunan kepala</span>
        <span class="inline-flex items-center gap-1"><span class="font-bold text-violet-600">×</span> pembukaan</span>
        <span class="inline-flex items-center gap-1"><span class="inline-block size-2 rounded-full border-2 border-amber-500"></span> penurunan (perlimaan)</span>
        <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-4 bg-amber-400"></span> garis waspada</span>
        <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-4 bg-rose-500"></span> garis bertindak</span>
    </div>
    <svg viewBox="0 0 {{ $W }} {{ $H + 18 }}" class="w-full min-w-[520px]" role="img" aria-label="Grafik pembukaan serviks">
        @foreach(range(0, 10) as $cm)
            <line x1="{{ $kiri }}" x2="{{ $W - 10 }}" y1="{{ $yCm($cm) }}" y2="{{ $yCm($cm) }}" @class(['stroke-slate-300' => $cm === 4, 'stroke-slate-100' => $cm !== 4]) stroke-width="1" />
            <text x="{{ $kiri - 4 }}" y="{{ $yCm($cm) + 3 }}" text-anchor="end" class="fill-slate-400 text-[9px]">{{ $cm }}</text>
        @endforeach
        @foreach(range(0, $jamMaks) as $j)
            <line x1="{{ $xJam($j) }}" x2="{{ $xJam($j) }}" y1="{{ $yCm(10) }}" y2="{{ $yCm(0) }}" class="stroke-slate-100" stroke-width="1" />
            <text x="{{ $xJam($j) }}" y="{{ $H + 12 }}" text-anchor="middle" class="fill-slate-400 text-[9px]">{{ $t0->copy()->addHours($j)->format('H') }}</text>
        @endforeach
        @if($awal)
            @php $jw = $t0->diffInMinutes($awal->waktu) / 60; $sisa = 10 - $awal->pembukaan; @endphp
            <line x1="{{ $xJam($jw) }}" y1="{{ $yCm($awal->pembukaan) }}" x2="{{ $xJam(min($jamMaks, $jw + $sisa)) }}" y2="{{ $yCm($awal->pembukaan + min($sisa, $jamMaks - $jw)) }}" class="stroke-amber-400" stroke-width="2" />
            @if($jw + 4 < $jamMaks)
                <line x1="{{ $xJam($jw + 4) }}" y1="{{ $yCm($awal->pembukaan) }}" x2="{{ $xJam(min($jamMaks, $jw + 4 + $sisa)) }}" y2="{{ $yCm($awal->pembukaan + min($sisa, $jamMaks - $jw - 4)) }}" class="stroke-rose-500" stroke-width="2" />
            @endif
        @endif
        @if($pembukaan->count() > 1)
            <polyline fill="none" class="stroke-violet-500" stroke-width="1.5" points="{{ $pembukaan->map(fn ($o) => round($x($o->waktu), 1).','.round($yCm($o->pembukaan), 1))->join(' ') }}" />
        @endif
        @foreach($pembukaan as $o)
            <text x="{{ $x($o->waktu) }}" y="{{ $yCm($o->pembukaan) + 4 }}" text-anchor="middle" class="fill-violet-700 text-[13px] font-bold">×<title>{{ $o->waktu->format('H:i') }} · pembukaan {{ $o->pembukaan }} cm</title></text>
        @endforeach
        @if($penurunan->count() > 1)
            <polyline fill="none" class="stroke-amber-500" stroke-dasharray="3 2" stroke-width="1.2" points="{{ $penurunan->map(fn ($o) => round($x($o->waktu), 1).','.round($yCm($o->penurunan * 2), 1))->join(' ') }}" />
        @endif
        @foreach($penurunan as $o)
            <circle cx="{{ $x($o->waktu) }}" cy="{{ $yCm($o->penurunan * 2) }}" r="3.5" class="fill-white stroke-amber-500" stroke-width="1.8"><title>{{ $o->waktu->format('H:i') }} · penurunan {{ $o->penurunan }}/5</title></circle>
        @endforeach
    </svg>
    <p class="text-[11px] text-slate-400">Sumbu bawah: jam. Penurunan kepala digambar pada skala 0–5/5 (5/5 di atas = kepala belum masuk panggul).</p>
</div>
