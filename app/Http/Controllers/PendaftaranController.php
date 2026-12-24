<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\JadwalKhususDokter;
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
use Carbon\CarbonPeriod;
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
            'hasilCari' => $this->cariPeserta($request),
            'panggilan' => $this->panggilanLoket(),
            'belumUpPcare' => Kunjungan::whereDate('tanggal', $request->date('tanggal') ?? today())->where('status', '!=', 'batal')
                ->whereIn('bpjs_status', ['belum', 'gagal_daftar', 'gagal_kirim'])->count(),
            'kunjungans' => $kunjungans,
            'polis' => Poli::tersedia()->get(),
            'dokters' => Dokter::active()->with('poli')->get(),
            'jadwalHariIni' => Dokter::active()->get()->mapWithKeys(fn (Dokter $d) => [$d->id => [
                'ket' => $d->keteranganJadwalPada(today()), 'hadir' => $d->hadirPada(today()), 'pengganti' => $d->penggantiPada(today())?->id,
            ]])->filter(fn (array $j) => $j['ket'] !== null),
            'tanggalTambahan' => JadwalKhususDokter::where('jenis', 'ubah_jam')->whereDate('tanggal_selesai', '>=', today())->get()
                ->groupBy('dokter_id')->map(fn ($jadwal) => $jadwal->flatMap(fn (JadwalKhususDokter $j) => collect(CarbonPeriod::create(
                    $j->tanggal_mulai->max(today()), $j->tanggal_selesai->min(today()->addDays(Booking::maksHari()))
                ))->map->toDateString())->values()),
            'penjamins' => Penjamin::active()->get(),
            'pasien' => $request->pasien_id ? Pasien::with('penjamin')->find($request->pasien_id) : null,
            'checkin' => $request->checkin ? Kunjungan::with(['pasien.penjamin', 'poli', 'dokter'])->where('status', 'booking')->find($request->checkin) : null,
            'maksBooking' => Booking::maksHari(),
        ]);
    }

    /** Pencarian peserta di halaman Pendaftaran: jenis nomor + nama + tanggal lahir. Kosong bila tidak ada kriteria. */
    private function cariPeserta(Request $request)
    {
        if (! $request->filled('nomor') && ! $request->filled('nama') && ! $request->filled('tgl_lahir')) {
            return null;
        }

        return Pasien::with(['penjamin', 'kontakPekerjaan'])
            ->when($request->filled('nomor'), function ($q) use ($request) {
                $n = trim((string) $request->nomor);
                match ($request->jenis) {
                    'rm' => $q->where(fn ($w) => $w->where('no_rm', 'like', "%{$n}%")->orWhere('no_rm', 'like', '%-'.ltrim($n, '0'))->orWhereRaw('FIND_IN_SET(?, no_rm_lama)', [$n])),
                    'nik' => $q->where('nik', 'like', "%{$n}%"),
                    'hp' => $q->where('telepon', 'like', "%{$n}%"),
                    'karyawan' => $q->whereHas('kontakPekerjaan', fn ($w) => $w->where('nomor_karyawan', 'like', "%{$n}%")),
                    'identitas' => $q->where('paspor', 'like', "%{$n}%"),
                    default => $q->where('no_kartu', 'like', "%{$n}%"),
                };
            })
            ->when($request->filled('nama'), fn ($q) => $q->where('nama', 'like', '%'.trim((string) $request->nama).'%'))
            ->when($request->filled('tgl_lahir'), fn ($q) => $q->whereDate('tanggal_lahir', $request->tgl_lahir))
            ->orderBy('nama')->limit(20)->get();
    }

    /** @return array{sekarang: ?string, sisa: int} Panggilan Antrean Daftar: booking hari ini yang menunggu dipanggil ke loket. */
    private function panggilanLoket(): array
    {
        $sekarang = Kunjungan::with('poli')->whereDate('tanggal', today())->whereNotNull('dipanggil_loket_at')->where('status', '!=', 'batal')
            ->orderByDesc('dipanggil_loket_at')->first();

        return [
            'sekarang' => $sekarang?->kode_antrian,
            'sisa' => Kunjungan::whereDate('tanggal', today())->where('status', 'booking')->whereNull('dipanggil_loket_at')->count(),
        ];
    }

    /** Waktu panggilan loket selalu lebih besar dari panggilan sebelumnya agar urutannya tidak kembar dalam satu detik. */
    private function waktuPanggil(): Carbon
    {
        $terakhir = Kunjungan::whereDate('tanggal', today())->max('dipanggil_loket_at');
        $t = now();

        return $terakhir && $t->lessThanOrEqualTo(Carbon::parse($terakhir)) ? Carbon::parse($terakhir)->addSecond() : $t;
    }

    public function panggilBerikutnya()
    {
        $k = DB::transaction(function (): ?Kunjungan {
            $k = Kunjungan::with('pasien')->whereDate('tanggal', today())->where('status', 'booking')->whereNull('dipanggil_loket_at')
                ->orderBy('no_antrian')->orderBy('poli_id')->orderBy('id')->lockForUpdate()->first();
            $k?->update(['dipanggil_loket_at' => $this->waktuPanggil()]);

            return $k;
        });
        if (! $k) {
            return back()->with('error', 'Tidak ada antrean daftar yang menunggu.');
        }

        return back()->with('success', "Memanggil antrean daftar {$k->load('poli')->kode_antrian}: {$k->pasien->nama}.");
    }

    /** Tombol "Panggil": memanggil lagi antrean daftar yang sedang dipanggil. */
    public function panggilUlang()
    {
        $k = Kunjungan::with(['pasien', 'poli'])->whereDate('tanggal', today())->whereNotNull('dipanggil_loket_at')->where('status', '!=', 'batal')
            ->orderByDesc('dipanggil_loket_at')->first();
        if (! $k) {
            return back()->with('error', 'Tidak ada antrean daftar yang menunggu.');
        }
        $k->update(['dipanggil_loket_at' => $this->waktuPanggil()]);

        return back()->with('success', "Memanggil ulang antrean daftar {$k->kode_antrian}: {$k->pasien->nama}.");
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

        $dipilih = Dokter::findOrFail($data['dokter_id']);
        if ($dipilih->poli_id != $data['poli_id']) {
            throw ValidationException::withMessages(['dokter_id' => 'Dokter tidak bertugas di poli yang dipilih.']);
        }
        $dokter = Booking::dokterBertugas($dipilih, today());
        $data['dokter_id'] = $dokter->id;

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
                'jam_praktek' => $dokter->jamPraktekPada(today()),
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
        $pesanPengganti = $dokter->isNot($dipilih) ? " {$dipilih->nama} tidak hadir hari ini, pasien dialihkan ke dokter pengganti {$dokter->nama}." : '';

        return redirect()->route('pendaftaran.index')
            ->with('success', "Pendaftaran berhasil. No. antrean {$kunjungan->load('poli')->kode_antrian}.".$pesanPengganti.$pesanBpjs)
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
        $kunjungan->load('poli', 'dokter');
        $pesanPengganti = $kunjungan->dokter_id != $data['dokter_id'] ? ' Dokter yang dipilih tidak hadir pada tanggal tersebut, booking dialihkan ke dokter pengganti '.$kunjungan->dokter->nama.'.' : '';

        return redirect()->route('pendaftaran.index', ['tanggal' => $tanggal->toDateString()])
            ->with('success', "Booking tersimpan untuk {$tanggal->translatedFormat('l, d M Y')}. No. antrean {$kunjungan->kode_antrian}, kode booking {$kunjungan->kode_booking}.".$pesanPengganti)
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
            Pasien::pastikanLengkap($k->pasien_id, 'checkin');
            Booking::pastikanPoliBolehDipakai($k->poli_id, $data['penjamin_id']);
            $isBpjs = Penjamin::find($data['penjamin_id'])?->jenis === 'bpjs';
            // Antrean Mobile JKN sudah tercatat di BPJS saat pasien mengambilnya: statusnya dipertahankan
            $k->update([
                'status' => 'menunggu', 'checkin_at' => now(), 'penjamin_id' => $data['penjamin_id'],
                'keluhan' => $data['keluhan'] ?? $k->keluhan,
                'bpjs_status' => $isBpjs ? 'belum' : null,
                'bpjs_antrean' => $k->sumber === 'mobile_jkn' ? $k->bpjs_antrean : ($isBpjs ? 'belum' : null),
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
        // Antrol dimatikan di outlet ini: pendaftaran PCare tetap jalan, antrean tidak dilaporkan.
        // Kunjungan Mobile JKN juga tidak dilaporkan lagi: antreannya sudah tercatat di BPJS saat pasien mengambilnya.
        if ($antrean->aktif() && $kunjungan->sumber !== 'mobile_jkn') {
            try {
                $antrean->tambah($kunjungan);
            } catch (PcareException $e) {
                // ditampilkan & dapat dikirim ulang dari menu Antrean Online
            }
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
