<x-layouts.app :title="$pasien->exists ? 'Ubah Pasien' : 'Pasien Baru'" :hideErrors="true">
    <x-page-header :title="$pasien->exists ? 'Ubah Data Pasien' : 'Registrasi Pasien Baru'" :subtitle="$pasien->exists ? 'No. RM '.$pasien->no_rm : 'Nomor rekam medis dibuat otomatis setelah disimpan.'">
        <x-slot:actions><a href="{{ url()->previous() }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ $pasien->exists ? route('pasien.update', $pasien) : route('pasien.store') }}" id="form-pasien">
        @csrf @if($pasien->exists) @method('PUT') @endif
        <input type="hidden" name="from" value="{{ $from }}">
        <div class="grid gap-6 xl:grid-cols-3">
            <div class="card xl:col-span-2">
                <div class="card-head"><div class="card-title">Identitas pasien</div></div>
                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <x-field name="nama" label="Nama lengkap" :value="$pasien->nama" required class="sm:col-span-2" />
                    <x-field name="nik" label="NIK" :value="$pasien->nik" maxlength="16" inputmode="numeric" hint="16 digit sesuai KTP/KK." />
                    <div>
                        <span class="label">Jenis kelamin <span class="text-rose-500">*</span></span>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach(['L' => 'Laki-laki', 'P' => 'Perempuan'] as $k => $v)
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2.5 text-sm ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:font-semibold has-checked:text-brand-700 has-checked:ring-brand-400">
                                    <input type="radio" name="jenis_kelamin" value="{{ $k }}" class="text-brand-600 focus:ring-brand-500" @checked(old('jenis_kelamin', $pasien->jenis_kelamin) == $k)> {{ $v }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <x-field name="tempat_lahir" label="Tempat lahir" :value="$pasien->tempat_lahir" />
                    <x-field name="tanggal_lahir" label="Tanggal lahir" type="date" :value="$pasien->tanggal_lahir?->format('Y-m-d')" required :max="date('Y-m-d')" />
                    <x-field name="agama" label="Agama" type="select" :value="$pasien->agama" :options="['' => '—'] + array_combine($a = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu'], $a)" />
                    <x-field name="status_nikah" label="Status pernikahan" type="select" :value="$pasien->status_nikah" :options="['' => '—'] + array_combine($a = ['Belum Menikah', 'Menikah', 'Cerai Hidup', 'Cerai Mati'], $a)" />
                    <x-field name="pekerjaan" label="Pekerjaan" :value="$pasien->pekerjaan" />
                    <x-field name="telepon" label="No. HP / WhatsApp" :value="$pasien->telepon" inputmode="tel" />
                    <x-field name="alamat" label="Alamat" type="textarea" :value="$pasien->alamat" class="sm:col-span-2" />
                </div>
            </div>
            <div class="space-y-6">
                <div class="card">
                    <div class="card-head"><div class="card-title">Penjamin</div></div>
                    <div class="card-body space-y-4">
                        <x-field name="penjamin_id" label="Cara bayar" type="select" :value="$pasien->penjamin_id" :options="$penjamins->pluck('nama', 'id')" required />
                        <div x-data="{ noKartu: @js(old('no_kartu', $pasien->no_kartu)) }">
                            <label class="label" for="f_no_kartu">No. kartu (BPJS / asuransi)</label>
                            <input id="f_no_kartu" name="no_kartu" x-model="noKartu" class="input @error('no_kartu') input-error @enderror" inputmode="numeric">
                            @error('no_kartu')<p class="error">{{ $message }}</p>@enderror
                            <div class="mt-2">
                                <x-bpjs-cek model="noKartu" compact on-fill="const f = document.getElementById('form-pasien'); const set = (n, v) => { if (v && f.elements[n] && !f.elements[n].value) f.elements[n].value = v }; set('nama', r.nama); set('nik', r.nik); set('tanggal_lahir', r.tglLahir); set('telepon', r.noHP); if (r.sex) f.querySelector(`[name=jenis_kelamin][value=${r.sex}]`).checked = true; const bpjs = [...f.elements['penjamin_id'].options].find(o => /bpjs/i.test(o.text)); if (bpjs) f.elements['penjamin_id'].value = bpjs.value;" />
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-head"><div class="card-title">Info medis</div></div>
                    <div class="card-body space-y-4">
                        <x-field name="golongan_darah" label="Golongan darah" type="select" :value="$pasien->golongan_darah" :options="['' => 'Tidak diketahui', 'A' => 'A', 'B' => 'B', 'AB' => 'AB', 'O' => 'O']" />
                        <x-field name="alergi" label="Riwayat alergi" :value="$pasien->alergi" placeholder="mis. Amoxicillin, seafood" />
                        <x-field name="riwayat_penyakit" label="Riwayat penyakit dahulu" type="textarea" :value="$pasien->riwayat_penyakit" placeholder="mis. DM tipe 2 sejak 2019, operasi usus buntu 2015" />
                        <x-field name="riwayat_keluarga" label="Riwayat penyakit keluarga" type="textarea" :value="$pasien->riwayat_keluarga" placeholder="mis. Ayah hipertensi" />
                    </div>
                </div>
                <button class="btn btn-primary w-full py-3"><x-icon name="check" class="size-4" /> {{ $pasien->exists ? 'Simpan Perubahan' : ($from === 'pendaftaran' ? 'Simpan & Lanjut Daftar Poli' : 'Simpan Pasien') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
