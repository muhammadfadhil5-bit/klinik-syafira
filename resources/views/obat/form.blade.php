<x-layouts.app :title="$obat->exists ? 'Ubah Obat' : 'Tambah Obat'" :hideErrors="true">
    <x-page-header :title="$obat->exists ? 'Ubah Data Obat' : 'Tambah Obat Baru'">
        <x-slot:actions><a href="{{ route('obat.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>
    <form method="POST" action="{{ $obat->exists ? route('obat.update', $obat) : route('obat.store') }}" class="card max-w-3xl">
        @csrf @if($obat->exists) @method('PUT') @endif
        <div class="card-body grid gap-4 sm:grid-cols-2">
            <x-field name="kode" label="Kode obat" :value="$obat->kode" required />
            <x-field name="nama" label="Nama obat" :value="$obat->nama" required />
            <x-field name="kategori" label="Kategori" :value="$obat->kategori" list="kategori-list" placeholder="mis. Analgesik" />
            <x-field name="kandungan" label="Kandungan" :value="$obat->kandungan" placeholder="mis. Amoxicillin" hint="Kandungan, dosis, dan bentuk dipakai kasir untuk mencari merek pengganti." />
            <x-field name="dosis" label="Dosis" :value="$obat->dosis" placeholder="mis. 500 mg" />
            <x-field name="bentuk" label="Bentuk sediaan" type="select" :value="$obat->bentuk" :options="['' => '— belum diisi —'] + array_combine($b = ['Tablet', 'Kapsul', 'Sirup', 'Sirup kering', 'Tetes', 'Salep', 'Krim', 'Injeksi', 'Supositoria', 'Inhaler', 'Lainnya'], $b)" />
            <x-field name="kfa_kode" label="Kode KFA" :value="$obat->kfa_kode" placeholder="mis. 93000000" hint="Kamus Farmasi & Alkes Kemenkes — wajib untuk kirim resep ke SATUSEHAT." />
            <datalist id="kategori-list">@foreach(['Analgesik', 'Antibiotik', 'Antihistamin', 'Antasida', 'Vitamin', 'Antihipertensi', 'Antidiabetes', 'Obat Batuk', 'Salep / Topikal', 'Lainnya'] as $k)<option value="{{ $k }}">@endforeach</datalist>
            <x-field name="satuan" label="Satuan" type="select" :value="$obat->satuan" required :options="array_combine($s = ['Tablet', 'Kapsul', 'Botol', 'Tube', 'Sachet', 'Ampul', 'Vial', 'Strip', 'Pcs'], $s)" />
            <x-field name="harga_beli" label="Harga beli (Rp)" type="number" min="0" :value="$obat->harga_beli + 0" required />
            <x-field name="harga_jual" label="Harga jual (Rp)" type="number" min="0" :value="$obat->harga_jual + 0" required />
            <x-field name="stok_minimal" label="Stok minimal" type="number" min="0" :value="$obat->stok_minimal" required hint="Peringatan muncul bila stok ≤ nilai ini." />
            <x-field name="expired_at" label="Tanggal kedaluwarsa" type="date" :value="$obat->expired_at?->format('Y-m-d')" />
            @unless($obat->exists)
                <x-field name="stok_awal" label="Stok awal" type="number" min="0" value="0" hint="Tercatat sebagai mutasi masuk." />
            @else
                <div class="rounded-xl bg-slate-50 p-3 text-sm">Stok saat ini: <b>{{ $obat->stok }} {{ $obat->satuan }}</b><br><a href="{{ route('obat.kartu-stok', $obat) }}" class="text-xs font-semibold text-brand-600 hover:underline">Ubah stok lewat kartu stok →</a></div>
            @endunless
            <label class="flex items-center gap-2 self-end pb-2 text-sm font-medium"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="size-4 rounded border-slate-300 text-brand-600" @checked(old('is_active', $obat->is_active))> Obat aktif (bisa diresepkan)</label>
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary">Simpan</button></div>
    </form>
</x-layouts.app>
