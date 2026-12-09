<?php

namespace Database\Seeders;

use App\Models\Bed;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Ruang;
use App\Models\RawatInap;
use App\Models\Tindakan;
use App\Models\User;
use App\Services\Erp\Akuntansi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/** Rawat inap contoh (fiktif) di outlet yang menyediakan rawat inap. */
class RawatInapSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Outlet::active()->where('rawat_inap', true)->get() as $outlet) {
            Outlet::pakai($outlet);
            Auth::setUser(User::where('role', 'admin')->first());
            $kap = (int) ($outlet->kapasitas_tt ?: 10);
            $ruangs = collect([['VIP', 'Ruang Anggrek (VIP)', 'vip', 650_000, 2], ['K1', 'Ruang Melati (Kelas I)', '1', 400_000, 3], ['K3', 'Ruang Mawar (Kelas III)', '3', 200_000, max(1, $kap - 5)]])
                ->map(function ($r) {
                    $ruang = Ruang::create(['kode' => $r[0], 'nama' => $r[1], 'kelas' => $r[2], 'tarif_harian' => $r[3]]);
                    for ($i = 1; $i <= $r[4]; $i++) $ruang->beds()->create(['kode' => $r[0].'-'.$i]);
                    return $ruang->load('beds');
                });

            $pasiens = Pasien::inRandomOrder()->limit(5)->get();
            $dokters = Dokter::active()->get();
            $icd = Icd10::whereIn('kode', ['A09', 'J06.9', 'E11.9', 'I10', 'R50.9'])->get()->keyBy('kode');
            $obat = Obat::active()->where('stok', '>', 50)->first();
            $tindakan = Tindakan::where('kode', 'TD-007')->first();
            $skenario = [ // [pasien, ruang idx, hari lalu masuk, selesai?, dx]
                [0, 2, 3, false, 'A09'], [1, 1, 1, false, 'I10'], [2, 0, 2, false, 'E11.9'], [3, 2, 6, true, 'J06.9'], [4, 1, 9, true, 'R50.9'],
            ];
            foreach ($skenario as [$pi, $rgi, $lalu, $selesai, $dx]) {
                $p = $pasiens[$pi] ?? null;
                if (! $p) continue;
                $bed = $ruangs[$rgi]->beds->firstWhere('status', 'kosong') ?? Bed::where('status', 'kosong')->first();
                if (! $bed) continue;
                $masuk = now()->subDays($lalu)->setTime(10, 30);
                $d = $dokters->random();
                $ri = RawatInap::create(['no_ranap' => RawatInap::nomorBaru($outlet), 'pasien_id' => $p->id, 'penjamin_id' => $p->penjamin_id, 'dokter_id' => $d->id,
                    'bed_id' => $bed->id, 'asal' => $lalu % 2 ? 'poli' : 'igd', 'diagnosa_masuk' => $icd[$dx]->kode.' '.$icd[$dx]->nama, 'diet' => 'Diet lunak',
                    'masuk_at' => $masuk, 'status' => 'dirawat', 'user_id' => Auth::id(), 'ss_status' => 'belum']);
                $ri->kamars()->create(['bed_id' => $bed->id, 'kelas' => $ruangs[$rgi]->kelas, 'tarif_harian' => $ruangs[$rgi]->tarif_harian, 'mulai' => $masuk, 'alasan' => 'Admisi']);
                $bed->update(['status' => 'terisi']);
                if ($p->penjamin?->jenis === 'umum') {
                    Akuntansi::depositRanap($ri->deposits()->create(['tanggal' => $masuk, 'jumlah' => 1_000_000, 'metode' => 'tunai']), $ri->load('pasien'));
                }

                for ($h = 0; $h <= min($lalu, 4); $h++) {
                    $w = $masuk->copy()->addDays($h)->setTime(7 + ($h % 2), 0);
                    if ($w->isFuture()) break;
                    $ri->cppts()->create(['waktu' => $w, 'profesi' => 'perawat', 'tekanan_darah' => (150 - $h * 6).'/'.(95 - $h * 3), 'nadi' => 104 - $h * 6, 'suhu' => 38.6 - $h * 0.4,
                        'respirasi' => 24 - $h, 'spo2' => 94 + min($h, 4), 'subjektif' => $h === 0 ? 'Lemas, mual' : 'Keluhan berkurang', 'objektif' => 'KU sedang, kesadaran CM',
                        'asesmen' => 'Masalah keperawatan teratasi sebagian', 'plan' => 'Observasi TTV tiap 6 jam', 'user_id' => User::where('role', 'perawat')->first()?->id]);
                    $ri->cppts()->create(['waktu' => $w->copy()->addHours(2), 'profesi' => 'dokter', 'subjektif' => 'Keluhan '.($h ? 'membaik' : 'masih ada'),
                        'objektif' => 'Hemodinamik stabil', 'asesmen' => $icd[$dx]->nama, 'plan' => 'Lanjut terapi, evaluasi besok', 'instruksi' => 'Infus RL 20 tpm',
                        'user_id' => $d->user_id, 'verifikasi_dpjp_by' => $d->user_id, 'verifikasi_dpjp_at' => $w->copy()->addHours(2)]);
                    $ri->tagihans()->create(['tanggal' => $w->toDateString(), 'jenis' => 'visite', 'uraian' => 'Visite '.$d->nama, 'qty' => 1, 'harga' => $d->tarif_konsul, 'subtotal' => $d->tarif_konsul, 'dokter_id' => $d->id]);
                    if ($obat) {
                        $obat->mutasi(-6, 'keluar', 'Rawat inap '.$p->nama, $ri->no_ranap);
                        $ri->tagihans()->create(['tanggal' => $w->toDateString(), 'jenis' => 'obat', 'uraian' => $obat->nama.' ('.$obat->satuan.')', 'qty' => 6, 'harga' => $obat->harga_jual, 'subtotal' => 6 * $obat->harga_jual, 'obat_id' => $obat->id]);
                    }
                }
                if ($tindakan) $ri->tagihans()->create(['tanggal' => $masuk->toDateString(), 'jenis' => 'tindakan', 'uraian' => $tindakan->nama, 'qty' => 2, 'harga' => $tindakan->tarif, 'subtotal' => 2 * $tindakan->tarif, 'tindakan_id' => $tindakan->id]);
                $ri->tagihans()->create(['tanggal' => $masuk->toDateString(), 'jenis' => 'lain', 'uraian' => 'Cairan infus & set infus', 'qty' => 3, 'harga' => 35_000, 'subtotal' => 105_000]);

                if ($selesai) {
                    $keluar = $masuk->copy()->addDays($lalu - 1)->setTime(11, 0);
                    $ri->kamars()->update(['selesai' => $keluar]);
                    $bed->update(['status' => 'kosong']);
                    $ri->update(['keluar_at' => $keluar, 'status' => 'pulang', 'cara_pulang' => 'membaik', 'icd10_id' => $icd[$dx]->id, 'bed_id' => $bed->id,
                        'resume' => "Pasien dirawat dengan {$icd[$dx]->nama}. Mendapat terapi cairan dan simptomatik. Kondisi membaik, tanda vital stabil.",
                        'obat_pulang' => 'Paracetamol 500 mg 3x1 bila demam', 'instruksi_pulang' => 'Minum cukup, kontrol bila keluhan berulang', 'tanggal_kontrol' => today()->addDays(5)]);
                    $r = $ri->fresh()->rincian();
                    $tanggung = $p->penjamin?->jenis === 'umum' ? 0 : $r['total'];
                    $ri->update(['no_invoice' => $outlet->awalan('INVRI').$keluar->format('ymd').str_pad((string) $ri->id, 3, '0', STR_PAD_LEFT), 'total' => $r['total'],
                        'ditanggung_penjamin' => $tanggung, 'deposit_dipakai' => $r['deposit'], 'dibayar' => $r['total'] - $tanggung - $r['deposit'],
                        'metode' => $tanggung ? 'penjamin' : 'tunai', 'lunas_at' => $keluar->copy()->addHour(), 'kasir_id' => User::where('role', 'kasir')->first()?->id, 'status' => 'lunas']);
                    Akuntansi::pelunasanRanap($ri->fresh()->load('pasien'), $r['per_jenis']);
                }
            }
            Bed::whereIn('ruang_id', $ruangs->pluck('id'))->where('status', 'kosong')->limit(1)->update(['status' => 'dibersihkan']);
        }
        Auth::forgetUser();
        Outlet::pakai(Outlet::bawaan());
    }
}
