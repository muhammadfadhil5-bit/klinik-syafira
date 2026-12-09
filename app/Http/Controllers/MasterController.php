<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Tindakan;
use App\Models\User;
use App\Models\Vaksin;
use App\Models\Imunisasi;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
                    ['name' => 'kode', 'label' => 'Kode Antrean', 'rules' => ['required', 'string', 'max:5', Rule::unique('polis')->where('outlet_id', \App\Models\Outlet::aktif()->id)->ignore($id)], 'hint' => 'Huruf awalan nomor antrean, mis. A'],
                    ['name' => 'nama', 'label' => 'Nama Poli', 'rules' => 'required|string|max:100'],
                    ['name' => 'warna', 'label' => 'Warna', 'type' => 'select', 'options' => array_combine($c = ['teal', 'sky', 'violet', 'rose', 'amber', 'emerald', 'indigo', 'orange'], array_map('ucfirst', $c)), 'rules' => 'required|string'],
                    ['name' => 'kd_poli_bpjs', 'label' => 'Kode Poli BPJS', 'rules' => 'nullable|string|max:5', 'hint' => 'Kode poli PCare, mis. 001 (Umum), 002 (Gigi)'],
                    ['name' => 'odontogram', 'label' => 'Pakai odontogram', 'type' => 'toggle', 'rules' => 'boolean'],
                    ['name' => 'imunisasi', 'label' => 'Layanan imunisasi', 'type' => 'toggle', 'rules' => 'boolean', 'list' => false],
                    $active,
                ],
            ],
            'dokter' => [
                'title' => 'Dokter', 'model' => Dokter::class, 'icon' => 'stethoscope', 'with' => ['poli', 'user'],
                'fields' => [
                    ['name' => 'nama', 'label' => 'Nama Dokter', 'rules' => 'required|string|max:100'],
                    ['name' => 'poli_id', 'label' => 'Poli', 'type' => 'select', 'options' => $polis, 'rules' => ['required', Rule::exists('polis', 'id')->where('outlet_id', \App\Models\Outlet::aktif()->id)], 'display' => 'poli.nama'],
                    ['name' => 'spesialis', 'label' => 'Spesialisasi', 'rules' => 'nullable|string|max:100'],
                    ['name' => 'sip', 'label' => 'No. SIP', 'rules' => 'nullable|string|max:50'],
                    ['name' => 'nik', 'label' => 'NIK', 'rules' => 'nullable|digits:16', 'list' => false, 'hint' => 'Wajib untuk SATUSEHAT (Practitioner)'],
                    ['name' => 'kd_dokter_bpjs', 'label' => 'Kode Dokter BPJS', 'rules' => 'nullable|string|max:20', 'list' => false],
                    ['name' => 'jam_praktek', 'label' => 'Jam Praktek', 'rules' => ['nullable', 'regex:/^\d{2}:\d{2}-\d{2}:\d{2}$/'], 'hint' => 'Format 08:00-14:00 (untuk Mobile JKN)'],
                    ['name' => 'kuota_harian', 'label' => 'Kuota / hari', 'type' => 'money', 'rules' => 'required|integer|min:1|max:500', 'list' => false],
                    ['name' => 'telepon', 'label' => 'Telepon', 'rules' => 'nullable|string|max:20'],
                    ['name' => 'tarif_konsul', 'label' => 'Tarif Konsultasi', 'type' => 'money', 'rules' => 'required|numeric|min:0'],
                    ['name' => 'jasa_konsul_persen', 'label' => 'Jasa medis konsul (%)', 'rules' => 'required|numeric|min:0|max:100', 'list' => false, 'hint' => 'Bagian dokter dari tarif konsultasi'],
                    ['name' => 'jasa_tindakan_persen', 'label' => 'Jasa medis tindakan (%)', 'rules' => 'required|numeric|min:0|max:100', 'list' => false],
                    ['name' => 'user_id', 'label' => 'Akun Login', 'type' => 'select', 'options' => ['' => '— Tidak ada —'] + User::where('role', 'dokter')->whereHas('outlets', fn ($q) => $q->whereKey(\App\Models\Outlet::aktif()->id))->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:users,id', 'display' => 'user.username', 'list' => false],
                    $active,
                ],
            ],
            'tindakan' => [
                'title' => 'Tindakan & Tarif', 'model' => Tindakan::class, 'icon' => 'syringe',
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode', 'rules' => ['required', 'string', 'max:20', Rule::unique('tindakans')->ignore($id)]],
                    ['name' => 'nama', 'label' => 'Nama Tindakan', 'rules' => 'required|string|max:150'],
                    ['name' => 'kategori', 'label' => 'Kategori', 'rules' => 'nullable|string|max:50'],
                    ['name' => 'icd9_kode', 'label' => 'Kode ICD-9-CM', 'rules' => ['nullable', 'string', 'max:10', 'regex:/^\d{2}(\.\d{1,2})?$/'], 'hint' => 'Untuk SATUSEHAT (Procedure), mis. 93.94'],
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
                'title' => 'Penjamin / Cara Bayar', 'model' => Penjamin::class, 'icon' => 'shield',
                'fields' => [
                    ['name' => 'nama', 'label' => 'Nama Penjamin', 'rules' => 'required|string|max:100'],
                    ['name' => 'jenis', 'label' => 'Jenis', 'type' => 'select', 'options' => Penjamin::JENIS, 'rules' => 'required|in:'.implode(',', array_keys(Penjamin::JENIS))],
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
            'supplier' => [
                'title' => 'Supplier / Pemasok', 'model' => \App\Models\Supplier::class, 'icon' => 'box',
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
                'title' => 'Bagan Akun (COA)', 'model' => \App\Models\Akun::class, 'icon' => 'book',
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode Akun', 'rules' => ['required', 'string', 'max:20', Rule::unique('akuns')->ignore($id)]],
                    ['name' => 'nama', 'label' => 'Nama Akun', 'rules' => 'required|string|max:150'],
                    ['name' => 'tipe', 'label' => 'Tipe', 'type' => 'select', 'options' => \App\Models\Akun::TIPE, 'rules' => 'required|in:'.implode(',', array_keys(\App\Models\Akun::TIPE))],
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
        } catch (QueryException|\Illuminate\Validation\ValidationException) {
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
            if (($f['type'] ?? null) === 'toggle') $data[$f['name']] = $request->boolean($f['name']);
            if (($f['type'] ?? null) === 'select' && ($data[$f['name']] ?? null) === '') $data[$f['name']] = null;
        }
        return $data;
    }
}
