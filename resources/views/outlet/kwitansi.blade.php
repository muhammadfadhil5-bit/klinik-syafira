<x-layouts.app title="Pengaturan Kwitansi">
    <x-page-header title="Pengaturan Kwitansi" />
    <div class="grid gap-4 lg:grid-cols-2" x-data="{ kertas: @js(old('kertas', $isi['kertas'])), judul: @js(old('judul', $isi['judul'])), logo: @js((bool) old('logo', $isi['logo'])),
            kop: @js(old('kop', $isi['kop'])), catatan: @js(old('catatan', $isi['catatan'])), penanda: @js(old('penanda', $isi['penanda'])) }">
        <form method="POST" action="{{ route('kwitansi.update') }}" class="card h-fit">
            @csrf @method('PUT')
            <div class="card-head"><div class="card-title">{{ $outlet->nama }}</div></div>
            <div class="card-body space-y-4">
                <div>
                    <span class="label">Ukuran kertas</span>
                    <div class="flex gap-4 text-sm font-medium">
                        @foreach(['A4', 'A5'] as $ukuran)
                            <label class="flex items-center gap-2"><input type="radio" name="kertas" value="{{ $ukuran }}" x-model="kertas"> {{ $ukuran }}</label>
                        @endforeach
                    </div>
                </div>
                <div><label class="label">Judul</label><input name="judul" maxlength="30" x-model="judul" class="input" placeholder="KWITANSI"></div>
                <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="logo" value="0"><input type="checkbox" name="logo" value="1" x-model="logo" class="size-4 rounded border-slate-300 text-brand-600"> Tampilkan logo</label>
                <div><label class="label">Keterangan tambahan di kop</label><input name="kop" maxlength="255" x-model="kop" class="input" placeholder="mis. nomor izin klinik, email"></div>
                <div><label class="label">Catatan bawah</label><input name="catatan" maxlength="255" x-model="catatan" class="input"></div>
                <div><label class="label">Penanda tangan</label><input name="penanda" maxlength="40" x-model="penanda" class="input" placeholder="Kasir"></div>
                <p class="hint">Nama, alamat, telepon, dan file logo diambil dari Setelan Outlet. Data pasien dan biaya selalu terisi otomatis.</p>
            </div>
            <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary">Simpan</button></div>
        </form>

        <div class="card h-fit">
            <div class="card-head"><div class="card-title">Contoh tampilan</div><span class="text-xs text-slate-400" x-text="'Kertas ' + kertas"></span></div>
            <div class="card-body">
                <div class="mx-auto rounded-lg border border-slate-200 bg-white p-5 text-xs shadow-sm" :class="kertas === 'A5' ? 'max-w-xs text-[10px]' : 'max-w-md'">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2">
                            @if($klinik['logo'])<img src="{{ $klinik['logo'] }}" alt="Logo" class="h-8 w-auto max-w-20 object-contain" x-show="logo">@endif
                            <div>
                                <div class="font-extrabold text-brand-700">{{ $klinik['nama'] }}</div>
                                <div class="text-slate-500">{{ $klinik['alamat'] }}<br>{{ $klinik['telepon'] }}</div>
                                <div class="text-slate-500" x-show="kop" x-text="kop"></div>
                            </div>
                        </div>
                        <div class="text-right"><div class="text-base font-black" x-text="judul || 'KWITANSI'"></div><div class="font-mono text-slate-500">INV-CONTOH</div></div>
                    </div>
                    <div class="mt-3 rounded bg-slate-50 p-2">Pasien: <b>Nama Pasien</b> · Poli Umum</div>
                    <div class="mt-3 flex justify-between border-b border-slate-800 pb-1 font-bold"><span>Uraian</span><span>Jumlah (Rp)</span></div>
                    <div class="flex justify-between py-1"><span>Jasa konsultasi dokter</span><span>40.000</span></div>
                    <div class="flex justify-between py-1"><span>Administrasi</span><span>5.000</span></div>
                    <div class="flex justify-between border-t border-slate-800 pt-1 font-black"><span>Dibayar pasien</span><span>Rp 45.000</span></div>
                    <div class="mt-4 flex items-end justify-between gap-3 text-slate-500">
                        <div x-text="catatan"></div>
                        <div class="text-center"><div x-text="penanda || 'Kasir'"></div><div class="mt-6 font-bold text-slate-700">Nama Petugas</div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
