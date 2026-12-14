<x-layouts.app :title="'Harga Khusus — '.$kelompok->nama">
    @php
        $kolomPersen = $tipe === 'obat' ? 'persen_obat' : 'persen_tindakan';
        $persen = (float) $kelompok->{$kolomPersen};
    @endphp
    <x-page-header :title="'Harga Khusus — '.$kelompok->nama" :subtitle="'Kelompok tarif '.$kelompok->kode.' · dipakai penjamin: '.($penjamins->implode(', ') ?: '—')">
        <x-slot:actions><a href="{{ route('master.index', 'kelompok-tarif') }}" class="btn btn-secondary">Atur persen kelompok</a><a href="{{ route('master.index', 'penjamin') }}" class="btn btn-secondary">Penjamin</a></x-slot:actions>
    </x-page-header>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        @foreach(['tindakan' => 'Tindakan', 'obat' => 'Obat', 'konsul' => 'Konsultasi'] as $k => $l)
            <div class="card p-4">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $l }}</div>
                <div class="mt-1 text-xl font-black text-slate-800">{{ (float) $kelompok->{'persen_'.$k} > 0 ? '+' : '' }}{{ (float) $kelompok->{'persen_'.$k} }}%</div>
                <div class="text-xs text-slate-500">
                    @if($k === 'konsul') dari tarif konsul dokter @else dari tarif umum · {{ (int) ($jumlahKhusus[$k] ?? 0) }} harga khusus @endif
                </div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                @foreach(['tindakan' => 'Tindakan', 'obat' => 'Obat'] as $k => $l)
                    <a href="{{ route('kelompok-tarif.harga', [$kelompok, 'tipe' => $k]) }}" @class(['rounded-lg px-3 py-1.5', 'bg-white text-brand-700 shadow-sm' => $tipe === $k, 'text-slate-500' => $tipe !== $k])>{{ $l }}</a>
                @endforeach
            </div>
            <form class="relative max-w-sm flex-1">
                <input type="hidden" name="tipe" value="{{ $tipe }}">
                <x-icon name="search" class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                <input name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Cari kode / nama…">
            </form>
        </div>

        <form method="POST" action="{{ route('kelompok-tarif.harga.simpan', $kelompok) }}">
            @csrf @method('PUT')
            <input type="hidden" name="tipe" value="{{ $tipe }}">
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Kode</th><th>Nama</th><th class="text-right">Tarif umum</th><th class="text-right">Harga kelompok ({{ $persen > 0 ? '+' : '' }}{{ $persen }}%)</th><th class="w-48">Harga khusus</th></tr></thead>
                    <tbody>
                    @forelse($items as $item)
                        @php
                            $umum = (float) ($tipe === 'obat' ? $item->harga_jual : $item->tarif);
                            $nilaiKhusus = $khusus[$item->id] ?? null;
                        @endphp
                        <tr>
                            <td class="font-mono text-xs">{{ $item->kode }}</td>
                            <td>{{ $item->nama }}@if($tipe === 'obat')<span class="text-xs text-slate-400"> / {{ $item->satuan }}</span>@endif</td>
                            <td class="text-right">{{ rp($umum) }}</td>
                            <td @class(['text-right', 'text-slate-400 line-through' => $nilaiKhusus !== null])>{{ rp(max(0, round($umum * (1 + $persen / 100)))) }}</td>
                            <td><input type="number" min="0" step="any" name="harga[{{ $item->id }}]" value="{{ old('harga.'.$item->id, $nilaiKhusus !== null ? (float) $nilaiKhusus : '') }}" class="input py-1.5" placeholder="Ikuti persen"></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @error('harga.*')<p class="error px-4">{{ $message }}</p>@enderror
            <div class="flex items-center justify-between gap-3 border-t border-slate-100 p-4">
                <p class="hint">Kosongkan harga khusus agar item mengikuti persen kelompok. Harga di transaksi yang sudah tersimpan tidak berubah.</p>
                <button class="btn btn-primary">Simpan halaman ini</button>
            </div>
        </form>
        @if($items->hasPages())<div class="border-t border-slate-100 p-4">{{ $items->links() }}</div>@endif
    </div>
</x-layouts.app>
