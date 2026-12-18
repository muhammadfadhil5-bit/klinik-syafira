<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\Ambulans;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Imunisasi;
use App\Models\KelompokTarif;
use App\Models\Outlet;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Supplier;
use App\Models\Tindakan;
use App\Models\User;
use App\Models\Vaksin;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * CRUD generik untuk data master sederhana (poli, dokter, tindakan, penjamin, ICD-10).
 */
class MasterController extends Controller
{
    private function config(string $entity, $id = null): array
    {
        $polis = Poli::orderBy('nama')->pluck('nama', 'id')->all();
        $active = ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'toggle', 'rules' => 'boolean'];

        $cfg = match ($entity) {
            'poli' => [
                'title' => 'Poli / Unit Layanan', 'model' => Poli::class, 'icon' => 'building',
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode Antrean', 'rules' => ['required', 'string', 'max:5', Rule::unique('polis')->where('outlet_id', Outlet::aktif()->id)->ignore($id)], 'hint' => 'Huruf awalan nomor antrean, mis. A'],
                    ['name' => 'nama', 'label' => 'Nama Poli', 'rules' => 'required|string|max:100'],
                    ['name' => 'warna', 'label' => 'Warna', 'type' => 'select', 'options' => array_combine($c = ['teal', 'sky', 'violet', 'rose', 'amber', 'emerald', 'indigo', 'orange'], array_map('ucfirst', $c)), 'rules' => 'required|string'],
                    ['name' => 'kd_poli_bpjs', 'label' => 'Kode Poli BPJS', 'rules' => 'nullable|string|max:5', 'hint' => 'Kode poli PCare, mis. 001 (Umum), 002 (Gigi)'],
                    ['name' => 'odontogram', 'label' => 'Pakai odontogram', 'type' => 'toggle', 'rules' => 'boolean'],
                    ['name' => 'imunisasi', 'label' => 'Layanan imunisasi', 'type' => 'toggle', 'rules' => 'boolean', 'list' => false],
                    ...(Outlet::aktif()->punyaLayanan('igd') ? [
                        ['name' => 'igd', 'label' => 'Unit IGD', 'type' => 'toggle', 'rules' => 'boolean', 'hint' => 'Pasien didaftarkan & ditriase lewat menu IGD (24 jam, tanpa jam praktek/kuota)'],
                    ] : []),
                    ...(Outlet::aktif()->punyaLayanan('mcu') ? [
                        ['name' => 'mcu', 'label' => 'Unit medical check-up', 'type' => 'toggle', 'rules' => 'boolean', 'list' => false, 'hint' => 'Peserta MCU didaftarkan lewat menu Medical Check-up'],
                    ] : []),
                    ...(Outlet::aktif()->punyaLayanan('fisioterapi') ? [
                        ['name' => 'fisio', 'label' => 'Unit fisioterapi', 'type' => 'toggle', 'rules' => 'boolean', 'list' => false, 'hint' => 'Sesi terapi dicatat lewat menu Fisioterapi (tanpa jam praktek/kuota)'],
                    ] : []),
                    ...(Outlet::aktif()->punyaLayanan('persalinan') ? [
                        ['name' => 'vk', 'label' => 'Ruang bersalin (VK)', 'type' => 'toggle', 'rules' => 'boolean', 'list' => false, 'hint' => 'Ibu bersalin didaftarkan & dipantau lewat menu Persalinan (partograf, kala I–IV)'],
                    ] : []),
                    ...(Outlet::aktif()->punyaLayanan('poli_eksekutif') || Outlet::aktif()->punyaLayanan('igd') || Outlet::aktif()->punyaLayanan('persalinan') ? [
                        ['name' => 'eksekutif', 'label' => 'Poli eksekutif', 'type' => 'toggle', 'rules' => 'boolean'],
                        ['name' => 'persen_eksekutif', 'label' => 'Kenaikan tarif eksekutif / IGD / VK (%)', 'rules' => 'nullable|numeric|min:0|max:500', 'list' => false, 'hint' => 'Konsul & tindakan dinaikkan dari tarif penjamin; obat tidak'],
                        ['name' => 'biaya_layanan', 'label' => 'Biaya layanan eksekutif / IGD / VK', 'type' => 'money', 'rules' => 'nullable|numeric|min:0', 'list' => false, 'hint' => 'Biaya tetap per kunjungan, mis. ruang tunggu VIP'],
                    ] : []),
                    $active,
                ],
            ],
            'dokter' => [
                'title' => 'Dokter', 'model' => Dokter::class, 'icon' => 'stethoscope', 'with' => ['poli', 'user'],
                'aksi' => ['label' => 'Fee tindakan', 'route' => 'fee-dokter.index'],
                'fields' => [
                    ['name' => 'nama', 'label' => 'Nama Dokter', 'rules' => 'required|string|max:100'],
                    ['name' => 'poli_id', 'label' => 'Poli', 'type' => 'select', 'options' => $polis, 'rules' => ['required', Rule::exists('polis', 'id')->where('outlet_id', Outlet::aktif()->id)], 'display' => 'poli.nama'],
                    ['name' => 'spesialis', 'label' => 'Spesialisasi', 'rules' => 'nullable|string|max:100'],
                    ['name' => 'sip', 'label' => 'No. SIP', 'rules' => 'nullable|string|max:50'],
                    ['name' => 'nik', 'label' => 'NIK', 'rules' => 'nullable|digits:16', 'list' => false, 'hint' => 'Wajib untuk SATUSEHAT (Practitioner)'],
                    ['name' => 'kd_dokter_bpjs', 'label' => 'Kode Dokter BPJS', 'rules' => 'nullable|string|max:20', 'list' => false],
                    ['name' => 'jam_praktek', 'label' => 'Jam Praktek', 'rules' => ['nullable', 'regex:/^\d{2}:\d{2}-\d{2}:\d{2}$/'], 'hint' => 'Format 08:00-14:00 (untuk Mobile JKN)'],
                    ['name' => 'kuota_harian', 'label' => 'Kuota / hari', 'type' => 'money', 'rules' => 'required|integer|min:1|max:500', 'list' => false],
                    ['name' => 'telepon', 'label' => 'Telepon', 'rules' => 'nullable|string|max:20'],
                    ['name' => 'tarif_konsul', 'label' => 'Tarif Konsultasi', 'type' => 'money', 'rules' => 'required|numeric|min:0'],
                    ['name' => 'jasa_konsul_persen', 'label' => 'Jasa medis konsul (%)', 'rules' => 'required|numeric|min:0|max:100', 'list' => false, 'hint' => 'Bagian dokter dari tarif konsultasi'],
                    ['name' => 'jasa_tindakan_persen', 'label' => 'Jasa medis tindakan (%)', 'rules' => 'required|numeric|min:0|max:100', 'list' => false, 'hint' => 'Default; fee per tindakan diatur lewat tombol "Fee tindakan"'],
                    ['name' => 'user_id', 'label' => 'Akun Login', 'type' => 'select', 'options' => ['' => '— Tidak ada —'] + User::where('role', 'dokter')->whereHas('outlets', fn ($q) => $q->whereKey(Outlet::aktif()->id))->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:users,id', 'display' => 'user.username', 'list' => false],
                    $active,
                ],
            ],
            'tindakan' => [
                'title' => 'Tindakan & Tarif', 'model' => Tindakan::class, 'icon' => 'syringe',
                'aksi' => ['label' => 'Parameter hasil', 'route' => 'penunjang.parameter', 'kecuali' => fn ($t) => $t->jenis_penunjang !== 'lab'],
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode', 'rules' => ['required', 'string', 'max:20', Rule::unique('tindakans')->ignore($id)]],
                    ['name' => 'nama', 'label' => 'Nama Tindakan', 'rules' => 'required|string|max:150'],
                    ['name' => 'kategori', 'label' => 'Kategori', 'rules' => 'nullable|string|max:50'],
                    ['name' => 'jenis_penunjang', 'label' => 'Jenis penunjang', 'type' => 'select', 'options' => ['' => '— Tindakan biasa —'] + Tindakan::PENUNJANG,
                        'rules' => 'nullable|in:'.implode(',', array_keys(Tindakan::PENUNJANG)),
                        'hint' => 'Laboratorium/Radiologi: dipesan dokter lewat tab Lab & Radiologi dan dikerjakan di modul penunjang'],
                    ['name' => 'icd9_kode', 'label' => 'Kode ICD-9-CM', 'rules' => ['nullable', 'string', 'max:10', 'regex:/^\d{2}(\.\d{1,2})?$/'], 'hint' => 'Untuk SATUSEHAT (Procedure), mis. 93.94'],
                    ['name' => 'loinc_kode', 'label' => 'Kode LOINC', 'rules' => ['nullable', 'string', 'max:12', 'regex:/^\d{1,7}-\d$/'], 'list' => false,
                        'hint' => 'Lab/radiologi → SATUSEHAT (ServiceRequest & DiagnosticReport), mis. 58410-2 darah lengkap, 24648-8 rontgen thorax PA. Cari di loinc.org'],
                    ['name' => 'spesimen', 'label' => 'Jenis spesimen (lab)', 'type' => 'select', 'list' => false,
                        'options' => ['' => '— Darah (bawaan) —'] + collect(Tindakan::SPESIMEN)->map(fn ($s) => $s[0])->all(),
                        'rules' => 'nullable|in:'.implode(',', array_keys(Tindakan::SPESIMEN))],
                    ['name' => 'tarif', 'label' => 'Tarif', 'type' => 'money', 'rules' => 'required|numeric|min:0'],
                    $active,
                ],
            ],
            'vaksin' => [
                'title' => 'Vaksin', 'model' => Vaksin::class, 'icon' => 'syringe',
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode', 'rules' => ['required', 'string', 'max:20', Rule::unique('vaksins')->ignore($id)]],
                    ['name' => 'nama', 'label' => 'Nama Vaksin', 'rules' => 'required|string|max:150'],
                    ['name' => 'antigen', 'label' => 'Antigen', 'type' => 'select', 'options' => Vaksin::ANTIGEN, 'rules' => 'required|in:'.implode(',', array_keys(Vaksin::ANTIGEN)), 'hint' => 'Menentukan jadwal imunisasi'],
                    ['name' => 'kfa_kode', 'label' => 'Kode KFA', 'rules' => ['nullable', 'regex:/^9\d{7}$/'], 'hint' => 'Wajib untuk SATUSEHAT (Immunization)'],
                    ['name' => 'rute', 'label' => 'Rute', 'type' => 'select', 'options' => Imunisasi::RUTE, 'rules' => 'required|in:'.implode(',', array_keys(Imunisasi::RUTE)), 'list' => false],
                    ['name' => 'dosis_ml', 'label' => 'Dosis (ml)', 'rules' => 'nullable|numeric|min:0|max:10', 'list' => false],
                    $active,
                ],
            ],
            'penjamin' => [
                'title' => 'Penjamin / Cara Bayar', 'model' => Penjamin::class, 'icon' => 'shield', 'with' => ['kelompokTarif'],
                'aksi' => ['label' => 'Tarif tindakan & obat', 'route' => 'penjamin.tarif', 'kecuali' => fn ($p) => $p->jenis === 'bpjs'],
                'fields' => [
                    ['name' => 'nama', 'label' => 'Nama Penjamin', 'rules' => 'required|string|max:100'],
                    ['name' => 'jenis', 'label' => 'Jenis', 'type' => 'select', 'options' => Penjamin::JENIS, 'rules' => 'required|in:'.implode(',', array_keys(Penjamin::JENIS))],
                    ['name' => 'kelompok_tarif_id', 'label' => 'Kelompok Tarif', 'type' => 'select', 'options' => ['' => '— Tarif umum —'] + KelompokTarif::orderBy('nama')->pluck('nama', 'id')->all(), 'rules' => 'nullable|exists:kelompok_tarifs,id', 'display' => 'kelompokTarif.nama', 'hint' => 'Daftar harga tindakan, obat & konsul untuk penjamin ini'],
                    ['name' => 'persen_tanggungan', 'label' => 'Tanggungan (%)', 'rules' => 'nullable|numeric|min:0|max:100', 'hint' => 'Kosong = umum 0%, lainnya 100%'],
                    ['name' => 'plafon_kunjungan', 'label' => 'Plafon / kunjungan', 'type' => 'money', 'rules' => 'nullable|numeric|min:0', 'list' => false, 'hint' => 'Batas maksimal ditanggung per kunjungan. Kosong = tanpa batas'],
                    $active,
                ],
            ],
            'kelompok-tarif' => [
                'title' => 'Kelompok Tarif', 'model' => KelompokTarif::class, 'icon' => 'layers',
                'aksi' => ['label' => 'Harga khusus', 'route' => 'kelompok-tarif.harga'],
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode', 'rules' => ['required', 'string', 'max:20', Rule::unique('kelompok_tarifs')->ignore($id)]],
                    ['name' => 'nama', 'label' => 'Nama Kelompok', 'rules' => 'required|string|max:100'],
                    ['name' => 'persen_tindakan', 'label' => 'Tindakan (%)', 'rules' => 'required|numeric|min:-100|max:1000', 'hint' => 'Selisih dari tarif umum: 10 = naik 10%, -5 = diskon 5%'],
                    ['name' => 'persen_obat', 'label' => 'Obat (%)', 'rules' => 'required|numeric|min:-100|max:1000'],
                    ['name' => 'persen_konsul', 'label' => 'Konsultasi (%)', 'rules' => 'required|numeric|min:-100|max:1000'],
                    ['name' => 'keterangan', 'label' => 'Keterangan', 'rules' => 'nullable|string|max:255', 'list' => false],
                    $active,
                ],
            ],
            'icd10' => [
                'title' => 'Diagnosa ICD-10', 'model' => Icd10::class, 'icon' => 'book',
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode', 'rules' => ['required', 'string', 'max:10', Rule::unique('icd10s')->ignore($id)]],
                    ['name' => 'nama', 'label' => 'Nama Diagnosa', 'rules' => 'required|string|max:255'],
                    ['name' => 'non_spesialis', 'label' => 'Non-spesialistik (rujukan wajib TACC)', 'type' => 'toggle', 'rules' => 'boolean'],
                ],
            ],
            'ambulans' => [
                'title' => 'Armada Ambulans', 'model' => Ambulans::class, 'icon' => 'refresh',
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode', 'rules' => ['required', 'string', 'max:20', Rule::unique('ambulans')->where('outlet_id', Outlet::aktif()->id)->ignore($id)], 'hint' => 'mis. AMB-1'],
                    ['name' => 'nopol', 'label' => 'No. polisi', 'rules' => 'required|string|max:15'],
                    ['name' => 'jenis', 'label' => 'Jenis', 'type' => 'select', 'options' => Ambulans::JENIS, 'rules' => 'required|in:'.implode(',', array_keys(Ambulans::JENIS))],
                    ['name' => 'odometer', 'label' => 'Odometer (km)', 'rules' => 'required|integer|min:0'],
                    ['name' => 'keterangan', 'label' => 'Keterangan', 'rules' => 'nullable|string|max:255', 'list' => false],
                    $active,
                ],
            ],
            'supplier' => [
                'title' => 'Supplier / Pemasok', 'model' => Supplier::class, 'icon' => 'box',
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode', 'rules' => ['required', 'string', 'max:20', Rule::unique('suppliers')->ignore($id)]],
                    ['name' => 'nama', 'label' => 'Nama Supplier', 'rules' => 'required|string|max:150'],
                    ['name' => 'telepon', 'label' => 'Telepon', 'rules' => 'nullable|string|max:30'],
                    ['name' => 'alamat', 'label' => 'Alamat', 'rules' => 'nullable|string|max:255', 'list' => false],
                    ['name' => 'npwp', 'label' => 'NPWP', 'rules' => 'nullable|string|max:30', 'list' => false],
                    ['name' => 'termin_hari', 'label' => 'Termin (hari)', 'rules' => 'required|integer|min:0|max:365', 'hint' => 'Jatuh tempo hutang sejak barang diterima'],
                    $active,
                ],
            ],
            'akun' => [
                'title' => 'Bagan Akun (COA)', 'model' => Akun::class, 'icon' => 'book',
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode Akun', 'rules' => ['required', 'string', 'max:20', Rule::unique('akuns')->ignore($id)]],
                    ['name' => 'nama', 'label' => 'Nama Akun', 'rules' => 'required|string|max:150'],
                    ['name' => 'tipe', 'label' => 'Tipe', 'type' => 'select', 'options' => Akun::TIPE, 'rules' => 'required|in:'.implode(',', array_keys(Akun::TIPE))],
                    ['name' => 'saldo_normal', 'label' => 'Saldo Normal', 'type' => 'select', 'options' => ['D' => 'Debit', 'K' => 'Kredit'], 'rules' => 'required|in:D,K'],
                    $active,
                ],
            ],
            default => abort(404),
        };

        return $cfg + ['entity' => $entity];
    }

    public function index(Request $request, string $entity)
    {
        $cfg = $this->config($entity);
        $model = $cfg['model'];
        $searchable = collect($cfg['fields'])->whereIn('name', ['kode', 'nama'])->pluck('name');

        $items = $model::with($cfg['with'] ?? [])
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $searchable->each(fn ($f) => $w->orWhere($f, 'like', "%$s%"))))
            ->orderBy($searchable->contains('kode') ? 'kode' : 'nama')->paginate(20)->withQueryString();

        return view('master.index', compact('cfg', 'items'));
    }

    public function store(Request $request, string $entity)
    {
        $cfg = $this->config($entity);
        $cfg['model']::create($this->validated($request, $cfg));

        return back()->with('success', "Data {$cfg['title']} ditambahkan.");
    }

    public function update(Request $request, string $entity, int $id)
    {
        $cfg = $this->config($entity, $id);
        $cfg['model']::findOrFail($id)->update($this->validated($request, $cfg));

        return back()->with('success', 'Data diperbarui.');
    }

    public function destroy(string $entity, int $id)
    {
        $cfg = $this->config($entity, $id);
        try {
            $cfg['model']::findOrFail($id)->delete();
        } catch (QueryException|ValidationException) {
            return back()->with('error', 'Data sudah dipakai di transaksi dan tidak dapat dihapus. Nonaktifkan saja.');
        }

        return back()->with('success', 'Data dihapus.');
    }

    private function validated(Request $request, array $cfg): array
    {
        $rules = collect($cfg['fields'])->mapWithKeys(fn ($f) => [$f['name'] => $f['rules']])->all();
        $labels = collect($cfg['fields'])->mapWithKeys(fn ($f) => [$f['name'] => strtolower($f['label'])])->all();
        $data = $request->validate($rules, [], $labels);

        foreach ($cfg['fields'] as $f) {
            if (($f['type'] ?? null) === 'toggle') {
                $data[$f['name']] = $request->boolean($f['name']);
            }
            if (($f['type'] ?? null) === 'select' && ($data[$f['name']] ?? null) === '') {
                $data[$f['name']] = null;
            }
        }
        // Kolom angka poli eksekutif tidak boleh null
        foreach (['persen_eksekutif', 'biaya_layanan'] as $kolom) {
            if (array_key_exists($kolom, $data) && $data[$kolom] === null) {
                $data[$kolom] = 0;
            }
        }

        return $data;
    }
}
