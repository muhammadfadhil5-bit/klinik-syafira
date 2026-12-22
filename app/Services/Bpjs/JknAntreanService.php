<?php

namespace App\Services\Bpjs;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Logika WS Antrean FKTP sisi faskes (dipanggil oleh Mobile JKN melalui BPJS).
 * Setiap method mengembalikan array siap-JSON: { response?, metadata: { message, code } }.
 * Kode metadata: 200 berhasil, 201 gagal, 202 pasien baru (harus registrasi).
 */
class JknAntreanService
{
    public const KETERANGAN = 'Peserta harap datang 30 menit lebih awal untuk verifikasi di loket pendaftaran.';

    public function __construct(private BpjsService $bpjs) {}

    public static function ok(mixed $response = null, string $message = 'Ok'): array
    {
        return ($response === null ? [] : ['response' => $response]) + ['metadata' => ['message' => $message, 'code' => 200]];
    }

    public static function fail(string $message, int $code = 201): array
    {
        return ['metadata' => ['message' => $message, 'code' => $code]];
    }

    /** GET antrean/status/{kodepoli}/{tanggalperiksa} — status per dokter pada poli. */
    public function status(string $kodepoli, string $tanggal): array
    {
        $tgl = $this->tanggal($tanggal);
        if (is_string($tgl)) {
            return self::fail($tgl);
        }

        $dokters = Dokter::with('poli')->active()
            ->whereHas('poli', fn ($q) => $q->active()->where('kd_poli_bpjs', $kodepoli))->orderBy('nama')->get()
            ->filter(fn (Dokter $d) => $d->hadirPada($tgl));
        if ($dokters->isEmpty()) {
            return self::fail('Poli tidak ditemukan atau tidak memiliki jadwal dokter.');
        }

        return self::ok($dokters->map(function (Dokter $d) use ($tgl) {
            $base = Kunjungan::where('dokter_id', $d->id)->whereDate('tanggal', $tgl)->where('status', '!=', 'batal');

            return [
                'namapoli' => $d->poli->nama,
                'totalantrean' => (clone $base)->count(),
                'sisaantrean' => (clone $base)->whereIn('status', ['booking', 'menunggu'])->count(),
                'antreanpanggil' => $this->sedangDipanggil($d->poli_id, $tgl),
                'keterangan' => '',
                'kodedokter' => self::kodeDokter($d),
                'namadokter' => $d->nama,
                'jampraktek' => (string) $d->jamPraktekPada($tgl),
            ];
        })->values()->all());
    }

    /** POST antrean — ambil nomor antrean. */
    public function ambil(array $in): array
    {
        $v = Validator::make($in, [
            'nomorkartu' => 'required|digits:13', 'nik' => 'nullable|digits:16', 'kodepoli' => 'required|string|max:5',
            'tanggalperiksa' => 'required|string', 'keluhan' => 'nullable|string|max:500', 'kodedokter' => 'required',
            'jampraktek' => 'nullable|string|max:20', 'norm' => 'nullable|string|max:20', 'nohp' => 'nullable|string|max:20',
        ], [], ['nomorkartu' => 'nomor kartu', 'kodepoli' => 'kode poli', 'tanggalperiksa' => 'tanggal periksa', 'kodedokter' => 'kode dokter']);
        if ($v->fails()) {
            return self::fail($v->errors()->first());
        }

        $tgl = $this->tanggal($in['tanggalperiksa']);
        if (is_string($tgl)) {
            return self::fail($tgl);
        }
        if ($tgl->lt(today())) {
            return self::fail('Tanggal periksa tidak boleh tanggal yang sudah lewat.');
        }
        $max = (int) config('bpjs.jkn_max_hari', 7);
        if ($tgl->gt(today()->addDays($max))) {
            return self::fail("Pengambilan antrean maksimal $max hari ke depan.");
        }
        if ($tgl->isSunday()) {
            return self::fail('Faskes tidak melayani pada hari Minggu.');
        }

        $dokter = Dokter::with('poli')->active()->where('kd_dokter_bpjs', (string) $in['kodedokter'])->first();
        if (! $dokter || ! $dokter->poli?->is_active || $dokter->poli->eksekutif || $dokter->poli->igd || $dokter->poli->vk || $dokter->poli->fisio || $dokter->poli->mcu || $dokter->poli->ambulans || $dokter->poli->kd_poli_bpjs !== (string) $in['kodepoli']) {
            return self::fail('Jadwal dokter tidak ditemukan pada poli tersebut.');
        }
        if (! $dokter->hadirPada($tgl)) {
            $pengganti = $dokter->penggantiPada($tgl);

            return self::fail('Dokter tidak praktik pada tanggal tersebut.'.($pengganti ? ' Silakan pilih '.$pengganti->nama.'.' : ''));
        }
        if ($tgl->isToday() && preg_match('/-(\d{2}:\d{2})$/', (string) $dokter->jamPraktekPada($tgl), $m) && now()->format('H:i') >= $m[1]) {
            return self::fail('Jam praktek dokter hari ini sudah berakhir.');
        }

        $pasien = Pasien::where('no_kartu', $in['nomorkartu'])->first()
            ?? (! empty($in['nik']) ? Pasien::where('nik', $in['nik'])->first() : null);
        if (! $pasien) {
            return self::fail('Data pasien ini tidak ditemukan, silakan melakukan registrasi pasien baru.', 202);
        }

        $penjamin = Penjamin::active()->where('jenis', 'bpjs')->first();
        if (! $penjamin) {
            return self::fail('Penjamin BPJS belum diatur di faskes.');
        }

        try {
            $k = DB::transaction(function () use ($in, $tgl, $dokter, $pasien, $penjamin) {
                Dokter::whereKey($dokter->id)->lockForUpdate()->first(); // serialisasi cek kuota & duplikat
                Pasien::whereKey($pasien->id)->lockForUpdate()->first(); // urutan kunci sama dengan loket pendaftaran

                $sudah = Kunjungan::where('pasien_id', $pasien->id)->whereDate('tanggal', $tgl)->where('status', '!=', 'batal')
                    ->whereHas('poli', fn ($q) => $q->where('kd_poli_bpjs', $in['kodepoli']))->exists();
                if ($sudah) {
                    throw new \DomainException('Nomor antrean hanya dapat diambil 1 kali pada tanggal dan poli yang sama.');
                }

                $terisi = Kunjungan::where('dokter_id', $dokter->id)->whereDate('tanggal', $tgl)->where('status', '!=', 'batal')->count();
                if ($terisi >= $dokter->kuota_harian) {
                    throw new \DomainException('Kuota antrean dokter pada tanggal tersebut sudah penuh.');
                }

                $pasien->update(array_filter([
                    'no_kartu' => $pasien->no_kartu ?: $in['nomorkartu'],
                    'telepon' => $in['nohp'] ?? null,
                ]));

                return Kunjungan::daftarkan([
                    'pasien_id' => $pasien->id, 'poli_id' => $dokter->poli_id, 'dokter_id' => $dokter->id,
                    'penjamin_id' => $penjamin->id, 'keluhan' => $in['keluhan'] ?? null,
                    'sumber' => 'mobile_jkn', 'jam_praktek' => $in['jampraktek'] ?? $dokter->jamPraktekPada($tgl),
                    // Seperti booking lain: wajib check-in di Pendaftaran dulu sebelum masuk antrean poli (spec Kepesertaan D14)
                    'status' => 'booking', 'kode_booking' => Kunjungan::kodeBookingBaru(),
                    'bpjs_status' => 'belum', 'bpjs_antrean' => 'terkirim',
                ], $tgl);
            });
        } catch (\DomainException $e) {
            return self::fail($e->getMessage());
        }

        $k->load('poli');

        return self::ok([
            'nomorantrean' => $k->kode_antrian,
            'angkaantrean' => $k->no_antrian,
            'namapoli' => $k->poli->nama,
            'sisaantrean' => $this->sisaSebelum($k),
            'antreanpanggil' => $this->sedangDipanggil($k->poli_id, $tgl),
            'keterangan' => self::KETERANGAN,
        ]);
    }

    /** GET antrean/sisapeserta/{nomorkartu}/{kodepoli}/{tanggalperiksa} */
    public function sisa(string $nomorkartu, string $kodepoli, string $tanggal): array
    {
        $tgl = $this->tanggal($tanggal);
        if (is_string($tgl)) {
            return self::fail($tgl);
        }

        $k = $this->cari($nomorkartu, $kodepoli, $tgl);
        if (! $k) {
            return self::fail('Antrean tidak ditemukan.');
        }

        return self::ok([
            'nomorantrean' => $k->kode_antrian,
            'namapoli' => $k->poli->nama,
            'sisaantrean' => in_array($k->status, ['booking', 'menunggu'], true) ? $this->sisaSebelum($k) : 0,
            'antreanpanggil' => $this->sedangDipanggil($k->poli_id, $tgl),
            'keterangan' => in_array($k->status, ['booking', 'menunggu'], true) ? self::KETERANGAN : 'Status antrean: '.$k->statusLabel(),
        ]);
    }

    /** PUT antrean/batal */
    public function batal(array $in): array
    {
        $v = Validator::make($in, [
            'tanggalperiksa' => 'required|string', 'kodepoli' => 'required|string|max:5',
            'nomorkartu' => 'required|digits:13', 'alasan' => 'required|string|max:200',
        ], [], ['nomorkartu' => 'nomor kartu', 'kodepoli' => 'kode poli', 'tanggalperiksa' => 'tanggal periksa']);
        if ($v->fails()) {
            return self::fail($v->errors()->first());
        }

        $tgl = $this->tanggal($in['tanggalperiksa']);
        if (is_string($tgl)) {
            return self::fail($tgl);
        }

        $k = $this->cari($in['nomorkartu'], $in['kodepoli'], $tgl);
        if (! $k) {
            return self::fail('Antrean tidak ditemukan atau sudah dibatalkan.');
        }
        if (! in_array($k->status, ['booking', 'menunggu', 'dipanggil'], true)) {
            return self::fail('Pasien sudah dilayani, antrean tidak dapat dibatalkan.');
        }

        $k->update(['status' => 'batal', 'bpjs_antrean_error' => 'Dibatalkan via Mobile JKN: '.$in['alasan']]);
        if ($k->bpjs_status !== null && $k->bpjs_status !== 'dibatalkan') {
            try {
                $this->bpjs->hapusPendaftaran($k);
            } catch (PcareException) {
                // pendaftaran PCare dapat dihapus ulang dari menu Bridging BPJS
            }
        }

        return self::ok();
    }

    /** POST peserta — registrasi pasien baru dari Mobile JKN. */
    public function pasienBaru(array $in): array
    {
        $v = Validator::make($in, [
            'nomorkartu' => 'required|digits:13', 'nik' => 'required|digits:16', 'nomorkk' => 'nullable|string|max:20',
            'nama' => 'required|string|max:100', 'jeniskelamin' => 'required|in:L,P', 'tanggallahir' => 'required|string',
            'nohp' => 'nullable|string|max:20', 'alamat' => 'nullable|string|max:255',
        ], [], ['nomorkartu' => 'nomor kartu', 'jeniskelamin' => 'jenis kelamin', 'tanggallahir' => 'tanggal lahir']);
        if ($v->fails()) {
            return self::fail($v->errors()->first());
        }

        $lahir = $this->tanggal($in['tanggallahir']);
        if (is_string($lahir) || $lahir->gt(today())) {
            return self::fail('Tanggal lahir tidak valid.');
        }

        if (Pasien::where('no_kartu', $in['nomorkartu'])->orWhere('nik', $in['nik'])->exists()) {
            return self::fail('Data peserta sudah pernah dientrikan.');
        }
        $penjamin = Penjamin::active()->where('jenis', 'bpjs')->first();
        if (! $penjamin) {
            return self::fail('Penjamin BPJS belum diatur di faskes.');
        }

        $rtrw = ! empty($in['rt']) || ! empty($in['rw']) ? 'RT '.($in['rt'] ?? '-').'/RW '.($in['rw'] ?? '-') : null;
        $alamat = collect([$in['alamat'] ?? null, $rtrw, $in['namakel'] ?? null, $in['namakec'] ?? null, $in['namadati2'] ?? null, $in['namaprop'] ?? null])
            ->filter()->join(', ');

        $p = DB::transaction(fn () => Pasien::create([
            'no_rm' => Pasien::nextNoRm(), 'nik' => $in['nik'], 'nama' => mb_convert_case($in['nama'], MB_CASE_TITLE),
            'jenis_kelamin' => $in['jeniskelamin'], 'tanggal_lahir' => $lahir, 'telepon' => $in['nohp'] ?? null,
            'alamat' => $alamat ?: null, 'penjamin_id' => $penjamin->id, 'no_kartu' => $in['nomorkartu'], 'sumber_data' => 'mobile_jkn',
        ]));

        return self::ok(['norm' => $p->no_rm], 'Harap datang ke loket pendaftaran untuk melengkapi data rekam medis.');
    }

    public static function kodeDokter(Dokter $d): int|string
    {
        return is_numeric($d->kd_dokter_bpjs) ? (int) $d->kd_dokter_bpjs : (string) $d->kd_dokter_bpjs;
    }

    private function cari(string $nomorkartu, string $kodepoli, Carbon $tgl): ?Kunjungan
    {
        return Kunjungan::with('poli')->whereDate('tanggal', $tgl)->where('status', '!=', 'batal')
            ->whereHas('pasien', fn ($q) => $q->where('no_kartu', $nomorkartu))
            ->whereHas('poli', fn ($q) => $q->where('kd_poli_bpjs', $kodepoli))
            ->latest('id')->first();
    }

    private function sisaSebelum(Kunjungan $k): int
    {
        return Kunjungan::where('poli_id', $k->poli_id)->whereDate('tanggal', $k->tanggal)
            ->whereIn('status', ['booking', 'menunggu'])->where('no_antrian', '<', $k->no_antrian)->count();
    }

    private function sedangDipanggil(int $poliId, Carbon $tgl): string
    {
        $k = Kunjungan::with('poli')->where('poli_id', $poliId)->whereDate('tanggal', $tgl)
            ->whereNotNull('dipanggil_at')->where('status', '!=', 'batal')->latest('dipanggil_at')->first();

        return $k?->kode_antrian ?? '-';
    }

    private function tanggal(?string $t): Carbon|string
    {
        if (! $t || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) {
            return 'Format tanggal tidak sesuai, gunakan yyyy-mm-dd.';
        }
        $d = rescue(fn () => Carbon::createFromFormat('!Y-m-d', $t), null, false);

        return $d && $d->format('Y-m-d') === $t ? $d : 'Tanggal tidak valid.';
    }
}
