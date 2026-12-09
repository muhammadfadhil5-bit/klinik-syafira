@props(['data' => [], 'editable' => false, 'name' => 'odontogram'])
@php
    use App\Models\Odontogram;
    $kp = Odontogram::KONDISI_PERMUKAAN;
    $kg = Odontogram::KONDISI_GIGI;
    $mahkota = Odontogram::MAHKOTA;
    $data = is_array($data) ? $data : [];
    $s = 36;

    // [y kotak, posisi label, gigi kiri (kanan pasien), gigi kanan (kiri pasien), offset kolom]
    $rows = [
        [18, 'atas', [18, 17, 16, 15, 14, 13, 12, 11], [21, 22, 23, 24, 25, 26, 27, 28], 0],
        [78, 'atas', [55, 54, 53, 52, 51], [61, 62, 63, 64, 65], 3],
        [146, 'bawah', [85, 84, 83, 82, 81], [71, 72, 73, 74, 75], 3],
        [206, 'bawah', [48, 47, 46, 45, 44, 43, 42, 41], [31, 32, 33, 34, 35, 36, 37, 38], 0],
    ];
    $teeth = [];
    foreach ($rows as [$y, $lbl, $left, $right, $off]) {
        foreach ($left as $i => $n) $teeth[] = [$n, 4 + ($off + $i) * 40, $y, $lbl];
        foreach ($right as $i => $n) $teeth[] = [$n, 340 + $i * 40, $y, $lbl];
    }
    $shapes = [
        'top' => [[0, 0], [1, 0], [.7, .3], [.3, .3]],
        'bottom' => [[0, 1], [1, 1], [.7, .7], [.3, .7]],
        'left' => [[0, 0], [.3, .3], [.3, .7], [0, 1]],
        'right' => [[1, 0], [.7, .3], [.7, .7], [1, 1]],
        'center' => [[.3, .3], [.7, .3], [.7, .7], [.3, .7]],
    ];
    // Rahang atas: vestibular di atas; rahang bawah: vestibular di bawah. Mesial selalu menghadap garis tengah.
    $surf = function ($n, $pos) {
        $q = intdiv($n, 10);
        $atas = in_array($q, [1, 2, 5, 6]);
        $kiriLayar = in_array($q, [1, 4, 5, 8]);
        return ['top' => $atas ? 'V' : 'L', 'bottom' => $atas ? 'L' : 'V', 'left' => $kiriLayar ? 'D' : 'M', 'right' => $kiriLayar ? 'M' : 'D', 'center' => 'O'][$pos];
    };
    $pts = fn ($x, $y, $shape) => collect($shape)->map(fn ($p) => ($x + $p[0] * $s).','.($y + $p[1] * $s))->join(' ');
    $symSize = fn ($sym) => mb_strlen($sym) <= 1 ? 24 : (mb_strlen($sym) === 2 ? 13 : 10);
@endphp

<div @if($editable) x-data="odontogram(@js((object) $data), @js($kp), @js($kg), @js($mahkota))" @endif>
    @if($editable)
        <input type="hidden" name="{{ $name }}" :value="json">
        <div class="mb-4 space-y-3">
            <div>
                <div class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Kondisi permukaan — klik permukaan gigi</div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($kp as $code => [$label, $color])
                        <button type="button" @click="tool='{{ $code }}'" :class="tool==='{{ $code }}' ? 'ring-2 ring-brand-500 bg-brand-50 text-brand-800' : 'ring-1 ring-slate-200 hover:bg-slate-50'" class="inline-flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-semibold">
                            <span class="size-3.5 rounded" style="background: {{ $color }}"></span>{{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>
            <div>
                <div class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Kondisi gigi — klik di mana saja pada gigi</div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($kg as $code => [$label, $sym])
                        <button type="button" @click="tool='{{ $code }}'" :class="tool==='{{ $code }}' ? 'ring-2 ring-brand-500 bg-brand-50 text-brand-800' : 'ring-1 ring-slate-200 hover:bg-slate-50'" class="inline-flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-semibold">
                            @if(isset($mahkota[$code]))
                                <span class="size-3.5 rounded-sm border-[3px]" style="border-color: {{ $mahkota[$code] }}"></span>
                            @else
                                <span class="min-w-4 text-center font-mono text-[11px] font-black text-slate-800">{{ $sym }}</span>
                            @endif
                            {{ $label }}
                        </button>
                    @endforeach
                    <button type="button" @click="tool='hapus'" :class="tool==='hapus' ? 'ring-2 ring-rose-400 bg-rose-50 text-rose-700' : 'ring-1 ring-slate-200 hover:bg-slate-50'" class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold"><x-icon name="x" class="size-3.5" /> Hapus tanda</button>
                    <button type="button" @click="reset()" class="ml-auto inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50"><x-icon name="trash" class="size-3.5" /> Kosongkan</button>
                </div>
            </div>
        </div>
    @endif

    <div class="overflow-x-auto rounded-xl bg-slate-50/60 p-2 ring-1 ring-slate-100">
        <svg viewBox="0 0 664 262" class="mx-auto w-full min-w-[560px] max-w-3xl select-none" style="-webkit-print-color-adjust: exact; print-color-adjust: exact;" font-family="ui-sans-serif, system-ui, sans-serif">
            <line x1="332" y1="4" x2="332" y2="258" stroke="#cbd5e1" stroke-dasharray="3 3" />
            <line x1="4" y1="130" x2="660" y2="130" stroke="#cbd5e1" stroke-dasharray="3 3" />
            <text x="8" y="128" font-size="8" fill="#94a3b8">KANAN</text>
            <text x="656" y="128" font-size="8" fill="#94a3b8" text-anchor="end">KIRI</text>
            @foreach($teeth as [$n, $x, $y, $lbl])
                @php $t = $data[$n] ?? []; $ts = $t['s'] ?? []; $tk = $t['k'] ?? null; $cx = $x + $s / 2; $cy = $y + $s / 2; @endphp
                <g>
                    <text x="{{ $cx }}" y="{{ $lbl === 'atas' ? $y - 5 : $y + $s + 12 }}" text-anchor="middle" font-size="10" font-weight="700" fill="#64748b">{{ $n }}</text>
                    @foreach($shapes as $pos => $shape)
                        @php $p = $surf($n, $pos); @endphp
                        @if($editable)
                            <polygon points="{{ $pts($x, $y, $shape) }}" :fill="fill({{ $n }}, '{{ $p }}')" @click="klik({{ $n }}, '{{ $p }}')" fill="#ffffff" stroke="#94a3b8" stroke-width="1" class="cursor-pointer hover:opacity-70"><title>Gigi {{ $n }} · {{ \App\Models\Odontogram::namaPermukaan($n, $p) }}</title></polygon>
                        @else
                            <polygon points="{{ $pts($x, $y, $shape) }}" fill="{{ isset($ts[$p], $kp[$ts[$p]]) ? $kp[$ts[$p]][1] : '#ffffff' }}" stroke="#94a3b8" stroke-width="1" />
                        @endif
                    @endforeach
                    @if($editable)
                        <rect x="{{ $x + 1.5 }}" y="{{ $y + 1.5 }}" width="{{ $s - 3 }}" height="{{ $s - 3 }}" fill="none" stroke-width="3.5" :stroke="crown({{ $n }})" stroke="none" pointer-events="none" />
                        <text x="{{ $cx }}" y="{{ $cy + 1 }}" text-anchor="middle" dominant-baseline="central" :font-size="symSize({{ $n }})" font-weight="900" fill="#0f172a" stroke="#ffffff" stroke-width="3" paint-order="stroke" pointer-events="none" x-text="sym({{ $n }})"></text>
                    @else
                        @if(isset($mahkota[$tk]))
                            <rect x="{{ $x + 1.5 }}" y="{{ $y + 1.5 }}" width="{{ $s - 3 }}" height="{{ $s - 3 }}" fill="none" stroke-width="3.5" stroke="{{ $mahkota[$tk] }}" />
                        @elseif($tk && isset($kg[$tk]))
                            <text x="{{ $cx }}" y="{{ $cy + 1 }}" text-anchor="middle" dominant-baseline="central" font-size="{{ $symSize($kg[$tk][1]) }}" font-weight="900" fill="#0f172a" stroke="#ffffff" stroke-width="3" paint-order="stroke">{{ $kg[$tk][1] }}</text>
                        @endif
                    @endif
                </g>
            @endforeach
        </svg>
    </div>

    {{-- Temuan & indeks --}}
    <div class="mt-4 grid gap-4 md:grid-cols-3">
        <div class="md:col-span-2">
            <div class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Temuan</div>
            @if($editable)
                <div class="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                    <template x-for="r in temuan" :key="r.gigi">
                        <div class="flex gap-3 px-3 py-1.5 text-sm"><b class="w-8 font-mono text-brand-700" x-text="r.gigi"></b><span x-text="r.teks"></span></div>
                    </template>
                    <p x-show="!temuan.length" class="px-3 py-2 text-sm text-slate-400">Semua gigi dalam kondisi baik (belum ada tanda).</p>
                </div>
            @else
                @php $temuan = Odontogram::temuan($data); @endphp
                <div class="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                    @forelse($temuan as $r)
                        <div class="flex gap-3 px-3 py-1.5 text-sm"><b class="w-8 font-mono text-brand-700">{{ $r['gigi'] }}</b><span>{{ $r['teks'] }}</span></div>
                    @empty
                        <p class="px-3 py-2 text-sm text-slate-400">Semua gigi dalam kondisi baik.</p>
                    @endforelse
                </div>
            @endif
        </div>
        <div>
            <div class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Indeks</div>
            @php $dmf = Odontogram::dmf($data); @endphp
            <div class="space-y-2 rounded-xl p-3 text-sm ring-1 ring-slate-200">
                <div class="flex justify-between"><span>DMF-T <span class="text-xs text-slate-400">(gigi tetap)</span></span>
                    <b @if($editable) x-text="`${dmf.D}-${dmf.M}-${dmf.F} = ${dmf.DMF}`" @endif>{{ "{$dmf['D']}-{$dmf['M']}-{$dmf['F']} = {$dmf['DMF']}" }}</b></div>
                <div class="flex justify-between"><span>def-t <span class="text-xs text-slate-400">(gigi sulung)</span></span>
                    <b @if($editable) x-text="`${dmf.d}-${dmf.e}-${dmf.f} = ${dmf.def}`" @endif>{{ "{$dmf['d']}-{$dmf['e']}-{$dmf['f']} = {$dmf['def']}" }}</b></div>
                <p class="text-[11px] leading-snug text-slate-400">D/d karies · M/e hilang · F/f ditambal</p>
            </div>
        </div>
    </div>
</div>
