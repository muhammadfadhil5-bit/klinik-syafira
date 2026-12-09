@php
    $set = fn ($k) => old('setelan.'.$k, $outlet->exists ? $outlet->setelan($k) : (\App\Models\Outlet::SETELAN[$k] ?? null));
    $kr = fn ($l, $k) => $outlet->exists ? (($outlet->kredensialTersimpan($l))[$k] ?? '') : '';
    $tabs = ['profil' => ['Profil & Layanan', 'building'], 'operasional' => ['Operasional', 'wallet'], 'integrasi' => ['Integrasi BPJS & SATUSEHAT', 'refresh']];
@endphp
<x-layouts.app :title="$outlet->exists ? 'Setelan Outlet '.$outlet->kode : 'Tambah Outlet'">
    <x-page-header :title="$outlet->exists ? 'Outlet '.$outlet->kode.' — '.$outlet->nama : 'Tambah Outlet'"
                   :subtitle="$outlet->exists ? $outlet->profilLayanan().' · '.$outlet->layananLabel() : 'Outlet baru di bawah organisasi; data pasien & transaksi terpisah per outlet.'">
        <x-slot:actions><a href="{{ route('outlet.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Semua Outlet</a></x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ $outlet->exists ? route('outlet.update', $outlet) : route('outlet.store') }}" class="card max-w-4xl" x-data="{ tab: @js(array_key_exists($tab, $tabs) ? $tab : 'profil'), ri: @js((bool) old('rawat_inap', $outlet->rawat_inap)) }">
        @csrf @if($outlet->exists) @method('PUT') @endif
        <input type="hidden" name="tab" :value="tab">
        <div class="flex gap-1 overflow-x-auto border-b border-slate-100 px-3 pt-3">
            @foreach($tabs as $k => [$l, $i])
                <button type="button" @click="tab='{{ $k }}'" :class="tab==='{{ $k }}' ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-700'"
                        class="flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-semibold"><x-icon :name="$i" class="size-4" /> {{ $l }}</button>
            @endforeach
        </div>

        {{-- Profil --}}
        <div x-show="tab==='profil'" class="card-body grid gap-4 sm:grid-cols-2">
            <x-field name="kode" label="Kode outlet" :value="$outlet->kode" required maxlength="5"
                     hint="Awalan nomor RM, registrasi, resep, invoice (mis. B-000123). Terkunci setelah ada data." />
            <x-field name="nama" label="Nama outlet / klinik" :value="$outlet->nama" required />
            <x-field name="jenis_klinik" label="Jenis klinik" type="select" :options="\App\Models\Outlet::JENIS" :value="$outlet->jenis_klinik" required
                     hint="Pratama: pelayanan medik dasar. Utama: pelayanan medik spesialistik." />
            <div>
                <span class="label">Jenis layanan</span>
                <label class="mt-2 flex items-center gap-2 text-sm font-medium"><input type="hidden" name="rawat_inap" value="0">
                    <input type="checkbox" name="rawat_inap" value="1" x-model="ri" class="size-4 rounded border-slate-300 text-brand-600"> Menyediakan rawat inap</label>
                <p class="hint">Tanpa centang = rawat jalan saja.</p>
            </div>
            <div x-show="ri" x-cloak><x-field name="kapasitas_tt" label="Kapasitas tempat tidur" type="number" min="1" :value="$outlet->kapasitas_tt" /></div>
            <x-field name="alamat" label="Alamat" type="textarea" :value="$outlet->alamat" class="sm:col-span-2" />
            <x-field name="telepon" label="Telepon" :value="$outlet->telepon" />
            <x-field name="email" label="Email" type="email" :value="$outlet->email" />
            <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="size-4 rounded border-slate-300 text-brand-600" @checked(old('is_active', $outlet->is_active ?? true))> Outlet aktif (dapat dibuka petugas)</label>
        </div>

        {{-- Operasional --}}
        <div x-show="tab==='operasional'" x-cloak class="card-body grid gap-4 sm:grid-cols-2">
            <x-field name="setelan[biaya_admin]" label="Biaya administrasi per kunjungan (Rp)" type="number" min="0" :value="$set('biaya_admin')" required />
            <div class="grid grid-cols-2 gap-3">
                <x-field name="setelan[jam_buka]" label="Jam buka" type="time" :value="$set('jam_buka')" />
                <x-field name="setelan[jam_tutup]" label="Jam tutup" type="time" :value="$set('jam_tutup')" />
            </div>
            <x-field name="setelan[catatan_invoice]" label="Catatan di kwitansi" :value="$set('catatan_invoice')" class="sm:col-span-2" />
            <div class="sm:col-span-2">
                <span class="label">Modul aktif di outlet ini</span>
                <div class="mt-2 grid gap-2 sm:grid-cols-3">
                    @foreach(['bpjs' => ['Bridging PCare BPJS', 'Pendaftaran & kunjungan ke PCare'], 'jkn' => ['Antrean Online Mobile JKN', 'WS antrean dipanggil Mobile JKN'], 'satusehat' => ['SATUSEHAT', 'Kirim data FHIR ke Kemenkes']] as $m => [$l, $d])
                        <label class="flex items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm"><input type="hidden" name="setelan[modul_{{ $m }}]" value="0">
                            <input type="checkbox" name="setelan[modul_{{ $m }}]" value="1" class="mt-0.5 size-4 rounded border-slate-300 text-brand-600" @checked(old('setelan.modul_'.$m, $outlet->exists ? $outlet->modul($m) : true))>
                            <span><span class="block font-semibold text-slate-800">{{ $l }}</span><span class="text-xs text-slate-500">{{ $d }}</span></span></label>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Integrasi --}}
        <div x-show="tab==='integrasi'" x-cloak class="card-body space-y-6">
            <div class="flex gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                <x-icon name="shield" class="mt-0.5 size-5 shrink-0" />
                <div>Setiap outlet adalah faskes tersendiri dengan kredensial sendiri. Nilai disimpan <b>terenkripsi</b> (APP_KEY) dan kolom rahasia tidak pernah ditampilkan kembali — kosongkan untuk mempertahankan nilai lama.
                    @if($outlet->exists && $outlet->isBawaan()) Outlet bawaan ini juga memakai kredensial dari <code>.env</code> bila kolom di bawah kosong.@endif</div>
            </div>
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-sm font-bold text-slate-800">BPJS Kesehatan — PCare & Antrean</legend>
                <x-field name="kode_faskes_bpjs" label="Kode faskes BPJS" :value="$outlet->kode_faskes_bpjs" />
                <x-field name="kredensial[bpjs][mode]" label="Mode" type="select" :options="['' => '— ikuti bawaan —', 'simulasi' => 'Simulasi', 'dev' => 'Development', 'prod' => 'Produksi']" :value="$kr('bpjs', 'mode')" />
                <x-field name="kredensial[bpjs][cons_id]" label="Cons ID" :value="$kr('bpjs', 'cons_id')" autocomplete="off" />
                <x-field name="kredensial[bpjs][kd_aplikasi]" label="Kode aplikasi" :value="$kr('bpjs', 'kd_aplikasi')" placeholder="095" />
                @foreach(['secret_key' => 'Secret key', 'user_key' => 'User key'] as $k => $l)
                    <x-field :name="'kredensial[bpjs]['.$k.']'" :label="$l" type="password" autocomplete="new-password" :placeholder="$kr('bpjs', $k) ? '•••••• tersimpan' : 'belum diisi'" />
                @endforeach
                <x-field name="kredensial[bpjs][pcare_username]" label="Username PCare" :value="$kr('bpjs', 'pcare_username')" autocomplete="off" />
                <x-field name="kredensial[bpjs][pcare_password]" label="Password PCare" type="password" autocomplete="new-password" :placeholder="$kr('bpjs', 'pcare_password') ? '•••••• tersimpan' : 'belum diisi'" />
                <x-field name="kredensial[bpjs][jkn_username]" label="Username WS Antrean (Mobile JKN)" :value="$kr('bpjs', 'jkn_username')" autocomplete="off" />
                <x-field name="kredensial[bpjs][jkn_password]" label="Password WS Antrean" type="password" autocomplete="new-password" :placeholder="$kr('bpjs', 'jkn_password') ? '•••••• tersimpan' : 'belum diisi'" />
                @if($outlet->exists)
                    <div class="sm:col-span-2 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">URL WS Antrean yang didaftarkan ke BPJS untuk outlet ini:
                        <code class="font-semibold text-slate-800">{{ url('api/jkn/'.$outlet->kode) }}</code></div>
                @endif
            </fieldset>
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-sm font-bold text-slate-800">SATUSEHAT — Kemenkes</legend>
                <x-field name="ss_org_id" label="Organization ID" :value="$outlet->ss_org_id" />
                <x-field name="kredensial[satusehat][mode]" label="Mode" type="select" :options="['' => '— ikuti bawaan —', 'simulasi' => 'Simulasi', 'staging' => 'Staging', 'prod' => 'Produksi']" :value="$kr('satusehat', 'mode')" />
                <x-field name="kredensial[satusehat][client_id]" label="Client ID" :value="$kr('satusehat', 'client_id')" autocomplete="off" />
                <x-field name="kredensial[satusehat][client_secret]" label="Client secret" type="password" autocomplete="new-password" :placeholder="$kr('satusehat', 'client_secret') ? '•••••• tersimpan' : 'belum diisi'" />
            </fieldset>
        </div>

        <div class="flex items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
            <p class="text-xs text-slate-500">Semua tab tersimpan sekaligus.</p>
            <button class="btn btn-primary">{{ $outlet->exists ? 'Simpan Setelan Outlet' : 'Buat Outlet' }}</button>
        </div>
    </form>
</x-layouts.app>
