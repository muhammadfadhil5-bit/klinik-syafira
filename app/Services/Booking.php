<?php

namespace App\Services;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Booking pendaftaran untuk tanggal mendatang (dari petugas atau halaman booking online pasien).
 *
 * Nomor antrean diberikan saat booking dan memakai penomoran yang sama dengan loket & Mobile JKN.
 * Kunjungan berstatus "booking" sampai pasien check-in di loket (menjadi "menunggu" + skrining).
 * Booking yang tidak check-in sampai akhir hari dibatalkan otomatis.
 */
class Booking
{
    /** Batas hari ke depan untuk booking (setelan outlet "booking_maks_hari"). */
    public static function maksHari(): int
    {
        return max(1, (int) Outlet::aktif()->setelan('booking_maks_hari', 14));
    }

    /**
     * Buat booking. Validasi tanggal, jam praktek, kuota dokter, dan duplikat pasien di poli yang sama.
     *
     * @param  array{pasien_id: int, poli_id: int, dokter_id: int, penjamin_id: int, keluhan?: string|null}  $data
     */
    public static function buat(array $data, Carbon $tanggal, string $sumber): Kunjungan
    {
        $tanggal = $tanggal->copy()->startOfDay();
        self::pastikanTanggal($tanggal);

        return DB::transaction(function () use ($data, $tanggal, $sumber): Kunjungan {
            // Urutan kunci sama dengan loket & WS Mobile JKN (dokter → pasien)
            $dokter = self::dokterBertugas(Dokter::findOrFail($data['dokter_id']), $tanggal);
            $dokter = Dokter::whereKey($dokter->id)->lockForUpdate()->firstOrFail();
            Pasien::whereKey($data['pasien_id'])->lockForUpdate()->firstOrFail();

            if ((int) $dokter->poli_id !== (int) $data['poli_id']) {
                throw ValidationException::withMessages(['dokter_id' => 'Dokter tidak bertugas di poli yang dipilih.']);
            }
            self::pastikanPoliBolehDipakai($data['poli_id'], $data['penjamin_id']);
            if ($tanggal->isToday() && preg_match('/-(\d{2}:\d{2})$/', (string) $dokter->jamPraktekPada($tanggal), $m) && now()->format('H:i') >= $m[1]) {
                throw ValidationException::withMessages(['tanggal' => 'Jam praktek dokter hari ini sudah berakhir.']);
            }

            $sudah = Kunjungan::where('pasien_id', $data['pasien_id'])->where('poli_id', $data['poli_id'])
                ->whereDate('tanggal', $tanggal)->whereNotIn('status', ['batal', 'selesai'])->exists();
            if ($sudah) {
                throw ValidationException::withMessages(['pasien_id' => 'Pasien sudah memiliki antrean di poli ini pada tanggal tersebut.']);
            }

            $terisi = Kunjungan::where('dokter_id', $dokter->id)->whereDate('tanggal', $tanggal)->where('status', '!=', 'batal')->count();
            if ($terisi >= $dokter->kuota_harian) {
                throw ValidationException::withMessages(['dokter_id' => 'Kuota dokter pada tanggal tersebut sudah penuh.']);
            }

            $kunjungan = Kunjungan::daftarkan([
                'pasien_id' => $data['pasien_id'], 'poli_id' => $data['poli_id'], 'dokter_id' => $dokter->id,
                'penjamin_id' => $data['penjamin_id'], 'keluhan' => $data['keluhan'] ?? null,
                'sumber' => $sumber, 'jam_praktek' => $dokter->jamPraktekPada($tanggal),
            ], $tanggal);
            $kunjungan->update(['status' => 'booking', 'kode_booking' => Kunjungan::kodeBookingBaru()]);

            return $kunjungan;
        });
    }

    /**
     * Dokter yang benar-benar bertugas pada tanggal tersebut: dokter yang dipilih, atau dokter penggantinya
     * bila dokter yang dipilih tidak hadir. Tanpa pengganti, pendaftaran ditolak.
     */
    public static function dokterBertugas(Dokter $dokter, Carbon $tanggal): Dokter
    {
        if ($dokter->hadirPada($tanggal)) {
            if (! $dokter->praktikPada($tanggal)) {
                throw ValidationException::withMessages(['dokter_id' => "{$dokter->nama} tidak dijadwalkan praktik pada {$tanggal->translatedFormat('l, d M Y')}. Pilih dokter lain."]);
            }

            return $dokter;
        }
        $pengganti = $dokter->penggantiPada($tanggal);
        if (! $pengganti) {
            $khusus = $dokter->jadwalKhususPada($tanggal);
            throw ValidationException::withMessages(['dokter_id' => "{$dokter->nama} tidak praktik pada {$tanggal->translatedFormat('d M Y')}"
                .($khusus?->keterangan ? " ({$khusus->keterangan})" : '').'. Pilih dokter lain.']);
        }

        return $pengganti;
    }

    /** Sisa kuota dokter pada tanggal tertentu (0 bila dokter tidak hadir). */
    public static function sisaKuota(Dokter $dokter, Carbon $tanggal): int
    {
        if (! $dokter->hadirPada($tanggal) || ! $dokter->praktikPada($tanggal)) {
            return 0;
        }
        $terisi = Kunjungan::where('dokter_id', $dokter->id)->whereDate('tanggal', $tanggal)->where('status', '!=', 'batal')->count();

        return max(0, (int) $dokter->kuota_harian - $terisi);
    }

    /** Batalkan booking yang tidak check-in sebelum hari ini. */
    public static function batalkanKedaluwarsa(): int
    {
        return Kunjungan::semuaOutlet()->where('status', 'booking')->whereDate('tanggal', '<', today())->update(['status' => 'batal']);
    }

    /** Poli eksekutif hanya bila outlet menyediakan layanannya, dan tidak untuk pasien BPJS. */
    public static function pastikanPoliBolehDipakai(int|string $poliId, int|string $penjaminId): void
    {
        $poli = Poli::find($poliId);
        if ($poli?->igd) {
            throw ValidationException::withMessages(['poli_id' => 'Pasien gawat darurat didaftarkan melalui menu IGD.']);
        }
        if ($poli?->vk) {
            throw ValidationException::withMessages(['poli_id' => 'Ibu bersalin didaftarkan melalui menu Persalinan.']);
        }
        if ($poli?->fisio) {
            throw ValidationException::withMessages(['poli_id' => 'Sesi fisioterapi didaftarkan melalui menu Fisioterapi.']);
        }
        if ($poli?->ambulans) {
            throw ValidationException::withMessages(['poli_id' => 'Layanan ambulans dicatat melalui menu Ambulans.']);
        }
        if ($poli?->mcu) {
            throw ValidationException::withMessages(['poli_id' => 'Peserta medical check-up didaftarkan melalui menu MCU.']);
        }
        foreach ($poli?->layananWajib() ?? [] as $wajib) {
            if (! Outlet::aktif()->punyaLayanan($wajib)) {
                throw ValidationException::withMessages(['poli_id' => 'Layanan '.Outlet::LAYANAN[$wajib][0].' tidak aktif di outlet ini.']);
            }
        }
        if (! $poli?->eksekutif) {
            return;
        }
        if (Penjamin::find($penjaminId)?->jenis === 'bpjs') {
            throw ValidationException::withMessages(['penjamin_id' => 'Poli eksekutif tidak melayani pasien BPJS. Pilih poli reguler atau cara bayar lain.']);
        }
    }

    private static function pastikanTanggal(Carbon $tanggal): void
    {
        $maks = self::maksHari();
        if ($tanggal->lt(today())) {
            throw ValidationException::withMessages(['tanggal' => 'Tanggal booking tidak boleh tanggal yang sudah lewat.']);
        }
        if ($tanggal->gt(today()->addDays($maks))) {
            throw ValidationException::withMessages(['tanggal' => "Booking maksimal $maks hari ke depan."]);
        }
        if ($tanggal->isSunday()) {
            throw ValidationException::withMessages(['tanggal' => 'Klinik tidak melayani pada hari Minggu.']);
        }
    }
}
