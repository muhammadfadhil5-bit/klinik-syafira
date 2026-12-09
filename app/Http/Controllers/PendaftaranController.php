<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Services\Bpjs\AntreanFktpService;
use App\Services\Bpjs\BpjsService;
use App\Services\Bpjs\PcareException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PendaftaranController extends Controller
{
    public function index(Request $request)
    {
        $kunjungans = Kunjungan::with(['pasien', 'poli', 'dokter', 'penjamin'])
            ->whereDate('tanggal', $request->date('tanggal') ?? today())
            ->when($request->poli_id, fn ($q, $p) => $q->where('poli_id', $p))
            ->when($request->q, fn ($q, $s) => $q->whereHas('pasien', fn ($w) => $w->cari($s)))
            ->orderBy('poli_id')->orderBy('no_antrian')->get();

        return view('pendaftaran.index', [
            'kunjungans' => $kunjungans,
            'polis' => Poli::active()->get(),
            'dokters' => Dokter::active()->with('poli')->get(),
            'penjamins' => Penjamin::active()->get(),
            'pasien' => $request->pasien_id ? Pasien::with('penjamin')->find($request->pasien_id) : null,
        ]);
    }

    public function store(Request $request, BpjsService $bpjs, AntreanFktpService $antrean)
    {
        $data = $request->validate([
            'pasien_id' => ['required', \Illuminate\Validation\Rule::exists('pasiens', 'id')->where('outlet_id', \App\Models\Outlet::aktif()->id)],
            'poli_id' => ['required', \Illuminate\Validation\Rule::exists('polis', 'id')->where('outlet_id', \App\Models\Outlet::aktif()->id)],
            'dokter_id' => ['required', \Illuminate\Validation\Rule::exists('dokters', 'id')->where('outlet_id', \App\Models\Outlet::aktif()->id)],
            'penjamin_id' => 'required|exists:penjamins,id',
            'keluhan' => 'nullable|string|max:500',
        ], ['pasien_id.required' => 'Pilih pasien terlebih dahulu.']);

        $dokter = Dokter::findOrFail($data['dokter_id']);
        if ($dokter->poli_id != $data['poli_id']) {
            throw ValidationException::withMessages(['dokter_id' => 'Dokter tidak bertugas di poli yang dipilih.']);
        }

        $aktif = Kunjungan::hariIni()->where('pasien_id', $data['pasien_id'])->where('poli_id', $data['poli_id'])
            ->whereNotIn('status', ['selesai', 'batal'])->exists();
        if ($aktif) {
            throw ValidationException::withMessages(['pasien_id' => 'Pasien sudah terdaftar dan masih dalam antrean di poli ini hari ini.']);
        }

        $isBpjs = Penjamin::find($data['penjamin_id'])?->jenis === 'bpjs';
        $kunjungan = DB::transaction(fn () => Kunjungan::daftarkan($data + [
            'sumber' => 'loket',
            'jam_praktek' => $dokter->jam_praktek,
            'bpjs_status' => $isBpjs ? 'belum' : null,
            'bpjs_antrean' => $isBpjs ? 'belum' : null,
        ], today()));

        $pesanBpjs = '';
        if ($isBpjs && $bpjs->autoSync()) {
            try {
                $bpjs->daftarkan($kunjungan);
                $pesanBpjs = " Terdaftar di PCare (no. urut {$kunjungan->bpjs_no_urut}).";
            } catch (PcareException $e) {
                session()->flash('error', 'Pendaftaran lokal berhasil, tetapi bridging BPJS gagal: '.$e->getMessage().' Kirim ulang dari menu Bridging BPJS.');
            }
            try {
                $antrean->tambah($kunjungan);
            } catch (PcareException $e) {
                // ditampilkan & dapat dikirim ulang dari menu Antrean Online
            }
        }

        return redirect()->route('pendaftaran.index')
            ->with('success', "Pendaftaran berhasil. No. antrean {$kunjungan->load('poli')->kode_antrian}.".$pesanBpjs)
            ->with('print_tiket', route('pendaftaran.tiket', $kunjungan));
    }

    public function batal(Kunjungan $kunjungan, BpjsService $bpjs, AntreanFktpService $antrean)
    {
        abort_unless(in_array($kunjungan->status, ['menunggu', 'dipanggil']), 422, 'Kunjungan yang sudah diperiksa tidak dapat dibatalkan.');
        $kunjungan->update(['status' => 'batal']);

        if ($kunjungan->bpjs_antrean === 'terkirim') {
            rescue(fn () => $antrean->batal($kunjungan, 'Dibatalkan oleh petugas pendaftaran'), report: false);
        }
        if ($kunjungan->bpjs_status !== null) {
            try {
                $bpjs->hapusPendaftaran($kunjungan);
            } catch (PcareException $e) {
                return back()->with('error', 'Kunjungan dibatalkan, tetapi pendaftaran PCare gagal dihapus: '.$e->getMessage());
            }
        }
        return back()->with('success', 'Kunjungan dibatalkan.');
    }

    public function tiket(Kunjungan $kunjungan)
    {
        $kunjungan->load(['pasien', 'poli', 'dokter']);
        $sebelum = Kunjungan::whereDate('tanggal', $kunjungan->tanggal)->where('poli_id', $kunjungan->poli_id)
            ->where('no_antrian', '<', $kunjungan->no_antrian)->whereIn('status', ['menunggu', 'dipanggil'])->count();
        return view('pendaftaran.tiket', compact('kunjungan', 'sebelum'));
    }
}
