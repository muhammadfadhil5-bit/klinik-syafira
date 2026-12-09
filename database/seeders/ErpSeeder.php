<?php

namespace Database\Seeders;

use App\Http\Controllers\Erp\SdmController;
use App\Models\Aset;
use App\Models\Dokter;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pegawai;
use App\Models\Pembelian;
use App\Models\PelunasanPiutang;
use App\Models\Penjamin;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Erp\Akuntansi;
use App\Services\Erp\Piutang;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/** Data ERP contoh (fiktif): supplier, pegawai, PO, aset, gaji, pelunasan klaim, beban operasional. */
class ErpSeeder extends Seeder
{
    public function run(): void
    {
        $orgOutlets = Outlet::active()->orderBy('kode')->get();
        $suppliers = collect([
            ['SUP-01', 'PT Contoh Farma Distribusi', 30], ['SUP-02', 'CV Contoh Alkes Sejahtera', 14], ['SUP-03', 'PT Contoh Medika Nusantara', 45],
        ])->map(fn ($s) => Supplier::create(['kode' => $s[0], 'nama' => $s[1], 'termin_hari' => $s[2], 'alamat' => 'Jl. Contoh Industri No. '.rand(1, 99), 'telepon' => '(021) 555-01'.rand(10, 99)]));

        $keu = User::create(['name' => 'Nina Keuangan', 'username' => 'keuangan', 'email' => 'keuangan@klinik.test', 'password' => 'password', 'role' => 'keuangan']);
        $owner = User::create(['name' => 'Owner Klinik (Demo)', 'username' => 'owner', 'email' => 'owner@klinik.test', 'password' => 'password', 'role' => 'manajer']);
        $inv = User::create(['name' => 'Rudi Gudang', 'username' => 'inventory', 'email' => 'inventory@klinik.test', 'password' => 'password', 'role' => 'inventory']);
        $pur = User::create(['name' => 'Sinta Purchasing', 'username' => 'purchasing', 'email' => 'purchasing@klinik.test', 'password' => 'password', 'role' => 'purchasing']);
        $keu->outlets()->sync($orgOutlets->pluck('id'));
        $owner->outlets()->sync($orgOutlets->pluck('id'));
        $inv->outlets()->sync($orgOutlets->pluck('id'));
        $pur->outlets()->sync($orgOutlets->pluck('id'));

        foreach ($orgOutlets as $outlet) {
            Outlet::pakai($outlet);
            Auth::setUser($keu);
            $mulai = today()->subMonthsNoOverflow(2)->startOfMonth();

            // Modal awal & beban operasional
            Akuntansi::catat($mulai, 'Setoran modal awal pemilik', 'manual', [['bank', 250_000_000, 0], ['modal', 0, 250_000_000]]);
            $akunBeban = \App\Models\Akun::whereIn('kode', ['6-2100', '6-2200', '6-2300'])->pluck('id', 'kode');
            for ($m = 2; $m >= 0; $m--) {
                $tgl = today()->subMonthsNoOverflow($m)->startOfMonth()->addDays(4);
                if ($tgl->isFuture()) continue;
                Akuntansi::catat($tgl, 'Bayar listrik, air & internet', 'manual', [[$akunBeban['6-2100'], $outlet->kode === 'A' ? 3_200_000 : 2_100_000, 0], ['bank', 0, $outlet->kode === 'A' ? 3_200_000 : 2_100_000]]);
                Akuntansi::catat($tgl, 'Sewa gedung bulanan', 'manual', [[$akunBeban['6-2200'], $outlet->kode === 'A' ? 8_000_000 : 6_500_000, 0], ['bank', 0, $outlet->kode === 'A' ? 8_000_000 : 6_500_000]]);
            }

            // Aset
            foreach ([['USG 2D Portable', 'alat_medis', 85_000_000, 96], ['Dental unit lengkap', 'alat_medis', 120_000_000, 120], ['Komputer & printer pendaftaran', 'it', 18_000_000, 48],
                         ['Renovasi ruang tunggu', 'gedung', 60_000_000, 120], ['Sepeda motor operasional', 'kendaraan', 22_000_000, 60]] as $i => $a) {
                if ($outlet->kode === 'B' && $i === 1) continue;
                $aset = Aset::create(['kode' => "AST-{$outlet->kode}-".str_pad($i + 1, 3, '0', STR_PAD_LEFT), 'nama' => $a[0], 'kategori' => $a[1], 'harga_perolehan' => $a[2],
                    'umur_bulan' => $a[3], 'tgl_perolehan' => $mulai, 'lokasi' => ['Poli', 'Poli Gigi', 'Pendaftaran', 'Lobi', 'Parkir'][$i], 'sumber_dana' => 'bank',
                    'kondisi' => $i === 2 && $outlet->kode === 'A' ? 'perbaikan' : 'baik']);
                Akuntansi::perolehanAset($aset);
            }
            foreach ([2, 1] as $m) Akuntansi::susutkan(today()->subMonthsNoOverflow($m)->format('Y-m'));

            // Pembelian: 2 PO diterima (1 lunas, 1 belum), 1 PO menunggu
            $obats = Obat::orderBy('id')->get();
            foreach ([[35, true, true], [12, true, false], [2, false, false]] as $n => [$hariLalu, $diterima, $lunas]) {
                $tgl = today()->subDays($hariLalu);
                $po = Pembelian::create(['no_po' => $outlet->awalan('PO').$tgl->format('ym').str_pad($n + 1, 4, '0', STR_PAD_LEFT), 'supplier_id' => $suppliers[$n % 3]->id,
                    'tanggal' => $tgl, 'ppn_persen' => 11, 'status' => 'dipesan', 'user_id' => $keu->id]);
                foreach ($obats->random(min(4, $obats->count())) as $o) {
                    $qty = in_array($o->satuan, ['Tablet', 'Kapsul']) ? 500 : 30;
                    $po->items()->create(['obat_id' => $o->id, 'qty' => $qty, 'harga' => $o->harga_beli, 'subtotal' => $qty * $o->harga_beli]);
                }
                $po->load('items.obat');
                $po->hitung();
                $po->save();
                if (! $diterima) continue;
                foreach ($po->items as $it) $it->obat->terimaPembelian($it->qty, (float) $it->harga, $po->no_po, today()->addYear()->toDateString());
                $po->update(['status' => 'diterima', 'no_faktur' => 'FKT/'.$tgl->format('ymd').'/'.($n + 1), 'tanggal_terima' => $tgl->copy()->addDays(2),
                    'jatuh_tempo' => $tgl->copy()->addDays(2 + $po->supplier->termin_hari), 'diterima_oleh' => $keu->id]);
                Akuntansi::penerimaanBarang($po->load('supplier'));
                if ($lunas) {
                    $b = $po->pembayarans()->create(['tanggal' => $tgl->copy()->addDays(20), 'jumlah' => $po->total, 'akun' => 'bank', 'user_id' => $keu->id]);
                    $po->update(['dibayar' => $po->total]);
                    Akuntansi::bayarHutang($b->load('pembelian.supplier'));
                }
            }

            // Pegawai: dokter terhubung ke data dokter, plus staf non-medis
            foreach (Dokter::orderBy('id')->get() as $i => $d) {
                Dokter::whereKey($d->id)->update(['jasa_konsul_persen' => $d->spesialis && str_contains($d->spesialis, 'Sp') ? 60 : 40, 'jasa_tindakan_persen' => 30]);
                Pegawai::create(['nip' => "{$outlet->kode}-D".str_pad($i + 1, 3, '0', STR_PAD_LEFT), 'nama' => $d->nama, 'jabatan' => $d->spesialis ?: 'Dokter', 'unit' => $d->poli?->nama,
                    'status' => str_contains((string) $d->spesialis, 'Sp') ? 'mitra' : 'tetap', 'dokter_id' => $d->id, 'user_id' => $d->user_id,
                    'gaji_pokok' => str_contains((string) $d->spesialis, 'Sp') ? 0 : 6_000_000, 'tunjangan' => str_contains((string) $d->spesialis, 'Sp') ? 0 : 1_000_000,
                    'no_str' => 'STR-'.rand(100000, 999999), 'str_berlaku' => today()->addMonths($i === 1 ? 2 : 30), 'sip_berlaku' => today()->addMonths($i === 0 ? 1 : 18),
                    'npwp' => '00.000.000.'.$i.'-000.000', 'tgl_masuk' => $mulai->copy()->subYears(2)]);
            }
            foreach ([['Perawat Pelaksana', 'Keperawatan', 4_500_000, 500_000], ['Apoteker', 'Farmasi', 5_500_000, 750_000], ['Petugas Pendaftaran', 'Front office', 3_800_000, 300_000],
                         ['Kasir', 'Keuangan', 3_800_000, 300_000], ['Staf Kebersihan', 'Umum', 3_200_000, 200_000]] as $i => $p) {
                Pegawai::create(['nip' => "{$outlet->kode}-S".str_pad($i + 1, 3, '0', STR_PAD_LEFT), 'nama' => $p[0].' '.$outlet->kode, 'jabatan' => $p[0], 'unit' => $p[1],
                    'status' => $i === 4 ? 'kontrak' : 'tetap', 'gaji_pokok' => $p[2], 'tunjangan' => $p[3], 'tgl_masuk' => $mulai->copy()->subYear(),
                    'str_berlaku' => $i < 2 ? today()->addYears(2) : null]);
            }

            // Penggajian bulan lalu (dibayar)
            $g = SdmController::buatDraft(today()->subMonthNoOverflow()->format('Y-m'));
            $g->update(['status' => 'dibayar', 'tanggal_bayar' => today()->startOfMonth(), 'akun' => 'bank']);
            Akuntansi::penggajian($g->load('items'));

            // Pelunasan sebagian klaim penjamin
            foreach (Piutang::perPenjamin([$outlet->id]) as $p) {
                if ($p->saldo < 100_000) continue;
                $bayar = round($p->umur30 + $p->umur60 > 0 ? ($p->umur30 + $p->umur60) * 0.97 : $p->saldo * 0.4, -3);
                $selisih = round(($p->umur30 + $p->umur60) * 0.03, -3);
                if ($bayar + $selisih > $p->saldo) $selisih = 0;
                if ($bayar <= 0 || $bayar + $selisih > $p->saldo) continue;
                $l = PelunasanPiutang::create(['penjamin_id' => $p->id, 'tanggal' => today()->subDays(3), 'jumlah' => $bayar, 'selisih' => $selisih, 'akun' => 'bank',
                    'no_bukti' => 'BAST/'.strtoupper(substr($p->nama, 0, 4)).'/'.today()->format('ym'), 'user_id' => $keu->id]);
                Akuntansi::pelunasanPiutang($l->load('penjamin'));
            }
        }
        Auth::forgetUser();
        Outlet::pakai(Outlet::bawaan());
    }
}
