@php
    $set = fn ($k) => old('setelan.'.$k, $outlet->exists ? $outlet->setelan($k) : (\App\Models\Outlet::SETELAN[$k] ?? null));
    $kr = fn ($l, $k) => $outlet->exists ? (($outlet->kredensialTersimpan($l))[$k] ?? '') : '';
    $tabs = ['profil' => ['Profil & Layanan', 'building'], 'operasional' => ['Operasional', 'wallet'], 'integrasi' => ['Integrasi BPJS & SATUSEHAT', 'refresh'], 'hibrid' => ['Hibrid Cloud', 'database']];
    $sinkron ??= ['tertunda' => 0, 'terakhir' => null, 'gagal' => 0, 'galat' => null, 'tarik' => null, 'tarik_dilewati' => 0];
@endphp
<x-layouts.app :title="$outlet->exists ? 'Setelan Outlet '.$outlet->kode : 'Tambah Outlet'">
    <x-page-header :title="$outlet->exists ? 'Outlet '.$outlet->kode.' — '.$outlet->nama : 'Tambah Outlet'"
                   :subtitle="$outlet->exists ? $outlet->profilLayanan().' · '.$outlet->layananLabel() : 'Outlet baru di bawah organisasi; data pasien & transaksi terpisah per outlet.'">
        <x-slot:actions><a href="{{ route('outlet.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Semua Outlet</a></x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ $outlet->exists ? route('outlet.update', $outlet) : route('outlet.store') }}" enctype="multipart/form-data" class="card max-w-4xl" x-data="{ tab: @js(array_key_exists($tab, $tabs) ? $tab : 'profil'),
                     layanan: @js(array_values((array) old('layanan', $outlet->layanan ?? \App\Models\Outlet::PAKET_LAYANAN[$outlet->jenis_klinik ?? 'pratama']))),
                     paket: @js(\App\Models\Outlet::PAKET_LAYANAN),
                     get ri() { return this.layanan.includes('rawat_inap') } }">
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
                     @change="if (confirm('Terapkan paket layanan bawaan ' + $event.target.selectedOptions[0].text + '? Centang layanan dapat diubah lagi.')) layanan = [...paket[$event.target.value]]"
                     hint="Pratama: pelayanan medik dasar. Utama: pelayanan medik spesialistik. Apotek: penjualan bebas (POS) & memasok obat ke outlet klinik. Memilih jenis mencentang paket layanan bawaannya." />
            <div x-show="ri" x-cloak><x-field name="kapasitas_tt" label="Kapasitas tempat tidur" type="number" min="1" :value="$outlet->kapasitas_tt" /></div>
            <div class="sm:col-span-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="label">Layanan yang tersedia</span>
                    <span class="text-xs text-slate-500"><b x-text="layanan.length"></b> layanan dipilih</span>
                </div>
                <input type="hidden" name="layanan_form" value="1">
                <div class="mt-2 grid gap-4 sm:grid-cols-3">
                    @foreach(collect(\App\Models\Outlet::LAYANAN)->groupBy(fn ($v) => $v[2], true) as $grup => $daftar)
                        <div>
                            <div class="mb-1.5 text-xs font-bold uppercase tracking-wider text-slate-400">{{ $grup }}</div>
                            <div class="space-y-1.5">
                                @foreach($daftar as $kode => [$label, $ket])
                                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-200 p-2 text-sm has-checked:border-brand-300 has-checked:bg-brand-50/60">
                                        <input type="checkbox" name="layanan[]" value="{{ $kode }}" x-model="layanan" class="mt-0.5 size-4 rounded border-slate-300 text-brand-600">
                                        <span><span class="font-semibold">{{ $label }}</span>
                                            @if(in_array($kode, ['homecare', 'telemedisin', 'tindakan_bedah'], true))<span class="ml-1 rounded bg-slate-100 px-1 text-[10px] font-semibold text-slate-500">penanda</span>@endif
                                            <span class="block text-[11px] text-slate-500">{{ $ket }}</span></span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="hint">Centang mengaktifkan modulnya: rawat inap, poli eksekutif, gigi (odontogram), imunisasi, farmasi (resep & stok), laboratorium & radiologi (order dokter, hasil, cetak), IGD (triase 5 level, papan pasien, waktu tanggap), persalinan / VK (partograf, kala I–IV, bayi lahir), fisioterapi (program terapi, sesi langsung ke kasir), MCU (paket, rombongan perusahaan, surat hasil), ambulans (armada, penugasan, waktu tanggap, tagihan per km). Spesialis & KIA cukup dibuat sebagai poli. Layanan bertanda "penanda" baru tampil di profil outlet; modulnya menyusul.</p>
                @error('layanan')<p class="error">{{ $message }}</p>@enderror
            </div>
            <x-field name="alamat" label="Alamat" type="textarea" :value="$outlet->alamat" class="sm:col-span-2" />
            <x-field name="telepon" label="Telepon" :value="$outlet->telepon" />
            <x-field name="email" label="Email" type="email" :value="$outlet->email" />
            <div class="sm:col-span-2" x-data="{ pratinjau: @js($outlet->logoUrl()), hapus: false }">
                <span class="label">Logo outlet</span>
                <div class="mt-1 flex items-center gap-4">
                    <div class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-50 ring-1 ring-slate-200">
                        <template x-if="pratinjau && !hapus"><img :src="pratinjau" alt="Logo" class="size-full object-contain"></template>
                        <template x-if="!pratinjau || hapus"><x-icon name="heart" class="size-6 text-slate-300" /></template>
                    </div>
                    <div class="min-w-0 space-y-1.5">
                        <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm"
                               @change="const f = $event.target.files[0]; if (f) { pratinjau = URL.createObjectURL(f); hapus = false }">
                        @if($outlet->logo_path)
                            <label class="flex items-center gap-2 text-xs text-rose-600"><input type="hidden" name="hapus_logo" value="0"><input type="checkbox" name="hapus_logo" value="1" x-model="hapus" class="size-3.5 rounded border-slate-300"> Hapus logo</label>
                        @endif
                    </div>
                </div>
                <p class="hint">PNG/JPG/WebP, maks. 1 MB. Tampil di sidebar, halaman login, layar antrean, invoice, kartu pasien, dan cetakan lain. Disarankan persegi dengan latar transparan.</p>
                @error('logo')<p class="error">{{ $message }}</p>@enderror
            </div>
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
            @if($outlet->isApotek())
                <x-field name="setelan[markup_apotek]" label="Markup harga ke outlet klinik (%)" type="number" min="0" max="100" step="0.01" :value="$set('markup_apotek')" class="sm:col-span-2"
                         hint="Harga obat yang dipesan outlet klinik = HPP apotek + markup ini. Isi 0 bila obat dipindahkan seharga HPP. Ditetapkan manajemen pusat." />
            @endif
            <label class="flex items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm sm:col-span-2"><input type="hidden" name="setelan[asesmen_wajib]" value="0">
                <input type="checkbox" name="setelan[asesmen_wajib]" value="1" class="mt-0.5 size-4 rounded border-slate-300 text-brand-600" @checked(old('setelan.asesmen_wajib', $outlet->exists ? (bool) $outlet->setelan('asesmen_wajib') : true))>
                <span><span class="font-semibold">Asesmen awal wajib lengkap</span><span class="block text-xs text-slate-500">Pemeriksaan tidak dapat diselesaikan sebelum item wajib asesmen awal terisi (disarankan untuk akreditasi).</span></span></label>
            <div class="rounded-xl border border-slate-200 p-3 sm:col-span-2">
                <label class="flex items-center gap-2 text-sm font-semibold"><input type="hidden" name="setelan[modul_booking]" value="0">
                    <input type="checkbox" name="setelan[modul_booking]" value="1" class="size-4 rounded border-slate-300 text-brand-600" @checked(old('setelan.modul_booking', $outlet->exists ? $outlet->modul('booking') : true))> Booking online pasien</label>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <x-field name="setelan[booking_maks_hari]" label="Booking maksimal (hari ke depan)" type="number" min="1" max="90" :value="$set('booking_maks_hari')" />
                    @if($outlet->exists)
                        <div><span class="label">Tautan booking pasien</span><input readonly value="{{ route('booking.form', $outlet->kode) }}" class="input font-mono text-xs" onclick="this.select()"><p class="hint">Bagikan lewat WhatsApp, Instagram, atau Google Maps.</p></div>
                    @endif
                </div>
            </div>
            <div class="sm:col-span-2">
                <span class="label">Modul aktif di outlet ini</span>
                <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach(['bpjs' => ['P-Care aktif (Bridging PCare BPJS)', 'Pendaftaran & kunjungan ke PCare'], 'antrol' => ['Antrol aktif', 'Laporkan antrean loket ke BPJS'], 'jkn' => ['Antrean Online Mobile JKN', 'WS antrean dipanggil Mobile JKN'], 'satusehat' => ['SATUSEHAT', 'Kirim data FHIR ke Kemenkes']] as $m => [$l, $d])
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
                <legend class="mb-2 text-sm font-bold text-slate-800">BPJS Kesehatan — P-Care</legend>
                <x-field name="kode_faskes_bpjs" label="Provider ID" hint="Kode faskes BPJS" :value="$outlet->kode_faskes_bpjs" />
                <div><span class="label">Versi P-Care</span><input readonly value="4.0" class="input bg-slate-50"><p class="hint">Tetap. SIKLINIK memakai endpoint pcare-rest.</p></div>
                <x-field name="kredensial[bpjs][pcare_username]" label="Username" hint="Username PCare" :value="$kr('bpjs', 'pcare_username')" autocomplete="off" />
                <x-field name="kredensial[bpjs][pcare_password]" label="Password" hint="Password PCare" type="password" autocomplete="new-password" :placeholder="$kr('bpjs', 'pcare_password') ? '•••••• tersimpan' : 'belum diisi'" />
                <x-field name="kredensial[bpjs][cons_id]" label="Consumer ID" hint="Cons ID" :value="$kr('bpjs', 'cons_id')" autocomplete="off" />
                <x-field name="kredensial[bpjs][secret_key]" label="Consumer Secret" hint="Secret key" type="password" autocomplete="new-password" :placeholder="$kr('bpjs', 'secret_key') ? '•••••• tersimpan' : 'belum diisi'" />
                <x-field name="kredensial[bpjs][user_key]" label="PCare User Key" hint="User key" type="password" autocomplete="new-password" :placeholder="$kr('bpjs', 'user_key') ? '•••••• tersimpan' : 'belum diisi'" />
                <x-field name="kredensial[bpjs][pcare_url]" label="PCare API URL" hint="Kosongkan untuk memakai URL bawaan sesuai Mode" :value="$kr('bpjs', 'pcare_url')" placeholder="https://" autocomplete="off" />
                <p class="sm:col-span-2 text-xs text-slate-500">Centang <b>P-Care aktif</b> ada di tab Operasional → Modul aktif (Bridging PCare BPJS).</p>
            </fieldset>
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-sm font-bold text-slate-800">BPJS Kesehatan — Antrol (WS Antrean FKTP, klinik melapor ke BPJS)</legend>
                <x-field name="kredensial[bpjs][antrol_user_key]" label="Antrol User Key" hint="Berbeda dengan PCare User Key. Kosong = memakai PCare User Key." type="password" autocomplete="new-password" :placeholder="$kr('bpjs', 'antrol_user_key') ? '•••••• tersimpan' : 'belum diisi'" />
                <x-field name="kredensial[bpjs][antrol_url]" label="Antrol API URL" hint="Kosongkan untuk memakai URL bawaan sesuai Mode" :value="$kr('bpjs', 'antrol_url')" placeholder="https://" autocomplete="off" />
                <p class="sm:col-span-2 text-xs text-slate-500">Centang <b>Antrol aktif</b> (laporkan antrean loket ke BPJS) ada di tab Operasional → Modul aktif.</p>
            </fieldset>
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-sm font-bold text-slate-800">BPJS Kesehatan — Pengaturan SIKLINIK</legend>
                <x-field name="kredensial[bpjs][mode]" label="Mode" type="select" :options="['' => '— ikuti bawaan —', 'simulasi' => 'Simulasi', 'dev' => 'Development', 'prod' => 'Produksi']" :value="$kr('bpjs', 'mode')" />
                <x-field name="kredensial[bpjs][kd_aplikasi]" label="Kode aplikasi" :value="$kr('bpjs', 'kd_aplikasi')" placeholder="095" />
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

        {{-- Hibrid cloud --}}
        <div x-show="tab==='hibrid'" x-cloak class="card-body space-y-5" x-data="{ hibrid: @js((bool) old('setelan.hibrid', $outlet->isHibrid())) }">
            <div class="flex gap-3 rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-900 ring-1 ring-sky-200">
                <x-icon name="info" class="mt-0.5 size-5 shrink-0" />
                <div>Outlet hibrid memakai <b>server lokal</b> di klinik: pendaftaran, pemeriksaan, farmasi, kasir, dan rawat inap tetap berjalan walau cloud atau internet bermasalah.
                    Perubahan data dicatat ke antrean sinkron dan dikirim ke pusat begitu koneksi pulih, sehingga laporan owner tetap lengkap.
                    Outlet yang tidak hibrid tetap bekerja langsung di cloud seperti biasa.</div>
            </div>
            <label class="flex items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm has-checked:border-brand-300 has-checked:bg-brand-50/60"><input type="hidden" name="setelan[hibrid]" value="0">
                <input type="checkbox" name="setelan[hibrid]" value="1" x-model="hibrid" class="mt-0.5 size-4 rounded border-slate-300 text-brand-600">
                <span><span class="font-semibold">Aktifkan hibrid cloud (server lokal) untuk outlet ini</span>
                    <span class="block text-xs text-slate-500">Saat diaktifkan, token koneksi server lokal dibuat otomatis. Mematikan hibrid mencabut token sehingga server lokal tidak dapat lagi mengirim data.</span></span></label>

            @if(session('token_sinkron'))
                <div class="rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900 ring-1 ring-emerald-200">
                    <div class="font-semibold">Token koneksi server lokal — salin sekarang, token hanya ditampilkan sekali.</div>
                    <input readonly value="{{ session('token_sinkron') }}" class="input mt-2 font-mono text-xs" onclick="this.select()">
                </div>
            @endif

            @if($outlet->exists)
                <div x-show="hibrid" class="grid gap-4 sm:grid-cols-3">
                    <div class="rounded-xl border border-slate-200 p-3 text-sm"><span class="label">Token koneksi</span>
                        <div class="font-semibold text-slate-800">{{ $outlet->sinkron_token_at ? 'Dibuat '.$outlet->sinkron_token_at->translatedFormat('d M Y H:i') : 'Belum ada (dibuat saat disimpan)' }}</div>
                        @if($outlet->sinkron_token)
                            <label class="mt-2 flex items-center gap-2 text-xs text-rose-600"><input type="checkbox" name="token_baru" value="1" class="size-3.5 rounded border-slate-300"> Buat token baru (token lama langsung tidak berlaku)</label>
                        @endif
                    </div>
                    <div class="rounded-xl border border-slate-200 p-3 text-sm"><span class="label">Antrean sinkron di server ini</span>
                        <div class="font-semibold text-slate-800">{{ number_format($sinkron['tertunda']) }} data menunggu dikirim</div>
                        @if($sinkron['gagal'])<div class="mt-1 text-xs text-rose-600">{{ number_format($sinkron['gagal']) }} belum berhasil: {{ $sinkron['galat'] }}</div>@endif</div>
                    <div class="rounded-xl border border-slate-200 p-3 text-sm"><span class="label">Terakhir diterima pusat</span>
                        <div class="font-semibold text-slate-800">{{ $sinkron['terakhir'] ? \Illuminate\Support\Carbon::parse($sinkron['terakhir'])->translatedFormat('d M Y H:i') : '—' }}</div>
                        <div class="mt-1 text-xs text-slate-500">Master ditarik: {{ $sinkron['tarik'] ? \Illuminate\Support\Carbon::parse($sinkron['tarik'])->translatedFormat('d M Y H:i') : '—' }}
                            @if($sinkron['tarik_dilewati'])<span class="text-rose-600">· {{ number_format($sinkron['tarik_dilewati']) }} dilewati</span>@endif</div></div>
                    <div class="sm:col-span-3 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
                        <div class="mb-1 font-semibold text-slate-800">Isi <code>.env</code> server lokal outlet {{ $outlet->kode }}:</div>
                        <pre class="overflow-x-auto font-mono text-xs leading-relaxed">KLINIK_PERAN=outlet
OUTLET_KODE={{ $outlet->kode }}
KLINIK_PUSAT_URL={{ url('/') }}
KLINIK_SINKRON_TOKEN=&lt;token di atas&gt;
APP_KEY=&lt;sama dengan APP_KEY server pusat, agar kredensial BPJS / SATUSEHAT terbaca&gt;</pre>
                        <p class="hint">Server ini berperan <b>{{ config('klinik.peran') }}</b>. Server lokal mengirim antrean ke pusat setiap menit lewat penjadwal (<code>php artisan schedule:work</code> atau Task Scheduler / cron <code>schedule:run</code>); bila cloud atau internet bermasalah, data tetap aman di antrean dan dikirim ulang otomatis. Kirim manual: <code>php artisan klinik:sinkron</code>. Data master (petugas, tarif, tindakan, poli, dokter, obat, setelan outlet) ditarik dari pusat setiap 5 menit; pasang server baru dengan <code>php artisan migrate</code> lalu <code>php artisan klinik:tarik-master</code>. Data master sebaiknya dinonaktifkan, bukan dihapus, karena penghapusan tidak diturunkan.</p>
                    </div>
                </div>
            @endif
        </div>

        <div class="flex items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
            <p class="text-xs text-slate-500">Semua tab tersimpan sekaligus.</p>
            <button class="btn btn-primary">{{ $outlet->exists ? 'Simpan Setelan Outlet' : 'Buat Outlet' }}</button>
        </div>
    </form>
</x-layouts.app>
