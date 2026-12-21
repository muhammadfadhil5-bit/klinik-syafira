<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Obat;
use App\Models\Pasien;
use App\Models\Tindakan;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    public function pasien(Request $request)
    {
        return Pasien::with('penjamin')->cari($request->q)->orderBy('nama')->limit(10)->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'no_rm' => $p->no_rm, 'nama' => $p->nama, 'jk' => $p->jenis_kelamin,
                'umur' => $p->umur, 'umur_tahun' => $p->tanggal_lahir?->age, 'perlu_dilengkapi' => $p->perluDilengkapi(), 'alamat' => $p->alamat, 'penjamin_id' => $p->penjamin_id,
                'penjamin' => $p->penjamin?->nama, 'nik' => $p->nik, 'no_kartu' => $p->no_kartu,
            ]);
    }

    public function icd10(Request $request)
    {
        $q = $request->q;

        return Icd10::when($q, fn ($w) => $w->where('kode', 'like', "$q%")->orWhere('nama', 'like', "%$q%")->orWhere('nama_resmi', 'like', "%$q%"))
            ->orderBy('kode')->limit(15)->get(['id', 'kode', 'nama']);
    }

    /** Alergen: obat dicari ke KFA (zat aktif), selain obat dari daftar SNOMED CT Kemenkes. */
    public function alergi(Request $request, SatuSehatService $satusehat)
    {
        $q = trim((string) $request->q);
        if (mb_strlen($q) < 3) {
            return [];
        }
        if ($request->kategori === 'medication') {
            try {
                return $satusehat->client()->zatAktifKfa($q);
            } catch (SatuSehatException $e) {
                return response()->json(['message' => $e->getMessage()], 502);
            }
        }

        return collect(config('snomed_alergi'))->filter(fn ($nama) => mb_stripos($nama, $q) !== false)
            ->sortBy(fn ($nama) => mb_strlen($nama))->take(20)->map(fn ($nama, $kode) => ['kode' => (string) $kode, 'nama' => $nama])->values();
    }

    /** Pilihan berkode untuk riwayat di asesmen awal. */
    public function riwayat(Request $request, SatuSehatService $satusehat)
    {
        $q = trim((string) $request->q);
        // Kotak baru diklik (kosong): tampilkan dulu penyakit yang sering muncul
        if (mb_strlen($q) < 3 && ($q !== '' || $request->jenis === 'obat_rutin')) {
            return [];
        }
        if ($request->jenis === 'obat_rutin') {
            try {
                return $satusehat->client()->obatKfa($q);
            } catch (SatuSehatException $e) {
                return response()->json(['message' => $e->getMessage()], 502);
            }
        }
        $daftar = $request->jenis === 'rpk' ? 'snomed_riwayat_keluarga' : 'snomed_riwayat';

        $resmi = config($daftar);
        $sering = config('snomed_riwayat_id.'.($request->jenis === 'rpk' ? 'rpk' : 'rpd'));

        // Nama Indonesia didahulukan, lalu daftar resmi (bahasa Inggris)
        return collect($sering)->filter(fn ($label, $kode) => $q === '' || mb_stripos($label, $q) !== false || mb_stripos($resmi[$kode], $q) !== false)
            ->map(fn ($label, $kode) => ['kode' => (string) $kode, 'nama' => $resmi[$kode], 'label' => $label])->values()
            ->concat(collect($resmi)->filter(fn ($nama, $kode) => $q !== '' && ! isset($sering[$kode]) && mb_stripos($nama, $q) !== false)
                ->sortBy(fn ($nama) => mb_strlen($nama))->map(fn ($nama, $kode) => ['kode' => (string) $kode, 'nama' => $nama, 'label' => $nama])->values())
            ->take(20)->values();
    }

    public function obat(Request $request)
    {
        $q = $request->q;

        return Obat::active()->when($q, fn ($w) => $w->where(fn ($x) => $x->where('nama', 'like', "%$q%")->orWhere('kode', 'like', "$q%")))
            ->orderBy('nama')->limit(15)->get(['id', 'kode', 'nama', 'satuan', 'harga_jual', 'stok']);
    }

    public function tindakan(Request $request)
    {
        $q = $request->q;

        // Item lab & radiologi dipesan lewat order penunjang, bukan sebagai tindakan biasa
        return Tindakan::active()->bukanPenunjang()->when($q, fn ($w) => $w->where(fn ($x) => $x->where('nama', 'like', "%$q%")->orWhere('kode', 'like', "$q%")))
            ->orderBy('nama')->limit(15)->get(['id', 'kode', 'nama', 'tarif']);
    }

    public function dokter(Request $request)
    {
        return Dokter::active()->when($request->poli_id, fn ($q, $p) => $q->where('poli_id', $p))
            ->orderBy('nama')->get(['id', 'nama', 'poli_id']);
    }
}
