<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Services\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Halaman booking online pasien per outlet: /booking/{kode-outlet}.
 *
 * Pasien lama diverifikasi dengan No. RM / NIK + tanggal lahir; pasien baru mengisi data dasar dan
 * otomatis mendapat No. RM. Penjamin online dibatasi ke umum & asuransi/perusahaan (BPJS lewat Mobile JKN).
 * Tidak ada data pasien yang ditampilkan sebelum verifikasi berhasil.
 */
class BookingOnlineController extends Controller
{
    private function pakaiOutlet(Outlet $outlet): Outlet
    {
        abort_unless($outlet->is_active && $outlet->modul('booking'), 404);

        return Outlet::pakai($outlet);
    }

    /** Langkah pertama booking: pasien memilih cabang. Bila hanya satu cabang yang menerima booking, langsung ke formulirnya. */
    public function pilih(): View|RedirectResponse
    {
        $cabang = Outlet::where('is_active', true)->orderBy('kode')->get()->filter(fn (Outlet $outlet) => $outlet->modul('booking'))->values();

        if ($cabang->count() === 1) {
            return redirect()->route('booking.form', $cabang->first()->kode);
        }

        return view('booking.pilih', ['cabang' => $cabang]);
    }

    /** Halaman cek atau batalkan booking, terpisah dari formulir. */
    public function cekForm(Outlet $outlet): View
    {
        $this->pakaiOutlet($outlet);

        return view('booking.cek', ['outlet' => $outlet]);
    }

    public function form(Outlet $outlet): View
    {
        $this->pakaiOutlet($outlet);

        return view('booking.form', [
            'outlet' => $outlet,
            'polis' => Poli::tersedia()->orderBy('nama')->get(),
            'penjamins' => $this->penjaminOnline(),
            'maksHari' => Booking::maksHari(),
        ]);
    }

    /** Dokter & sisa kuota per poli untuk tanggal yang dipilih (dipakai form). */
    public function dokter(Request $request, Outlet $outlet): JsonResponse
    {
        $this->pakaiOutlet($outlet);
        $tanggal = Carbon::parse($request->string('tanggal')->toString() ?: today()->toDateString())->startOfDay();

        return response()->json(Dokter::active()->where('poli_id', $request->integer('poli_id'))->orderBy('nama')->get()
            ->map(fn (Dokter $d) => ['id' => $d->id, 'nama' => $d->nama, 'jam' => $d->jam_praktek, 'sisa' => Booking::sisaKuota($d, $tanggal)]));
    }

    public function store(Request $request, Outlet $outlet): RedirectResponse
    {
        $this->pakaiOutlet($outlet);
        $o = $outlet->id;
        $baru = $request->input('jenis_pasien') === 'baru';

        $data = $request->validate([
            'jenis_pasien' => 'required|in:lama,baru',
            'identitas' => 'required_if:jenis_pasien,lama|nullable|string|max:20',
            'nik' => ['required_if:jenis_pasien,baru', 'nullable', 'digits:16'],
            'nama' => 'required_if:jenis_pasien,baru|nullable|string|max:100',
            'jenis_kelamin' => 'required_if:jenis_pasien,baru|nullable|in:L,P',
            'tanggal_lahir' => 'required|date|before_or_equal:today',
            'telepon' => 'required|string|max:20',
            'alamat' => 'nullable|string|max:255',
            'tanggal' => 'required|date',
            'poli_id' => ['required', Rule::exists('polis', 'id')->where('outlet_id', $o)->where('is_active', true)],
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', $o)->where('is_active', true)],
            'penjamin_id' => ['required', Rule::in($this->penjaminOnline()->pluck('id')->all())],
            'keluhan' => 'nullable|string|max:500',
            'setuju' => 'accepted',
        ], [
            'identitas.required_if' => 'Isi No. RM atau NIK.',
            'setuju.accepted' => 'Centang persetujuan untuk melanjutkan.',
        ], [
            'identitas' => 'No. RM / NIK', 'nik' => 'NIK', 'tanggal_lahir' => 'tanggal lahir', 'tanggal' => 'tanggal kunjungan',
            'poli_id' => 'poli', 'dokter_id' => 'dokter', 'penjamin_id' => 'cara bayar',
        ]);

        $kunjungan = DB::transaction(function () use ($data, $baru): Kunjungan {
            $pasien = $baru ? $this->pasienBaru($data) : $this->verifikasi($data['identitas'], $data['tanggal_lahir']);
            $pasien->update(['telepon' => $data['telepon']]);

            return Booking::buat([
                'pasien_id' => $pasien->id, 'poli_id' => $data['poli_id'], 'dokter_id' => $data['dokter_id'],
                'penjamin_id' => $data['penjamin_id'], 'keluhan' => $data['keluhan'] ?? null,
            ], Carbon::parse($data['tanggal']), 'online');
        });

        // Kode booking disimpan di perangkat ini sampai akhir hari kunjungan, supaya halaman depan bisa menyapa pemiliknya.
        $menitBerlaku = max(1, (int) now()->diffInMinutes(Carbon::parse($data['tanggal'])->endOfDay()));

        return redirect()->route('booking.tiket', [$outlet->kode, $kunjungan->kode_booking])
            ->withCookie(cookie(LandingController::COOKIE_TIKET, $kunjungan->kode_booking, $menitBerlaku))
            ->with('success', 'Booking berhasil. Simpan kode booking Anda.');
    }

    /** Bukti booking. Hanya dapat dibuka dengan kode booking (8 karakter acak). */
    public function tiket(Outlet $outlet, string $kode): View
    {
        $this->pakaiOutlet($outlet);
        $kunjungan = Kunjungan::with(['pasien', 'poli', 'dokter', 'penjamin'])->where('kode_booking', strtoupper($kode))->firstOrFail();

        return view('booking.tiket', ['outlet' => $outlet, 'k' => $kunjungan, 'sebelum' => $this->antreanSebelum($kunjungan)]);
    }

    /** Cari booking dengan kode booking + tanggal lahir. */
    public function cek(Request $request, Outlet $outlet): RedirectResponse
    {
        $this->pakaiOutlet($outlet);
        $data = $request->validate(['kode_booking' => 'required|string|max:12', 'tanggal_lahir' => 'required|date'], [], ['kode_booking' => 'kode booking', 'tanggal_lahir' => 'tanggal lahir']);
        $k = $this->cariBooking($data['kode_booking'], $data['tanggal_lahir']);

        return redirect()->route('booking.tiket', [$outlet->kode, $k->kode_booking]);
    }

    public function batal(Request $request, Outlet $outlet): RedirectResponse
    {
        $this->pakaiOutlet($outlet);
        $data = $request->validate(['kode_booking' => 'required|string|max:12', 'tanggal_lahir' => 'required|date'], [], ['tanggal_lahir' => 'tanggal lahir']);
        $k = $this->cariBooking($data['kode_booking'], $data['tanggal_lahir']);

        $dibatalkan = Kunjungan::whereKey($k->id)->where('status', 'booking')->update(['status' => 'batal']);

        return redirect()->route('booking.tiket', [$outlet->kode, $k->kode_booking])
            ->with($dibatalkan ? 'success' : 'error', $dibatalkan ? 'Booking dibatalkan.' : 'Booking tidak dapat dibatalkan karena sudah check-in atau dibatalkan.');
    }

    private function cariBooking(string $kode, string $tanggalLahir): Kunjungan
    {
        $k = Kunjungan::with('pasien')->where('kode_booking', strtoupper(trim($kode)))->first();
        if (! $k || $k->pasien->tanggal_lahir?->toDateString() !== Carbon::parse($tanggalLahir)->toDateString()) {
            throw ValidationException::withMessages(['kode_booking' => 'Kode booking atau tanggal lahir tidak cocok.']);
        }

        return $k;
    }

    /** Pasien lama: No. RM atau NIK harus cocok dengan tanggal lahir. Pesan gagal dibuat sama agar tidak membocorkan data. */
    private function verifikasi(string $identitas, string $tanggalLahir): Pasien
    {
        $identitas = strtoupper(trim($identitas));
        $pasien = Pasien::where(fn ($q) => $q->where('no_rm', $identitas)->orWhere('nik', $identitas))
            ->whereDate('tanggal_lahir', Carbon::parse($tanggalLahir))->first();
        if (! $pasien) {
            throw ValidationException::withMessages(['identitas' => 'Data pasien tidak ditemukan. Periksa No. RM/NIK dan tanggal lahir, atau pilih "Pasien baru".']);
        }

        return $pasien;
    }

    /** @param  array<string, mixed>  $data */
    private function pasienBaru(array $data): Pasien
    {
        if (Pasien::where('nik', $data['nik'])->exists()) {
            throw ValidationException::withMessages(['nik' => 'NIK sudah terdaftar. Pilih "Pasien lama" dan masukkan NIK beserta tanggal lahir.']);
        }

        return Pasien::create([
            'no_rm' => Pasien::nextNoRm(), 'nik' => $data['nik'], 'nama' => $data['nama'], 'jenis_kelamin' => $data['jenis_kelamin'],
            'tanggal_lahir' => $data['tanggal_lahir'], 'telepon' => $data['telepon'], 'alamat' => $data['alamat'] ?? null,
            'penjamin_id' => $data['penjamin_id'],
        ]);
    }

    private function antreanSebelum(Kunjungan $k): int
    {
        return Kunjungan::whereDate('tanggal', $k->tanggal)->where('poli_id', $k->poli_id)
            ->where('no_antrian', '<', $k->no_antrian)->whereIn('status', ['booking', 'menunggu', 'dipanggil'])->count();
    }

    /** @return Collection<int, Penjamin> */
    private function penjaminOnline()
    {
        return Penjamin::active()->where('jenis', '!=', 'bpjs')->orderByRaw("jenis = 'umum' DESC")->orderBy('nama')->get();
    }
}
