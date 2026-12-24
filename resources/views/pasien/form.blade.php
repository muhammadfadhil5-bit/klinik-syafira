@php
    $penjaminBpjs = $penjamins->where('jenis', 'bpjs')->pluck('id')->values();
    $opsi = fn (string $k) => collect(config("kepesertaan.{$k}"))->mapWithKeys(fn ($v) => [$v => $v])->prepend('—', '')->all();
    $tipe = fn (string $k) => config("kepesertaan.{$k}") ? 'select' : 'text';
    $kontak = $pasien->kontakDarurat;
    $kerja = $pasien->kontakPekerjaan;

    // Tab pertama yang berisi kesalahan validasi dari server
    $tabAwal = 1;
    foreach ($errors->keys() as $kunci) {
        $tabAwal = str_starts_with($kunci, 'kontak.') ? 2 : (str_starts_with($kunci, 'pekerjaan_kontak.') ? 3 : (str_starts_with($kunci, 'asuransi') ? 4 : 1));
        if ($tabAwal === 1) { break; }
    }

    $asuransiAwal = old('asuransi') !== null
        ? collect(old('asuransi'))->values()->map(fn ($a, $i) => ['penjamin_id' => (string) ($a['penjamin_id'] ?? ''), 'no_kartu' => $a['no_kartu'] ?? '', 'utama' => $i === (int) old('asuransi_utama', 0)])->all()
        : ($pasien->exists && $pasien->asuransis->isNotEmpty()
            ? $pasien->asuransis->map(fn ($a) => ['penjamin_id' => (string) $a->penjamin_id, 'no_kartu' => $a->no_kartu ?? '', 'utama' => (bool) $a->utama])->values()->all()
            : [['penjamin_id' => (string) ($pasien->penjamin_id ?: $penjamins->firstWhere('jenis', 'umum')?->id ?: $penjamins->first()?->id), 'no_kartu' => $pasien->no_kartu ?? '', 'utama' => true]]);

    $init = [
        'tab' => $tabAwal,
        'kewarganegaraan' => old('kewarganegaraan', $pasien->kewarganegaraan ?: 'WNI'),
        'nik' => (string) old('nik', $pasien->nik),
        'nikIbu' => (string) old('nik_ibu', $pasien->nik_ibu),
        'ihs' => (string) old('ihs_number', $pasien->ihs_number),
        'paspor' => (string) old('paspor', $pasien->paspor),
        'ktpSama' => session()->hasOldInput() ? (bool) (int) old('ktp_sama_domisili') : (bool) ($pasien->exists ? $pasien->ktp_sama_domisili : true),
        'faskesIni' => session()->hasOldInput() ? (bool) (int) old('faskes_ini') : (bool) $pasien->faskes_ini,
        'statusBpjs' => (string) old('status_bpjs', $pasien->status_bpjs),
        'asuransi' => $asuransiAwal,
        'penjaminIds' => $penjamins->pluck('id')->map(fn ($i) => (string) $i)->values(),
        'bpjsIds' => $penjaminBpjs->map(fn ($i) => (string) $i)->values(),
        'kodeFaskes' => \App\Models\Outlet::aktif()->kode_faskes_bpjs,
        'galatKartu' => collect($errors->get('asuransi.*.no_kartu'))->mapWithKeys(fn ($m, $k) => [(int) explode('.', $k)[1] => $m[0]])->all(),
    ];
    $centang = fn (string $nama, string $nilai) => in_array($nilai, (array) old($nama, $pasien->{$nama} ?? []), true);
@endphp
<x-layouts.app :title="$pasien->exists ? 'Ubah Kepesertaan' : 'Peserta Baru'" :hideErrors="true">
    <x-page-header :title="$pasien->exists ? 'Kepesertaan: ubah data peserta' : 'Kepesertaan: peserta baru'" :subtitle="$pasien->exists ? 'No. RM '.$pasien->no_rm : 'Nomor rekam medis dibuat otomatis setelah disimpan.'">
        <x-slot:actions><a href="{{ url()->previous() }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ $pasien->exists ? route('pasien.update', $pasien) : route('pasien.store') }}" id="form-kepesertaan" enctype="multipart/form-data" novalidate
          x-data="kepesertaan(@js($init))" @hasil-bpjs="terimaBpjs($event.detail)" @submit="kirim($event)">
        @csrf @if($pasien->exists) @method('PUT') @endif
        <input type="hidden" name="from" value="{{ $from }}">
        <input type="hidden" name="checkin" value="{{ $checkin ?? '' }}">

        <div class="mb-4 flex flex-wrap gap-2">
            @foreach([1 => 'Identitas', 2 => 'Kontak Darurat', 3 => 'Kontak Pekerjaan', 4 => 'Asuransi'] as $n => $judul)
                <button type="button" @click="pindah({{ $n }})" class="rounded-xl px-4 py-2 text-sm font-semibold ring-1 ring-slate-200"
                        :class="tab === {{ $n }} ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white text-slate-600 hover:bg-slate-50'">{{ $n }}. {{ $judul }}</button>
            @endforeach
        </div>
        <p x-show="pesan" x-cloak class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700 ring-1 ring-rose-200" x-text="pesan"></p>
        @if($errors->any())<p class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700 ring-1 ring-rose-200">Ada isian yang belum benar. Periksa tanda merah di tiap tab.</p>@endif

        @unless($pasien->exists)
            <div class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200"
                 x-data="{ daftar: [], async cek() {
                        const f = document.getElementById('form-kepesertaan'), isi = n => f.elements[n]?.value ?? '';
                        const q = new URLSearchParams({ nik: isi('nik'), nama: isi('nama'), tanggal_lahir: isi('tanggal_lahir'), from: isi('from') });
                        const r = await fetch(@js(route('pasien.mirip')) + '?' + q, { headers: { Accept: 'application/json' } });
                        this.daftar = r.ok ? await r.json() : [];
                    } }"
                 x-init="const f = document.getElementById('form-kepesertaan'); let t; ['input', 'change'].forEach(e => f.addEventListener(e, () => { clearTimeout(t); t = setTimeout(() => cek(), 500) })); $nextTick(() => cek())"
                 x-show="daftar.length || {{ $errors->has('pasien_mirip') ? 'true' : 'false' }}" x-cloak>
                <p class="font-bold">Pasien ini mungkin sudah terdaftar. Pakai data lama supaya riwayatnya tidak terpisah.</p>
                @error('pasien_mirip')<p class="mt-1">{{ $message }}</p>@enderror
                <ul class="mt-2 space-y-1">
                    <template x-for="p in daftar" :key="p.no_rm">
                        <li><a :href="p.url" class="font-semibold underline" x-text="p.nama + ' · RM ' + p.no_rm"></a>
                            <span x-text="' · ' + (p.lahir ?? 'tanggal lahir belum diisi') + (p.alamat ? ' · ' + p.alamat : '')"></span></li>
                    </template>
                </ul>
                <label class="mt-2 flex items-center gap-2 font-semibold"><input type="checkbox" name="bukan_pasien_sama" value="1" @checked(old('bukan_pasien_sama'))> Bukan orang yang sama, simpan sebagai pasien baru</label>
            </div>
        @endunless

        {{-- 1. Identitas --}}
        <div data-tab="1" x-show="tab === 1" class="card">
            <div class="card-head"><div class="card-title">Identitas peserta</div></div>
            <div class="card-body grid gap-4 sm:grid-cols-2">
                <x-field name="nama_kepala_keluarga" label="Nama kepala keluarga" :value="$pasien->nama_kepala_keluarga" hint="Sesuai Kartu Keluarga." />
                <x-field name="rk_no" label="RK #" :value="$pasien->rk_no" readonly class="[&_input]:bg-slate-100" />
                <x-field name="alamat_kk" label="Alamat (sesuai KK)" :value="$pasien->alamat_kk" class="sm:col-span-2" />

                <div class="sm:col-span-2 grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-field name="nik" label="NIK" required x-model="nik" inputmode="numeric" maxlength="16" :value="$pasien->nik" ::data-wajib="!wna && !nikIbu" hint="16 digit sesuai KTP." />
                        <div class="mt-2"><x-bpjs-cek model="nik" jenis="nik" compact on-result="this.$dispatch('hasil-bpjs', r)" /></div>
                    </div>
                    <x-foto-dokumen jenis="ktp" label="Foto KTP" :pasien="$pasien" />

                    <div>
                        <label class="label" for="f_jkn">Nomor JKN-KIS</label>
                        <input id="f_jkn" x-model="jkn" class="input" inputmode="numeric" maxlength="13" :disabled="!bpjsIds.length" placeholder="13 digit nomor kartu BPJS">
                        <div class="mt-2"><x-bpjs-cek model="jkn" jenis="kartu" compact on-result="this.$dispatch('hasil-bpjs', r)" /></div>
                    </div>
                    <x-foto-dokumen jenis="kis" label="Foto KIS" :pasien="$pasien" />

                    <div class="flex items-center gap-3">
                        <input type="hidden" name="faskes_ini" :value="faskesIni ? 1 : 0">
                        <label class="inline-flex items-center gap-2 text-sm font-semibold"><input type="checkbox" x-model="faskesIni" class="rounded text-brand-600"> Faskes ini? (Ya)</label>
                    </div>
                    <div>
                        <label class="label" for="f_status_bpjs">Status BPJS</label>
                        <input id="f_status_bpjs" name="status_bpjs" x-model="statusBpjs" readonly class="input bg-slate-100">
                    </div>
                </div>

                <div class="sm:col-span-2 grid gap-4 sm:grid-cols-3">
                    <div><span class="label">Prolanis</span>@foreach(config('kepesertaan.prolanis') as $v)<label class="mr-3 inline-flex items-center gap-1.5 text-sm"><input type="checkbox" name="prolanis[]" value="{{ $v }}" class="rounded text-brand-600" @checked($centang('prolanis', $v))> {{ $v }}</label>@endforeach</div>
                    <div><span class="label">Penyakit menular</span>@foreach(config('kepesertaan.penyakit_menular') as $v)<label class="mr-3 inline-flex items-center gap-1.5 text-sm"><input type="checkbox" name="penyakit_menular[]" value="{{ $v }}" class="rounded text-brand-600" @checked($centang('penyakit_menular', $v))> {{ $v }}</label>@endforeach</div>
                    <div class="sm:col-span-3"><span class="label">PRB</span>@foreach(config('kepesertaan.prb') as $v)<label class="mr-4 inline-flex items-center gap-1.5 text-sm"><input type="checkbox" name="prb[]" value="{{ $v }}" class="rounded text-brand-600" @checked($centang('prb', $v))> {{ $v }}</label>@endforeach</div>
                </div>

                <x-foto-dokumen jenis="foto" label="Foto peserta" :pasien="$pasien" />
                <div class="sm:col-span-2">
                    <label class="label" for="f_ihs">SATUSEHAT ID</label>
                    <input id="f_ihs" x-model="ihs" readonly class="input bg-slate-100" placeholder="Terisi dari tombol Cari IHS ID">
                    <input type="hidden" name="ihs_number" :value="ihs">
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="ihsMuat" @click="cariIhs('nik')">Get IHS ID (NIK)</button>
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="ihsMuat" @click="cariIhs('nik_ibu')">Get IHS ID (NIK Ibu)</button>
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="ihsMuat" @click="cariIhs('nama')">Cari IHS ID (nama, tgl lahir, jenis kelamin)</button>
                    </div>
                    <p class="mt-2 text-sm text-rose-600" x-show="ihsPesan" x-text="ihsPesan" x-cloak></p>
                    <ul class="mt-2 space-y-1" x-show="ihsHasil.length" x-cloak>
                        <template x-for="h in ihsHasil" :key="h.ihs">
                            <li class="flex flex-wrap items-center gap-2 text-sm">
                                <span class="font-mono" x-text="h.ihs"></span><span x-text="h.nama || ''"></span><span class="text-slate-400" x-text="h.lahir || ''"></span>
                                <button type="button" class="btn btn-primary btn-sm" @click="ihs = h.ihs; ihsHasil = []; ihsPesan = ''">Pakai</button>
                            </li>
                        </template>
                    </ul>
                    <p class="hint">Hanya mencari. Mendaftarkan pasien baru ke SATUSEHAT belum tersedia di aplikasi ini.</p>
                </div>

                <x-field name="nama" label="Nama lengkap" :value="$pasien->nama" required data-wajib class="sm:col-span-2" />
                <x-field name="tempat_lahir" label="Tempat lahir" :value="$pasien->tempat_lahir" />
                <x-field name="tanggal_lahir" label="Tanggal lahir" type="dob" :value="$pasien->tanggal_lahir?->format('Y-m-d')" required data-wajib />
                <div>
                    <span class="label">Jenis kelamin <span class="text-rose-500">*</span></span>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach(['L' => 'Laki-laki', 'P' => 'Perempuan'] as $k => $v)
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2.5 text-sm ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:font-semibold has-checked:text-brand-700 has-checked:ring-brand-400">
                                <input type="radio" name="jenis_kelamin" value="{{ $k }}" class="text-brand-600 focus:ring-brand-500" @if($loop->first) data-wajib @endif @checked(old('jenis_kelamin', $pasien->jenis_kelamin) == $k)> {{ $v }}
                            </label>
                        @endforeach
                    </div>
                    @error('jenis_kelamin')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <x-field name="golongan_darah" label="Golongan darah" type="select" :value="$pasien->golongan_darah" :options="$opsi('golongan_darah')" />
                    <x-field name="rhesus" label="Rhesus" type="select" :value="$pasien->rhesus" :options="$opsi('rhesus')" />
                </div>
                <x-field name="status_keluarga" label="Status di keluarga" :type="$tipe('status_keluarga')" :options="$opsi('status_keluarga')" :value="$pasien->status_keluarga" />
                <x-field name="pekerjaan" label="Pekerjaan" :type="$tipe('pekerjaan')" :options="$opsi('pekerjaan')" :value="$pasien->pekerjaan" />

                <x-field name="alamat" label="Alamat domisili" type="textarea" :value="$pasien->alamat" required data-wajib class="sm:col-span-2" />
                <div class="grid grid-cols-2 gap-2">
                    <x-field name="alamat_rt" label="RT" :value="$pasien->alamat_rt" />
                    <x-field name="alamat_rw" label="RW" :value="$pasien->alamat_rw" />
                </div>
                <x-wilayah name="kelurahan_kode" label="Kelurahan/Desa" :value="$pasien->kelurahan_kode" />
                <x-field name="kode_pos" label="Kode pos" :value="$pasien->kode_pos" inputmode="numeric" />

                <div class="sm:col-span-2">
                    <input type="hidden" name="ktp_sama_domisili" :value="ktpSama ? 1 : 0">
                    <label class="inline-flex items-center gap-2 text-sm font-semibold"><input type="checkbox" x-model="ktpSama" class="rounded text-brand-600"> Alamat KTP sama dengan domisili</label>
                </div>
                <div x-show="!ktpSama" x-cloak class="sm:col-span-2 grid gap-4 sm:grid-cols-2">
                    <x-field name="ktp_alamat" label="Alamat KTP" type="textarea" :value="$pasien->ktp_alamat" class="sm:col-span-2" />
                    <div class="grid grid-cols-2 gap-2">
                        <x-field name="ktp_rt" label="RT" :value="$pasien->ktp_rt" />
                        <x-field name="ktp_rw" label="RW" :value="$pasien->ktp_rw" />
                    </div>
                    <x-wilayah name="ktp_kelurahan_kode" label="Kelurahan/Desa (KTP)" :value="$pasien->ktp_kelurahan_kode" />
                    <x-field name="ktp_kode_pos" label="Kode pos (KTP)" :value="$pasien->ktp_kode_pos" inputmode="numeric" />
                </div>

                <x-field name="telepon_rumah" label="Telepon" :value="$pasien->telepon_rumah" inputmode="tel" />
                <x-field name="telepon" label="HP" :value="$pasien->telepon" inputmode="tel" />
                <x-field name="email" label="Email" type="email" :value="$pasien->email" />
                <x-field name="pendidikan" label="Pendidikan terakhir" :type="$tipe('pendidikan')" :options="$opsi('pendidikan')" :value="$pasien->pendidikan" />
                <x-field name="status_nikah" label="Status perkawinan" type="select" :value="$pasien->status_nikah" :options="$opsi('status_nikah')" />
                <x-field name="agama" label="Agama" type="select" :value="$pasien->agama" :options="$opsi('agama')" />

                <div>
                    <span class="label">Kewarganegaraan <span class="text-rose-500">*</span></span>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach(['WNI' => 'WNI', 'WNA' => 'WNA'] as $k => $v)
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2.5 text-sm ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:font-semibold has-checked:text-brand-700 has-checked:ring-brand-400">
                                <input type="radio" name="kewarganegaraan" value="{{ $k }}" x-model="kewarganegaraan" class="text-brand-600 focus:ring-brand-500"> {{ $v }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div x-show="wna" x-cloak>
                    <x-field name="negara" label="Negara penerbit paspor (3 huruf)" :value="$pasien->negara" maxlength="3" placeholder="mis. SGP" ::data-wajib="wna" />
                </div>
                <div x-show="wna" x-cloak>
                    <x-field name="paspor" label="No. Paspor / KITAS" x-model="paspor" :value="$pasien->paspor" placeholder="mis. SGP123456" ::data-wajib="wna && !nik"
                             hint="3 huruf kode negara + nomor. Wajib bila WNA tanpa NIK." />
                </div>
                <x-field name="etnis" label="Etnis" :value="$pasien->etnis" />
                <x-field name="no_kk" label="No. KK" :value="$pasien->no_kk" inputmode="numeric" maxlength="16" />
                <x-foto-dokumen jenis="kk" label="Foto KK" :pasien="$pasien" />

                <x-field name="nik_ayah" label="NIK ayah" :value="$pasien->nik_ayah" inputmode="numeric" maxlength="16" />
                <x-field name="nama_ayah" label="Nama ayah" :value="$pasien->nama_ayah" />
                <div>
                    <x-field name="nik_ibu" label="NIK ibu" x-model="nikIbu" :value="$pasien->nik_ibu" inputmode="numeric" maxlength="16" ::data-wajib="!wna && !nik" hint="Wajib untuk bayi/anak yang belum punya NIK." />
                </div>
                <x-field name="nama_ibu" label="Nama ibu" :value="$pasien->nama_ibu" />
                <div x-show="!nik && nikIbu" x-cloak>
                    <x-field name="urutan_kelahiran" label="Urutan kelahiran" type="number" :value="$pasien->urutan_kelahiran" min="0" max="9" ::data-wajib="!nik && nikIbu" hint="0 bila tidak kembar, 1, 2, dan seterusnya." />
                </div>
            </div>
        </div>

        {{-- 2. Kontak darurat --}}
        <div data-tab="2" x-show="tab === 2" x-cloak class="card">
            <div class="card-head"><div class="card-title">Kontak darurat</div></div>
            <div class="card-body grid gap-4 sm:grid-cols-2">
                <x-field name="kontak[nama]" label="Nama" :value="$kontak?->nama" required data-wajib class="sm:col-span-2" />
                <div>
                    <span class="label">Jenis kelamin <span class="text-rose-500">*</span></span>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach(['L' => 'Laki-laki', 'P' => 'Perempuan'] as $k => $v)
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2.5 text-sm ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:font-semibold has-checked:text-brand-700 has-checked:ring-brand-400">
                                <input type="radio" name="kontak[jenis_kelamin]" value="{{ $k }}" class="text-brand-600 focus:ring-brand-500" @if($loop->first) data-wajib @endif @checked(old('kontak.jenis_kelamin', $kontak?->jenis_kelamin) == $k)> {{ $v }}
                            </label>
                        @endforeach
                    </div>
                    @error('kontak.jenis_kelamin')<p class="error">{{ $message }}</p>@enderror
                </div>
                <x-field name="kontak[golongan_darah]" label="Golongan darah" type="select" :value="$kontak?->golongan_darah" :options="$opsi('golongan_darah')" />
                <x-field name="kontak[alamat]" label="Alamat domisili" type="textarea" :value="$kontak?->alamat" class="sm:col-span-2" />
                <div class="grid grid-cols-2 gap-2">
                    <x-field name="kontak[rt]" label="RT" :value="$kontak?->rt" />
                    <x-field name="kontak[rw]" label="RW" :value="$kontak?->rw" />
                </div>
                <x-wilayah name="kontak[kelurahan_kode]" label="Kelurahan/Desa" :value="$kontak?->kelurahan_kode" />
                <x-field name="kontak[kode_pos]" label="Kode pos" :value="$kontak?->kode_pos" inputmode="numeric" />
                <x-field name="kontak[telepon]" label="Telepon" :value="$kontak?->telepon" inputmode="tel" />
                <x-field name="kontak[hp]" label="HP" :value="$kontak?->hp" required data-wajib inputmode="tel" />
                <x-field name="kontak[hubungan]" label="Hubungan" :type="$tipe('hubungan')" :options="$opsi('hubungan')" :value="$kontak?->hubungan" required data-wajib />
            </div>
        </div>

        {{-- 3. Kontak pekerjaan --}}
        <div data-tab="3" x-show="tab === 3" x-cloak class="card">
            <div class="card-head"><div class="card-title">Kontak pekerjaan</div></div>
            <div class="card-body grid gap-4 sm:grid-cols-2">
                <x-field name="pekerjaan_kontak[pemberi_kerja]" label="Nama pemberi kerja" :type="$tipe('pemberi_kerja')" :options="$opsi('pemberi_kerja')" :value="$kerja?->pemberi_kerja" class="sm:col-span-2" />
                <x-field name="pekerjaan_kontak[alamat]" label="Alamat" type="textarea" :value="$kerja?->alamat" class="sm:col-span-2" />
                <x-field name="pekerjaan_kontak[telepon]" label="No. telepon" :value="$kerja?->telepon" inputmode="tel" />
                <x-field name="pekerjaan_kontak[email]" label="Email" type="email" :value="$kerja?->email" />
                <x-field name="pekerjaan_kontak[nomor_karyawan]" label="Nomor karyawan" :value="$kerja?->nomor_karyawan" />
                <x-field name="pekerjaan_kontak[departemen]" label="Departemen" :value="$kerja?->departemen" />
                <x-field name="pekerjaan_kontak[posisi]" label="Posisi" :value="$kerja?->posisi" />
                <x-field name="pekerjaan_kontak[lokasi_kerja]" label="Lokasi kerja" :value="$kerja?->lokasi_kerja" />
            </div>
        </div>

        {{-- 4. Asuransi --}}
        <div data-tab="4" x-show="tab === 4" x-cloak class="card">
            <div class="card-head"><div class="card-title">Asuransi / cara bayar</div>
                <button type="button" class="btn btn-secondary btn-sm" @click="tambahAsuransi()"><x-icon name="plus" class="size-4" /> Asuransi</button>
            </div>
            <div class="card-body space-y-3">
                @error('asuransi')<p class="error">{{ $message }}</p>@enderror
                @error('asuransi_utama')<p class="error">{{ $message }}</p>@enderror
                <template x-for="(a, i) in asuransi" :key="i">
                    <div class="grid items-start gap-3 rounded-xl p-3 ring-1 ring-slate-200 sm:grid-cols-[1fr_1fr_auto_auto]">
                        <div>
                            <label class="label">Penjamin</label>
                            <select :name="'asuransi[' + i + '][penjamin_id]'" x-model="a.penjamin_id" class="input">
                                @foreach($penjamins as $pj)<option value="{{ $pj->id }}">{{ $pj->nama }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label">No. kartu</label>
                            <input :name="'asuransi[' + i + '][no_kartu]'" x-model="a.no_kartu" class="input" inputmode="numeric">
                            <p class="error" x-show="galatKartu[i]" x-text="galatKartu[i]"></p>
                        </div>
                        <label class="mt-7 inline-flex items-center gap-2 text-sm font-semibold"><input type="radio" name="asuransi_utama" :value="i" :checked="a.utama" @change="jadikanUtama(i)" class="text-brand-600"> Utama</label>
                        <button type="button" class="btn btn-ghost btn-sm mt-6 text-rose-600" x-show="asuransi.length > 1" @click="hapusAsuransi(i)" title="Hapus"><x-icon name="x" class="size-4" /></button>
                    </div>
                </template>
                <p class="hint">Asuransi utama dipakai untuk BPJS dan kasir. Pilih tepat satu.</p>
            </div>
        </div>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ url()->previous() }}" class="btn btn-secondary">Batal</a>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary" x-show="tab > 1" x-cloak @click="pindah(tab - 1)">&lt; Halaman sebelumnya</button>
                <button type="button" class="btn btn-primary" x-show="tab < 4" @click="pindah(tab + 1)">Halaman selanjutnya &gt;</button>
                <template x-if="tab === 4">
                    <span class="flex flex-wrap gap-2">
                        <button type="submit" name="cetak" value="1" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Submit &amp; Print</button>
                        <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Submit</button>
                    </span>
                </template>
            </div>
        </div>
    </form>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('kepesertaan', (init) => ({
                ...init,
                pesan: '',
                ihsMuat: false, ihsPesan: '', ihsHasil: [],
                async cariIhs(mode) {
                    const nilai = (n) => (this.$root.querySelector('[name=\'' + n + '\']') || {}).value || '';
                    const jk = this.$root.querySelector('[name=\'jenis_kelamin\']:checked');
                    this.ihsMuat = true; this.ihsPesan = ''; this.ihsHasil = [];
                    try {
                        const r = await fetch(@js(route('lookup.ihs')), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ mode, nik: this.nik, nik_ibu: this.nikIbu, nama: nilai('nama'), tanggal_lahir: nilai('tanggal_lahir'), jenis_kelamin: jk ? jk.value : null }),
                        });
                        const j = await r.json();
                        this.ihsHasil = j.hasil || [];
                        this.ihsPesan = j.ok ? (this.ihsHasil.length ? '' : j.pesan) : (j.pesan || 'Gagal mencari IHS ID.');
                        if (j.ok && this.ihsHasil.length === 1) { this.ihs = this.ihsHasil[0].ihs; this.ihsHasil = []; }
                    } catch (e) { this.ihsPesan = 'Tidak bisa menghubungi server.'; }
                    this.ihsMuat = false;
                },
                get wna() { return this.kewarganegaraan === 'WNA'; },
                get jkn() { const r = this.asuransi.find(a => this.bpjsIds.includes(String(a.penjamin_id))); return r ? r.no_kartu : ''; },
                set jkn(v) {
                    let r = this.asuransi.find(a => this.bpjsIds.includes(String(a.penjamin_id)));
                    if (!r) { r = { penjamin_id: this.bpjsIds[0], no_kartu: '', utama: false }; this.asuransi.push(r); }
                    r.no_kartu = v;
                },
                tambahAsuransi() { this.asuransi.push({ penjamin_id: this.penjaminIds[0], no_kartu: '', utama: false }); },
                hapusAsuransi(i) {
                    const utama = this.asuransi[i].utama;
                    this.asuransi.splice(i, 1);
                    if (utama && this.asuransi.length) this.asuransi[0].utama = true;
                },
                jadikanUtama(i) { this.asuransi.forEach((a, n) => a.utama = n === i); },
                cekTab(n) {
                    const panel = this.$root.querySelector('[data-tab="' + n + '"]');
                    let salah = null;
                    panel.querySelectorAll('[data-wajib]').forEach(el => {
                        if (salah || el.getAttribute('data-wajib') === 'false' || el.offsetParent === null) return;
                        const kosong = el.type === 'radio' ? !panel.querySelector('[name="' + el.name + '"]:checked') : !String(el.value || '').trim();
                        if (kosong) salah = el;
                    });
                    if (n === 4 && !this.asuransi.some(a => a.utama)) { this.pesan = 'Pilih tepat satu asuransi utama.'; return false; }
                    if (salah) { this.pesan = 'Lengkapi isian bertanda * di tab ini.'; this.$nextTick(() => salah.focus()); return false; }
                    this.pesan = '';
                    return true;
                },
                pindah(n) {
                    if (n > this.tab) { for (let t = this.tab; t < n; t++) { if (!this.cekTab(t)) { this.tab = t; return; } } }
                    this.pesan = '';
                    this.tab = n;
                },
                kirim(e) {
                    for (let t = 1; t <= 4; t++) { if (!this.cekTab(t)) { this.tab = t; e.preventDefault(); return; } }
                },
                terimaBpjs(r) {
                    const f = this.$root;
                    const isi = (nama, nilai) => { const el = f.elements[nama]; if (nilai && el && !el.value) { el.value = nilai; el.dispatchEvent(new Event('input')); } };
                    isi('nama', r.nama); isi('tanggal_lahir', r.tglLahir); isi('telepon', r.noHP);
                    if (r.nik && !this.nik) { this.nik = r.nik; }
                    if (r.sex) { const rb = f.querySelector('[name=jenis_kelamin][value=' + r.sex + ']'); if (rb && !f.querySelector('[name=jenis_kelamin]:checked')) rb.checked = true; }
                    if (r.noKartu && !this.jkn && this.bpjsIds.length) this.jkn = r.noKartu;
                    this.faskesIni = !!(r.kdProvider && this.kodeFaskes && String(r.kdProvider) === String(this.kodeFaskes));
                    this.statusBpjs = (r.aktif ? 'AKTIF' : 'TIDAK AKTIF') + (r.ketAktif ? ' (' + r.ketAktif + ')' : '') +
                        ', terdaftar di FKTP ' + (r.kdProvider || '-') + ' - ' + (r.provider || '-') + (this.faskesIni ? '' : ', tidak terdaftar di FKTP ini');
                },
            }));
            Alpine.data('fotoDokumen', (awal) => ({
                src: awal, hapus: false, kamera: false, pesan: '', aliran: null,
                dariBerkas(e) {
                    const f = e.target.files[0];
                    if (!f) return;
                    if (f.size > {{ (int) config('kepesertaan.dokumen_maks_kb') }} * 1024) { this.pesan = 'Ukuran foto maksimal {{ (int) config('kepesertaan.dokumen_maks_kb') / 1024 }} MB.'; e.target.value = ''; return; }
                    this.pesan = ''; this.hapus = false; this.src = URL.createObjectURL(f);
                },
                async bukaKamera() {
                    try {
                        this.aliran = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                        this.kamera = true;
                        this.$nextTick(() => { this.$refs.video.srcObject = this.aliran; });
                    } catch (e) { this.pesan = 'Kamera tidak dapat dibuka. Pakai tombol Cari untuk mengunggah berkas.'; }
                },
                ambil() {
                    const v = this.$refs.video, c = document.createElement('canvas');
                    c.width = v.videoWidth; c.height = v.videoHeight;
                    c.getContext('2d').drawImage(v, 0, 0);
                    c.toBlob(b => {
                        const berkas = new File([b], 'foto.jpg', { type: 'image/jpeg' });
                        const dt = new DataTransfer(); dt.items.add(berkas);
                        this.$refs.berkas.files = dt.files;
                        this.src = URL.createObjectURL(berkas); this.hapus = false;
                        this.tutupKamera();
                    }, 'image/jpeg', 0.85);
                },
                tutupKamera() { this.aliran?.getTracks().forEach(t => t.stop()); this.aliran = null; this.kamera = false; },
                hapusFoto() { this.$refs.berkas.value = ''; this.src = null; this.hapus = true; },
            }));
            Alpine.data('wilayahPilih', (kode, label, url) => ({
                kode: kode || '', teks: label || '', items: [], buka: false,
                async cari() {
                    this.kode = '';
                    if (this.teks.trim().length < 3) { this.items = []; this.buka = false; return; }
                    const r = await fetch(url + '?q=' + encodeURIComponent(this.teks.trim()), { headers: { Accept: 'application/json' } });
                    this.items = r.ok ? await r.json() : []; this.buka = true;
                },
                pilih(w) { this.kode = w.kode; this.teks = w.label; this.buka = false; },
            }));
        });
    </script>
</x-layouts.app>
