<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Skrining;
use App\Services\Booking;
use App\Services\Bpjs\AntreanFktpService;
use App\Services\Bpjs\BpjsService;
use App\Services\Bpjs\PcareException;
use App\Services\Notif;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PendaftaranController extends Controller
{
    public function index(Request $request)
    {
        $kunjungans = Kunjungan::with(['pasien', 'poli', 'dokter', 'penjamin', 'skrining'])
            ->whereDate('tanggal', $request->date('tanggal') ?? today())
            ->when($request->poli_id, fn ($q, $p) => $q->where('poli_id', $p))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->whereHas('pasien', fn ($p) => $p->cari($s))->orWhere('kode_booking', strtoupper(trim($s)))))
            ->orderBy('poli_id')->orderBy('no_antrian')->get();

        return view('pendaftaran.index', [
            'kunjungans' => $kunjungans,
            'polis' => Poli::tersedia()->get(),
            'dokters' => Dokter::active()->with('poli')->get(),
            'penjamins' => Penjamin::active()->get(),
            'pasien' => $request->pasien_id ? Pasien::with('penjamin')->find($request->pasien_id) : null,
            'checkin' => $request->checkin ? Kunjungan::with(['pasien.penjamin', 'poli', 'dokter'])->where('status', 'booking')->find($request->checkin) : null,
            'maksBooking' => Booking::maksHari(),
        ]);
    }

    public function store(Request $request, BpjsService $bpjs, AntreanFktpService $antrean)
    {
        $tanggal = $request->filled('tanggal') ? $request->date('tanggal') : null;
        if ($tanggal && $tanggal->isAfter(today())) {
            return $this->booking($request, $tanggal);
        }

        $data = $request->validate([
            'pasien_id' => ['required', Rule::exists('pasiens', 'id')->where('outlet_id', Outlet::aktif()->id)],
            'poli_id' => ['required', Rule::exists('polis', 'id')->where('outlet_id', Outlet::aktif()->id)],
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', Outlet::aktif()->id)],
            'penjamin_id' => 'required|exists:penjamins,id',
            'keluhan' => 'nullable|string|max:500',
        ] + self::aturanSkrining(), ['pasien_id.required' => 'Pilih pasien terlebih dahulu.'], self::namaFieldSkrining());

        $dokter = Dokter::findOrFail($data['dokter_id']);
        if ($dokter->poli_id != $data['poli_id']) {
            throw ValidationException::withMessages(['dokter_id' => 'Dokter tidak bertugas di poli yang dipilih.']);
        }

        Pasien::pastikanLengkap((int) $data['pasien_id']);
        Booking::pastikanPoliBolehDipakai($data['poli_id'], $data['penjamin_id']);
        $isBpjs = Penjamin::find($data['penjamin_id'])?->jenis === 'bpjs';
        $kunjungan = DB::transaction(function () use ($data, $dokter, $isBpjs, $request) {
            // Urutan kunci sama dengan WS Antrean Mobile JKN (dokter → pasien) agar klik ganda di loket
            // maupun loket + Mobile JKN bersamaan tidak menghasilkan dua kunjungan
            Dokter::whereKey($dokter->id)->lockForUpdate()->first();
            Pasien::whereKey($data['pasien_id'])->lockForUpdate()->first();

            $aktif = Kunjungan::hariIni()->where('pasien_id', $data['pasien_id'])->where('poli_id', $data['poli_id'])
                ->whereNotIn('status', ['selesai', 'batal'])->exists();
            if ($aktif) {
                throw ValidationException::withMessages(['pasien_id' => 'Pasien sudah terdaftar dan masih dalam antrean di poli ini hari ini.']);
            }

            $kunjungan = Kunjungan::daftarkan(collect($data)->only(['pasien_id', 'poli_id', 'dokter_id', 'penjamin_id', 'keluhan'])->all() + [
                'sumber' => 'loket',
                'jam_praktek' => $dokter->jam_praktek,
                'bpjs_status' => $isBpjs ? 'belum' : null,
                'bpjs_antrean' => $isBpjs ? 'belum' : null,
            ], today());
            $this->simpanSkrining($kunjungan, $request);
            Notif::pasienMasuk($kunjungan);

            return $kunjungan;
        });

        $pesanBpjs = $isBpjs ? $this->kirimBpjs($kunjungan, $bpjs, $antrean) : '';

        if ($peringatan = $this->peringatanSkrining($kunjungan->skrining)) {
            session()->flash('warning', $peringatan);
        }

        return redirect()->route('pendaftaran.index')
            ->with('success', "Pendaftaran berhasil. No. antrean {$kunjungan->load('poli')->kode_antrian}.".$pesanBpjs)
            ->with('print_tiket', route('pendaftaran.tiket', $kunjungan));
    }

    /** Booking oleh petugas (telepon/WA) untuk tanggal mendatang: nomor antrean langsung diberikan, skrining saat check-in. */
    private function booking(Request $request, Carbon $tanggal)
    {
        $o = Outlet::aktif()->id;
        $data = $request->validate([
            'pasien_id' => ['required', Rule::exists('pasiens', 'id')->where('outlet_id', $o)],
            'poli_id' => ['required', Rule::exists('polis', 'id')->where('outlet_id', $o)],
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', $o)],
            'penjamin_id' => 'required|exists:penjamins,id',
            'keluhan' => 'nullable|string|max:500',
        ], ['pasien_id.required' => 'Pilih pasien terlebih dahulu.']);

        Pasien::pastikanLengkap((int) $data['pasien_id']);
        $kunjungan = Booking::buat($data, $tanggal, 'booking');
        $kunjungan->load('poli');

        return redirect()->route('pendaftaran.index', ['tanggal' => $tanggal->toDateString()])
            ->with('success', "Booking tersimpan untuk {$tanggal->translatedFormat('l, d M Y')}. No. antrean {$kunjungan->kode_antrian}, kode booking {$kunjungan->kode_booking}.")
            ->with('print_tiket', route('pendaftaran.tiket', $kunjungan));
    }

    /** Check-in pasien booking di loket pada hari kunjungan: isi skrining, status menjadi menunggu (nomor antrean tetap). */
    public function checkin(Request $request, Kunjungan $kunjungan, BpjsService $bpjs, AntreanFktpService $antrean)
    {
        $data = $request->validate([
            'penjamin_id' => 'required|exists:penjamins,id',
            'keluhan' => 'nullable|string|max:500',
        ] + self::aturanSkrining(), [], self::namaFieldSkrining());

        $kunjungan = DB::transaction(function () use ($kunjungan, $data, $request): Kunjungan {
            $k = Kunjungan::whereKey($kunjungan->id)->lockForUpdate()->firstOrFail();
            if ($k->status !== 'booking') {
                throw ValidationException::withMessages(['checkin' => 'Booking ini sudah check-in atau dibatalkan.']);
            }
            if (! $k->tanggal->isToday()) {
                throw ValidationException::withMessages(['checkin' => 'Check-in hanya pada tanggal kunjungan ('.$k->tanggal->translatedFormat('d M Y').').']);
            }
            Pasien::pastikanLengkap($k->pasien_id);
            Booking::pastikanPoliBolehDipakai($k->poli_id, $data['penjamin_id']);
            $isBpjs = Penjamin::find($data['penjamin_id'])?->jenis === 'bpjs';
            $k->update([
                'status' => 'menunggu', 'checkin_at' => now(), 'penjamin_id' => $data['penjamin_id'],
                'keluhan' => $data['keluhan'] ?? $k->keluhan,
                'bpjs_status' => $isBpjs ? 'belum' : null, 'bpjs_antrean' => $isBpjs ? 'belum' : null,
            ]);
            $this->simpanSkrining($k, $request);

            Notif::pasienMasuk($k);

            return $k;
        });

        $pesanBpjs = $kunjungan->bpjs_status !== null ? $this->kirimBpjs($kunjungan, $bpjs, $antrean) : '';
        if ($peringatan = $this->peringatanSkrining($kunjungan->skrining)) {
            session()->flash('warning', $peringatan);
        }

        return redirect()->route('pendaftaran.index')
            ->with('success', "Check-in berhasil. No. antrean {$kunjungan->load('poli')->kode_antrian}.".$pesanBpjs)
            ->with('print_tiket', route('pendaftaran.tiket', $kunjungan));
    }

    /** Kirim pendaftaran & antrean ke BPJS (bila sinkron otomatis aktif). Kegagalan dapat dikirim ulang dari menu BPJS. */
    private function kirimBpjs(Kunjungan $kunjungan, BpjsService $bpjs, AntreanFktpService $antrean): string
    {
        if (! $bpjs->autoSync()) {
            return '';
        }
        $pesan = '';
        try {
            $bpjs->daftarkan($kunjungan);
            $pesan = " Terdaftar di PCare (no. urut {$kunjungan->bpjs_no_urut}).";
        } catch (PcareException $e) {
            session()->flash('error', 'Pendaftaran lokal berhasil, tetapi bridging BPJS gagal: '.$e->getMessage().' Kirim ulang dari menu Bridging BPJS.');
        }
        try {
            $antrean->tambah($kunjungan);
        } catch (PcareException $e) {
            // ditampilkan & dapat dikirim ulang dari menu Antrean Online
        }

        return $pesan;
    }

    public function batal(Kunjungan $kunjungan, BpjsService $bpjs, AntreanFktpService $antrean)
    {
        abort_unless(in_array($kunjungan->status, ['booking', 'menunggu', 'dipanggil']), 422, 'Kunjungan yang sudah diperiksa tidak dapat dibatalkan.');
        // Update bersyarat: bila dokter menyelesaikan pemeriksaan bersamaan, pembatalan ditolak
        $dibatalkan = Kunjungan::whereKey($kunjungan->id)->whereIn('status', ['booking', 'menunggu', 'dipanggil'])->update(['status' => 'batal']);
        abort_if($dibatalkan === 0, 422, 'Kunjungan yang sudah diperiksa tidak dapat dibatalkan.');
        $kunjungan->status = 'batal';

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

    /** @return array<string, mixed> */
    private static function aturanSkrining(): array
    {
        return ['skrining_visual' => ['required', Rule::in(array_keys(Skrining::VISUAL))]];
    }

    /** @return array<string, string> */
    private static function namaFieldSkrining(): array
    {
        return ['skrining_visual' => 'skrining visual pasien'];
    }

    private function simpanSkrining(Kunjungan $kunjungan, Request $request): Skrining
    {
        return $kunjungan->skrining()->create([
            'visual' => (int) $request->input('skrining_visual'),
            'user_id' => auth()->id(),
        ]);
    }

    /** Pesan tindak lanjut untuk petugas loket sesuai hasil skrining. */
    private function peringatanSkrining(?Skrining $s): ?string
    {
        if (! $s) {
            return null;
        }
        $pesan = [];
        if ($s->visual === 2) {
            $pesan[] = 'Pasien kategori prioritas/rentan: informasikan ke perawat; pasien penyakit menular diberi masker dan ruang tunggu terpisah.';
        }
        if ($s->gawat()) {
            $pesan[] = 'TANDA GAWAT DARURAT: segera antar pasien ke perawat/dokter atau rujuk ke IGD, jangan menunggu antrean.';
        }
        if ($s->infeksius()) {
            $pesan[] = 'Suspek infeksi menular: berikan masker dan arahkan ke ruang tunggu terpisah.';
        }
        if ($s->risikoJatuhTinggi()) {
            $pesan[] = 'Risiko jatuh tinggi: pasangkan penanda kuning dan dampingi pasien.';
        }
        if ($s->nyeriBerat()) {
            $pesan[] = "Nyeri berat ({$s->skor_nyeri}/10): informasikan ke perawat.";
        }

        return $pesan ? implode(' ', $pesan) : null;
    }

    public function tiket(Kunjungan $kunjungan)
    {
        $kunjungan->load(['pasien', 'poli', 'dokter', 'skrining']);
        $sebelum = Kunjungan::whereDate('tanggal', $kunjungan->tanggal)->where('poli_id', $kunjungan->poli_id)
            ->where('no_antrian', '<', $kunjungan->no_antrian)->whereIn('status', ['booking', 'menunggu', 'dipanggil'])->count();

        return view('pendaftaran.tiket', compact('kunjungan', 'sebelum'));
    }
}
