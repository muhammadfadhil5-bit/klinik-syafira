<x-layouts.app :title="$pegawai->exists ? 'Ubah Pegawai' : 'Tambah Pegawai'" :hideErrors="true">
    <x-page-header :title="$pegawai->exists ? 'Ubah Pegawai' : 'Tambah Pegawai'">
        <x-slot:actions><a href="{{ route('erp.sdm.pegawai') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>
    <form method="POST" action="{{ $pegawai->exists ? route('erp.sdm.pegawai.update', $pegawai) : route('erp.sdm.pegawai.store') }}" class="card max-w-4xl">
        @csrf @if($pegawai->exists) @method('PUT') @endif
        <div class="card-body grid gap-4 sm:grid-cols-3">
            <x-field name="nama" label="Nama lengkap" :value="$pegawai->nama" required class="sm:col-span-2" />
            <x-field name="nip" label="NIP" :value="$pegawai->nip" />
            <x-field name="jabatan" label="Jabatan" :value="$pegawai->jabatan" required placeholder="mis. Perawat, Dokter Umum" />
            <x-field name="unit" label="Unit" :value="$pegawai->unit" placeholder="mis. Poli Umum, Farmasi" />
            <x-field name="status" label="Status" type="select" :options="\App\Models\Pegawai::STATUS" :value="$pegawai->status" required />
            <x-field name="tgl_masuk" label="Tanggal masuk" type="date" :value="$pegawai->tgl_masuk?->format('Y-m-d')" />
            <x-field name="user_id" label="Akun login" type="select" :options="['' => '— tidak ada —'] + $users->all()" :value="$pegawai->user_id" />
            <x-field name="dokter_id" label="Data dokter (jasa medis)" type="select" :options="['' => '— bukan dokter —'] + $dokters->all()" :value="$pegawai->dokter_id" hint="Jasa medis dokter ini ikut ke penggajian." />
            <x-field name="gaji_pokok" label="Gaji pokok / bulan" type="number" min="0" :value="$pegawai->gaji_pokok ?? 0" required />
            <x-field name="tunjangan" label="Tunjangan tetap / bulan" type="number" min="0" :value="$pegawai->tunjangan ?? 0" required />
            <x-field name="npwp" label="NPWP" :value="$pegawai->npwp" />
            <x-field name="no_str" label="No. STR" :value="$pegawai->no_str" />
            <x-field name="str_berlaku" label="STR berlaku s.d." type="date" :value="$pegawai->str_berlaku?->format('Y-m-d')" />
            <x-field name="sip_berlaku" label="SIP berlaku s.d." type="date" :value="$pegawai->sip_berlaku?->format('Y-m-d')" />
            <x-field name="telepon" label="Telepon" :value="$pegawai->telepon" />
            <x-field name="rekening" label="No. rekening gaji" :value="$pegawai->rekening" />
            <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="size-4 rounded border-slate-300 text-brand-600" @checked(old('is_active', $pegawai->is_active))> Pegawai aktif</label>
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary">Simpan</button></div>
    </form>
</x-layouts.app>
