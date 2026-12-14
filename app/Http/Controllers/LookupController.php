<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Obat;
use App\Models\Pasien;
use App\Models\Tindakan;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    public function pasien(Request $request)
    {
        return Pasien::with('penjamin')->cari($request->q)->orderBy('nama')->limit(10)->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'no_rm' => $p->no_rm, 'nama' => $p->nama, 'jk' => $p->jenis_kelamin,
                'umur' => $p->umur, 'umur_tahun' => $p->tanggal_lahir->age, 'alamat' => $p->alamat, 'penjamin_id' => $p->penjamin_id,
                'penjamin' => $p->penjamin?->nama, 'nik' => $p->nik, 'no_kartu' => $p->no_kartu,
            ]);
    }

    public function icd10(Request $request)
    {
        $q = $request->q;

        return Icd10::when($q, fn ($w) => $w->where('kode', 'like', "$q%")->orWhere('nama', 'like', "%$q%"))
            ->orderBy('kode')->limit(15)->get(['id', 'kode', 'nama']);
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
