{{-- Check-in pasien booking: nomor antrean tetap, skrining diisi sekarang. --}}
<form method="POST" action="{{ route('pendaftaran.checkin', $k) }}" class="card"
      x-data="{
        pasien: @js(['id' => $k->pasien->id, 'no_rm' => $k->pasien->no_rm, 'nama' => $k->pasien->nama, 'jk' => $k->pasien->jenis_kelamin, 'umur' => $k->pasien->umur, 'umur_tahun' => $k->pasien->tanggal_lahir?->age]),
        penjamin: '{{ old('penjamin_id', $k->penjamin_id) }}',
        kartu: @js($k->pasien->kartuBpjs()),
        bpjsIds: @js($penjamins->where('jenis', 'bpjs')->pluck('id')->values()),
        get isBpjs() { return this.bpjsIds.includes(Number(this.penjamin)) },
        skriningDiisi: {{ old('skrining_visual') ? 'true' : 'false' }},
        visualGawat: {{ old('skrining_visual') == 3 ? 'true' : 'false' }},
      }">
    @csrf
    <div class="card-head">
        <div class="card-title">Check-in booking</div>
        <a href="{{ $urlTutup ?? route('pendaftaran.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-700">Batal</a>
    </div>
    <div class="card-body space-y-4">
        @error('checkin')<p class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ $message }}</p>@enderror
        {{-- Hanya untuk petugas: halaman booking publik tidak boleh menampilkan data pasien lain --}}
        @php($mirip = $k->pasien->sumber_data === 'booking_online' ? \App\Models\Pasien::mirip($k->pasien->nik, $k->pasien->nama, $k->pasien->tanggal_lahir?->toDateString())->where('id', '!=', $k->pasien_id) : collect())
        @if($mirip->isNotEmpty())
            <div id="pasien-mirip-checkin" class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                <p class="font-bold">Pasien booking online ini mungkin sudah punya data lama. Periksa sebelum check-in.</p>
                <ul class="mt-1 space-y-1">
                    @foreach($mirip as $p)
                        <li><a href="{{ route('pasien.show', $p) }}" target="_blank" class="font-semibold underline">{{ $p->nama }} · RM {{ $p->no_rm }}</a>
                            · {{ $p->tanggal_lahir?->translatedFormat('d M Y') ?? 'tanggal lahir belum diisi' }}{{ $p->alamat ? ' · '.$p->alamat : '' }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="flex items-center gap-3 rounded-xl bg-indigo-50 p-3 ring-1 ring-indigo-200">
            <span class="rounded-lg bg-{{ $k->poli->warna }}-100 px-2 py-1 font-mono text-lg font-extrabold text-{{ $k->poli->warna }}-700">{{ $k->kode_antrian }}</span>
            <div class="min-w-0 flex-1">
                <div class="truncate font-bold text-slate-800">{{ $k->pasien->nama }}</div>
                <div class="text-xs text-slate-500">RM {{ $k->pasien->no_rm }} · {{ $k->poli->nama }} · {{ $k->dokter->nama }}</div>
                <div class="text-xs text-indigo-700">Kode booking <b class="font-mono">{{ $k->kode_booking }}</b></div>
            </div>
        </div>
        <x-field name="penjamin_id" label="Cara bayar" type="select" :options="$penjamins->pluck('nama', 'id')->all()" :value="$k->penjamin_id" required x-model="penjamin" />
        <div x-show="isBpjs" x-cloak class="rounded-xl bg-emerald-50/60 p-3 ring-1 ring-emerald-100">
            <div class="mb-2 text-xs text-emerald-900">No. kartu BPJS: <b class="font-mono" x-text="kartu || 'belum diisi'"></b></div>
            <x-bpjs-cek pasien-id="pasien.id" auto="isBpjs" on-result="if (r.noKartu) kartu = r.noKartu" compact />
        </div>
        <x-field name="keluhan" label="Keluhan utama" type="textarea" rows="2" :value="$k->keluhan" />
        @include('pendaftaran.skrining')
    </div>
    <div class="border-t border-slate-100 p-5">
        <button class="btn btn-primary w-full py-3" :disabled="!skriningDiisi"><x-icon name="ticket" class="size-4" /> Check-in & Cetak Antrean</button>
    </div>
</form>
