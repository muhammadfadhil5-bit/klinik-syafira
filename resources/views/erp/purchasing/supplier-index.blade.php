<x-layouts.app title="Manajemen Supplier">
    @php
        $storeUrl = route('erp.supplier.store');
        $initForm = [
            'kode' => old('kode', ''),
            'nama' => old('nama', ''),
            'kontak' => old('kontak', ''),
            'telepon' => old('telepon', ''),
            'email' => old('email', ''),
            'npwp' => old('npwp', ''),
            'alamat' => old('alamat', ''),
            'termin_hari' => (int) old('termin_hari', 30),
            'lead_time_hari' => (int) old('lead_time_hari', 3),
            'is_active' => (bool) old('is_active', true),
        ];
        $initEditUrl = old('_edit_url', '');
    @endphp
    <div x-data="{
            modal: {{ $errors->any() ? 'true' : 'false' }},
            editUrl: @js($initEditUrl),
            form: @js($initForm),
            bukaBaru() {
                this.editUrl = '';
                this.form = { kode: '', nama: '', kontak: '', telepon: '', email: '', npwp: '', alamat: '', termin_hari: 30, lead_time_hari: 3, is_active: true };
                this.modal = true;
            },
            bukaUbah(s, url) {
                this.editUrl = url;
                this.form = {
                    kode: s.kode ?? '', nama: s.nama ?? '', kontak: s.kontak ?? '', telepon: s.telepon ?? '',
                    email: s.email ?? '', npwp: s.npwp ?? '', alamat: s.alamat ?? '',
                    termin_hari: s.termin_hari ?? 30, lead_time_hari: s.lead_time_hari ?? 3, is_active: !!s.is_active
                };
                this.modal = true;
            }
        }">
        <x-page-header title="Manajemen Supplier" subtitle="Master distributor/PBF beserta target lead time pengiriman, termin pembayaran, dan riwayat belanja.">
            @if(auth()->user()->hasRole('purchasing'))
                <x-slot:actions>
                    <button type="button" @click="bukaBaru()" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Supplier</button>
                </x-slot:actions>
            @endif
        </x-page-header>

        <form class="mb-4 flex flex-wrap gap-2">
            <input name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama supplier..." class="input max-w-xs">
            <button class="btn btn-secondary">Cari</button>
        </form>

        <div class="card overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kode / Supplier</th>
                        <th>Kontak</th>
                        <th class="text-right">Termin</th>
                        <th class="text-right">Lead Time</th>
                        <th class="text-right">PO Diterima</th>
                        <th class="text-right">Total Belanja</th>
                        <th>Status</th>
                        @if(auth()->user()->hasRole('purchasing'))<th></th>@endif
                    </tr>
                </thead>
                <tbody>
                @forelse($suppliers as $s)
                    <tr @class(['opacity-60' => ! $s->is_active])>
                        <td>
                            <div class="font-mono text-xs text-slate-500">{{ $s->kode }}</div>
                            <div class="font-semibold">{{ $s->nama }}</div>
                            @if($s->npwp)<div class="text-xs text-slate-400">NPWP: {{ $s->npwp }}</div>@endif
                        </td>
                        <td class="text-sm">
                            @if($s->kontak)<div class="font-medium text-slate-700">{{ $s->kontak }}</div>@endif
                            <div class="text-xs text-slate-500">{{ collect([$s->telepon, $s->email])->filter()->join(' · ') ?: '—' }}</div>
                            @if($s->alamat)<div class="max-w-xs truncate text-xs text-slate-400">{{ $s->alamat }}</div>@endif
                        </td>
                        <td class="text-right">{{ $s->termin_hari }} hari</td>
                        <td class="text-right">{{ $s->lead_time_hari }} hari</td>
                        <td class="text-right">{{ $s->po_diterima_count }} PO</td>
                        <td class="text-right font-semibold">{{ rp($s->total_belanja ?? 0) }}</td>
                        <td><x-badge :color="$s->is_active ? 'emerald' : 'slate'">{{ $s->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge></td>
                        @if(auth()->user()->hasRole('purchasing'))
                            <td class="text-right">
                                <button type="button" @click="bukaUbah(@js($s->only(['kode', 'nama', 'kontak', 'telepon', 'email', 'npwp', 'alamat', 'termin_hari', 'lead_time_hari', 'is_active'])), '{{ route('erp.supplier.update', $s) }}')" class="btn btn-ghost btn-sm">
                                    <x-icon name="edit" class="size-4" />
                                </button>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ auth()->user()->hasRole('purchasing') ? 8 : 7 }}"><x-empty icon="building" text="Belum ada data supplier." /></td></tr>
                @endforelse
                </tbody>
            </table>
            @if($suppliers->hasPages())<div class="border-t border-slate-100 p-4">{{ $suppliers->links() }}</div>@endif
        </div>

        @if(auth()->user()->hasRole('purchasing'))
            <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @keydown.escape.window="modal=false">
                <form method="POST" :action="editUrl || '{{ $storeUrl }}'" class="card w-full max-w-2xl" @click.outside="modal=false">
                    @csrf
                    <template x-if="editUrl"><input type="hidden" name="_method" value="PUT"></template>
                    <input type="hidden" name="_edit_url" :value="editUrl">

                    <div class="card-head">
                        <div class="card-title" x-text="editUrl ? 'Ubah Data Supplier' : 'Tambah Supplier Baru'"></div>
                        <button type="button" @click="modal=false" class="text-slate-400"><x-icon name="x" class="size-5" /></button>
                    </div>

                    @if($errors->any())
                        <div class="mx-5 mt-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $errors->first() }}</div>
                    @endif

                    <div class="card-body grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label">Kode supplier <span class="text-rose-500">*</span></label>
                            <input name="kode" x-model="form.kode" class="input" placeholder="mis. SUP-PBF01" required>
                        </div>
                        <div>
                            <label class="label">Nama perusahaan / PBF <span class="text-rose-500">*</span></label>
                            <input name="nama" x-model="form.nama" class="input" required>
                        </div>
                        <div>
                            <label class="label">Nama kontak / PIC</label>
                            <input name="kontak" x-model="form.kontak" class="input" placeholder="mis. Budi Sales">
                        </div>
                        <div>
                            <label class="label">Telepon / WhatsApp</label>
                            <input name="telepon" x-model="form.telepon" class="input">
                        </div>
                        <div>
                            <label class="label">Email</label>
                            <input type="email" name="email" x-model="form.email" class="input">
                        </div>
                        <div>
                            <label class="label">NPWP</label>
                            <input name="npwp" x-model="form.npwp" class="input">
                        </div>
                        <div>
                            <label class="label">Termin pembayaran (hari) <span class="text-rose-500">*</span></label>
                            <input type="number" min="0" max="180" name="termin_hari" x-model.number="form.termin_hari" class="input" required>
                        </div>
                        <div>
                            <label class="label">Target lead time pengiriman (hari) <span class="text-rose-500">*</span></label>
                            <input type="number" min="1" max="90" name="lead_time_hari" x-model.number="form.lead_time_hari" class="input" required>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Alamat</label>
                            <input name="alamat" x-model="form.alamat" class="input">
                        </div>
                        <div class="sm:col-span-2">
                            <input type="hidden" name="is_active" value="0">
                            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="size-4 rounded border-slate-300 text-brand-600">
                                Supplier aktif (tampil di pilihan pembuatan PO)
                            </label>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-4">
                        <button type="button" @click="modal=false" class="btn btn-secondary">Batal</button>
                        <button class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</x-layouts.app>
