<?php

namespace Database\Seeders;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Imunisasi;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Odontogram;
use App\Models\Organisasi;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Pembayaran;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Tindakan;
use App\Models\User;
use App\Models\Vaksin;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Data contoh (dummy) — seluruh nama pasien dan data klinis adalah fiktif.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $faker = Faker::create('id_ID');
        $faker->seed(2026);

        // ---- Organisasi → outlet (data fiktif) ----
        $org = Organisasi::utama();
        $org->update(['nama' => 'Syafira Group (Demo)', 'nama_badan_hukum' => 'PT Contoh Sehat Bersama', 'npwp' => '00.000.000.0-000.000',
            'alamat' => 'Jl. Contoh Manajemen No. 1, Kota Anda', 'telepon' => '(021) 000-0001', 'email' => 'manajemen@klinik.test', 'penanggung_jawab' => 'Owner Demo']);
        $catatan = 'Terima kasih telah berobat. Simpan kwitansi ini sebagai bukti pembayaran yang sah.';
        $outlet = Outlet::updateOrCreate(['kode' => config('klinik.outlet_kode', 'A')], [
            'organisasi_id' => $org->id, 'nama' => 'Klinik Pratama Syafira Pusat', 'jenis_klinik' => 'pratama', 'rawat_inap' => false,
            'alamat' => 'Jl. Contoh Sehat No. 2, Kota Anda', 'telepon' => '(021) 000-0000', 'email' => 'pusat@klinik.test', 'kode_faskes_bpjs' => '0114U163',
            'pengaturan' => ['biaya_admin' => 5000, 'catatan_invoice' => $catatan, 'jam_buka' => '07:00', 'jam_tutup' => '21:00', 'modul_bpjs' => true, 'modul_satusehat' => true, 'modul_jkn' => true],
        ]);
        $outletB = Outlet::updateOrCreate(['kode' => 'B'], [
            'organisasi_id' => $org->id, 'nama' => 'Klinik Utama Syafira Timur', 'jenis_klinik' => 'utama', 'rawat_inap' => true, 'kapasitas_tt' => 10,
            'alamat' => 'Jl. Contoh Timur No. 9, Kota Anda', 'telepon' => '(021) 000-0002', 'email' => 'timur@klinik.test', 'kode_faskes_bpjs' => '0114K001',
            'pengaturan' => ['biaya_admin' => 10000, 'catatan_invoice' => $catatan, 'jam_buka' => '08:00', 'jam_tutup' => '20:00', 'modul_bpjs' => true, 'modul_satusehat' => true, 'modul_jkn' => false],
        ]);
        Outlet::updateOrCreate(['kode' => 'C'], [
            'organisasi_id' => $org->id, 'nama' => 'Klinik Pratama Syafira Selatan (persiapan)', 'jenis_klinik' => 'pratama', 'rawat_inap' => true, 'kapasitas_tt' => 6,
            'alamat' => 'Jl. Contoh Selatan No. 3, Kota Anda', 'is_active' => false,
            'pengaturan' => ['biaya_admin' => 5000, 'catatan_invoice' => $catatan, 'modul_bpjs' => true, 'modul_satusehat' => true, 'modul_jkn' => true],
        ]);
        Outlet::pakai($outlet);
        $awal = fn (string $jenis) => $outlet->awalan($jenis);

        // ---- Pengguna (password default: password) ----
        $users = collect([
            ['Administrator', 'admin', 'admin'],
            ['Rina Pendaftaran', 'pendaftaran', 'pendaftaran'],
            ['Sari Perawat', 'perawat', 'perawat'],
            ['dr. Andi Pratama', 'dokter', 'dokter'],
            ['drg. Maya Lestari', 'dokter2', 'dokter'],
            ['dr. Budi Santoso, Sp.A', 'dokter3', 'dokter'],
            ['Dewi Apoteker', 'apoteker', 'apoteker'],
            ['Tono Kasir', 'kasir', 'kasir'],
        ])->mapWithKeys(fn ($u) => [$u[1] => User::create([
            'name' => $u[0], 'username' => $u[1], 'email' => $u[1].'@klinik.test', 'password' => 'password', 'role' => $u[2],
        ])]);
        $users->except('admin')->each(fn ($u) => $u->outlets()->sync([$outlet->id]));
        $users['dokter3']->outlets()->attach($outletB->id); // dokter spesialis praktik di dua outlet

        // ---- Master ----
        // Vaksin — kode KFA FIKTIF (9398xxxx) untuk demo; ganti dengan kode KFA resmi sebelum staging/prod
        $vaksins = collect([
            ['VK-HB0', 'Vaksin Hepatitis B Uniject 0,5 ml', 'HB0', 'IM', 0.5], ['VK-BCG', 'Vaksin BCG', 'BCG', 'ID', 0.05],
            ['VK-OPV', 'Vaksin Polio Oral (bOPV)', 'POLIO', 'PO', null], ['VK-DPT', 'Vaksin DPT-HB-Hib', 'DPT', 'IM', 0.5],
            ['VK-PCV', 'Vaksin PCV', 'PCV', 'IM', 0.5], ['VK-ROTA', 'Vaksin Rotavirus', 'ROTA', 'PO', null],
            ['VK-IPV', 'Vaksin Polio Suntik (IPV)', 'IPV', 'IM', 0.5], ['VK-MR', 'Vaksin Campak-Rubela (MR)', 'MR', 'SC', 0.5],
            ['VK-TD', 'Vaksin Td', 'TT', 'IM', 0.5],
        ])->map(fn ($v, $i) => Vaksin::create(['kode' => $v[0], 'nama' => $v[1], 'antigen' => $v[2], 'rute' => $v[3], 'dosis_ml' => $v[4],
            'kfa_kode' => '9398'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT)]))->keyBy('antigen');

        $polis = collect([
            ['A', 'Poli Umum', 'teal'], ['B', 'Poli Gigi', 'sky'], ['C', 'Poli Anak', 'amber'], ['D', 'Poli KIA / KB', 'rose'],
        ])->map(fn ($p) => Poli::create(['kode' => $p[0], 'nama' => $p[1], 'warna' => $p[2], 'odontogram' => $p[0] === 'B', 'imunisasi' => in_array($p[0], ['C', 'D'], true), 'kd_poli_bpjs' => ['A' => '001', 'B' => '002', 'C' => '001', 'D' => '003'][$p[0]]]));

        $penjamins = collect([['Umum / Pribadi', 'umum'], ['BPJS Kesehatan', 'bpjs'], ['Asuransi Mitra Sehat', 'asuransi'], ['PT Contoh Karyawan', 'perusahaan']])
            ->map(fn ($p) => Penjamin::create(['nama' => $p[0], 'jenis' => $p[1]]));

        $dokters = collect([
            [$users['dokter']->id, 0, 'dr. Andi Pratama', 'Dokter Umum', 50000],
            [null, 0, 'dr. Siti Rahma', 'Dokter Umum', 50000],
            [$users['dokter2']->id, 1, 'drg. Maya Lestari', 'Dokter Gigi', 75000],
            [$users['dokter3']->id, 2, 'dr. Budi Santoso, Sp.A', 'Spesialis Anak', 120000],
            [null, 3, 'Bidan Lina Marlina, A.Md.Keb', 'Bidan', 40000],
        ])->map(fn ($d, $i) => Dokter::create([
            'user_id' => $d[0], 'poli_id' => $polis[$d[1]]->id, 'nama' => $d[2], 'spesialis' => $d[3], 'tarif_konsul' => $d[4],
            'sip' => 'SIP/'.str_pad($i + 1, 3, '0', STR_PAD_LEFT).'/DINKES/2026', 'kd_dokter_bpjs' => (string) (100001 + $i),
            'jam_praktek' => ['08:00-14:00', '14:00-20:00', '08:00-15:00', '16:00-20:00', '08:00-14:00'][$i], 'kuota_harian' => 40, 'telepon' => '08'.$faker->numerify('##########'),
            // NIK fiktif; IHS tiruan hanya untuk demo mode simulasi
            'nik' => '320100'.str_pad((string) (1000000001 + $i), 10, '0', STR_PAD_LEFT),
            'ihs_number' => $i < 4 ? '1000'.str_pad((string) (12345 + $i), 7, '0', STR_PAD_LEFT) : null,
        ]));
        $polis->each(fn ($p, $i) => $i < 3 && $p->update(['ss_location_id' => (string) Str::uuid()]));

        $tindakans = collect([
            ['TD-001', 'Pemeriksaan gula darah sewaktu', 'Laboratorium', 25000],
            ['TD-002', 'Pemeriksaan kolesterol', 'Laboratorium', 35000],
            ['TD-003', 'Pemeriksaan asam urat', 'Laboratorium', 25000],
            ['TD-004', 'Nebulizer', 'Tindakan', 60000],
            ['TD-005', 'Jahit luka (≤ 5 jahitan)', 'Tindakan', 100000],
            ['TD-006', 'Perawatan luka / ganti verban', 'Tindakan', 40000],
            ['TD-007', 'Injeksi intramuskular', 'Tindakan', 30000],
            ['TD-008', 'Cabut gigi susu', 'Gigi', 75000],
            ['TD-009', 'Cabut gigi permanen', 'Gigi', 150000],
            ['TD-010', 'Tambal gigi komposit', 'Gigi', 200000],
            ['TD-011', 'Scaling', 'Gigi', 250000],
            ['TD-012', 'Pemeriksaan kehamilan (ANC)', 'KIA', 50000],
            ['TD-013', 'Suntik KB 3 bulan', 'KIA', 35000],
            ['TD-014', 'Imunisasi dasar', 'KIA', 0],
            ['TD-015', 'EKG', 'Penunjang', 75000],
        ])->map(fn ($t) => Tindakan::create(['kode' => $t[0], 'nama' => $t[1], 'kategori' => $t[2], 'tarif' => $t[3],
            // ICD-9-CM untuk SATUSEHAT (Procedure); periksa kembali sesuai standar koding klinik
            'icd9_kode' => ['TD-001' => '90.59', 'TD-002' => '90.59', 'TD-003' => '90.59', 'TD-004' => '93.94', 'TD-005' => '86.59', 'TD-006' => '93.57',
                'TD-007' => '99.29', 'TD-008' => '23.01', 'TD-009' => '23.09', 'TD-010' => '23.2', 'TD-011' => '96.54', 'TD-015' => '89.52', 'TD-014' => '99.59'][$t[0]] ?? null]));

        $obatData = [
            ['Paracetamol 500 mg', 'Analgesik', 'Tablet', 300, 500], ['Amoxicillin 500 mg', 'Antibiotik', 'Kapsul', 600, 1000],
            ['Ibuprofen 400 mg', 'Analgesik', 'Tablet', 500, 800], ['Cetirizine 10 mg', 'Antihistamin', 'Tablet', 400, 700],
            ['Antasida DOEN', 'Antasida', 'Tablet', 200, 400], ['Omeprazole 20 mg', 'Antasida', 'Kapsul', 700, 1200],
            ['Amlodipine 5 mg', 'Antihipertensi', 'Tablet', 400, 700], ['Captopril 25 mg', 'Antihipertensi', 'Tablet', 200, 400],
            ['Metformin 500 mg', 'Antidiabetes', 'Tablet', 300, 500], ['Glibenclamide 5 mg', 'Antidiabetes', 'Tablet', 200, 400],
            ['Vitamin C 50 mg', 'Vitamin', 'Tablet', 100, 200], ['Vitamin B Kompleks', 'Vitamin', 'Tablet', 100, 200],
            ['Ambroxol 30 mg', 'Obat Batuk', 'Tablet', 300, 500], ['OBH Sirup 100 ml', 'Obat Batuk', 'Botol', 9000, 15000],
            ['Paracetamol Sirup 60 ml', 'Analgesik', 'Botol', 6000, 10000], ['Salep Gentamicin 0,1%', 'Salep / Topikal', 'Tube', 5000, 9000],
            ['Asam Mefenamat 500 mg', 'Analgesik', 'Tablet', 400, 700], ['Cefadroxil 500 mg', 'Antibiotik', 'Kapsul', 1200, 2000],
            ['Dexamethasone 0,5 mg', 'Lainnya', 'Tablet', 100, 300], ['Oralit', 'Lainnya', 'Sachet', 500, 1000],
            ['Zinc 20 mg', 'Lainnya', 'Tablet', 500, 900], ['Tablet Tambah Darah', 'Vitamin', 'Tablet', 150, 300],
            ['Asam Folat 1 mg', 'Vitamin', 'Tablet', 100, 250], ['Loratadine 10 mg', 'Antihistamin', 'Tablet', 500, 900],
        ];
        $obats = collect($obatData)->map(function ($o, $i) use ($faker) {
            $obat = Obat::create([
                'kode' => 'OB'.str_pad($i + 1, 4, '0', STR_PAD_LEFT), 'nama' => $o[0], 'kategori' => $o[1], 'satuan' => $o[2],
                // Kode KFA FIKTIF untuk demo — ganti dengan kode KFA resmi dari Kemenkes sebelum mode staging/prod
                'kfa_kode' => '9399'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'harga_beli' => $o[3], 'harga_jual' => $o[4], 'stok' => 0, 'stok_minimal' => $o[2] === 'Tablet' || $o[2] === 'Kapsul' ? 50 : 5,
                'expired_at' => now()->addMonths($faker->numberBetween(2, 30))->startOfMonth(),
            ]);
            $obat->mutasi(in_array($i, [7, 15, 20]) ? $faker->numberBetween(2, 8) : ($o[2] === 'Tablet' || $o[2] === 'Kapsul' ? $faker->numberBetween(300, 1500) : $faker->numberBetween(20, 80)), 'masuk', 'Stok awal');

            return $obat;
        });

        $icdData = [
            ['A09', 'Diare dan gastroenteritis'], ['B34.9', 'Infeksi virus, tidak spesifik'], ['E11.9', 'Diabetes melitus tipe 2 tanpa komplikasi'],
            ['E78.5', 'Hiperlipidemia'], ['I10', 'Hipertensi esensial (primer)'], ['J00', 'Nasofaringitis akut (common cold)'],
            ['J02.9', 'Faringitis akut'], ['J06.9', 'Infeksi saluran pernapasan atas akut (ISPA)'], ['J45.9', 'Asma'],
            ['K02.1', 'Karies dentin'], ['K04.0', 'Pulpitis'], ['K05.1', 'Gingivitis kronis'], ['K29.7', 'Gastritis'],
            ['K30', 'Dispepsia'], ['L23.9', 'Dermatitis kontak alergi'], ['L30.9', 'Dermatitis'], ['M54.5', 'Nyeri punggung bawah'],
            ['M79.1', 'Mialgia'], ['M10.9', 'Gout (asam urat)'], ['N39.0', 'Infeksi saluran kemih'], ['R50.9', 'Demam, tidak spesifik'],
            ['R51', 'Sakit kepala'], ['T14.1', 'Luka terbuka'], ['Z00.0', 'Pemeriksaan kesehatan umum'], ['Z34.9', 'Pengawasan kehamilan normal'],
            ['Z30.4', 'Pengawasan penggunaan kontrasepsi'], ['Z23', 'Imunisasi'], ['H10.9', 'Konjungtivitis'], ['A15.0', 'Tuberkulosis paru'],
            ['D50.9', 'Anemia defisiensi besi'],
        ];
        // Contoh diagnosa yang termasuk kompetensi FKTP (non-spesialistik) — rujukan wajib TACC
        $nonSpesialis = ['A09', 'B34.9', 'J00', 'J02.9', 'J06.9', 'K29.7', 'K30', 'L23.9', 'L30.9', 'M79.1', 'R50.9', 'R51', 'H10.9', 'I10', 'E11.9', 'K02.1', 'K05.1'];
        $icds = collect($icdData)->map(fn ($d) => Icd10::create(['kode' => $d[0], 'nama' => $d[1], 'non_spesialis' => in_array($d[0], $nonSpesialis, true)]))->keyBy('kode');

        // ---- Pasien fiktif ----
        $pasiens = collect(range(1, 80))->map(function ($i) use ($faker, $penjamins, $outlet) {
            $jk = $faker->randomElement(['L', 'P']);
            $pj = $faker->randomElement([0, 0, 1, 1, 1, 2, 3]);

            return Pasien::create([
                'no_rm' => $outlet->kode.'-'.str_pad($i, 6, '0', STR_PAD_LEFT),
                'nik' => $faker->unique()->numerify('3201############'),
                'nama' => $faker->firstName($jk === 'L' ? 'male' : 'female').' '.$faker->lastName(),
                'jenis_kelamin' => $jk,
                'tempat_lahir' => $faker->city(),
                'tanggal_lahir' => $faker->dateTimeBetween('-75 years', '-1 years'),
                'golongan_darah' => $faker->randomElement(['A', 'B', 'AB', 'O', null]),
                'agama' => $faker->randomElement(['Islam', 'Islam', 'Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha']),
                'pekerjaan' => $faker->randomElement(['Karyawan Swasta', 'Wiraswasta', 'PNS', 'Pelajar', 'Ibu Rumah Tangga', 'Petani', 'Belum Bekerja']),
                'status_nikah' => $faker->randomElement(['Belum Menikah', 'Menikah']),
                'alamat' => $faker->streetAddress().', '.$faker->city(),
                'telepon' => '08'.$faker->numerify('##########'),
                'penjamin_id' => $penjamins[$pj]->id,
                'no_kartu' => $pj === 1 ? $faker->numerify('0001#########') : ($pj > 1 ? $faker->bothify('MS-####-??') : null),
                'alergi' => $faker->optional(0.12)->randomElement(['Amoxicillin', 'Seafood', 'Debu', 'Ibuprofen']),
                'riwayat_penyakit' => $faker->optional(0.25)->randomElement(['Hipertensi sejak 2020', 'DM tipe 2, terkontrol obat', 'Asma sejak kecil', 'Gastritis kronis', 'Riwayat operasi apendiks 2018']),
                'riwayat_keluarga' => $faker->optional(0.2)->randomElement(['Ayah hipertensi', 'Ibu DM tipe 2', 'Riwayat asma keluarga', 'Kakek penyakit jantung']),
                'created_at' => now()->subDays($faker->numberBetween(1, 120)),
            ]);
        });

        // ---- Riwayat kunjungan 30 hari + hari ini ----
        $profil = [ // poli index => [icd codes, tindakan codes]
            0 => [['J06.9', 'R50.9', 'I10', 'K29.7', 'A09', 'E11.9', 'M54.5', 'R51', 'J00', 'L30.9', 'M10.9', 'J02.9'], ['TD-001', 'TD-003', 'TD-004', 'TD-006', 'TD-007']],
            1 => [['K02.1', 'K04.0', 'K05.1'], ['TD-008', 'TD-009', 'TD-010', 'TD-011']],
            2 => [['J06.9', 'A09', 'R50.9', 'Z23', 'B34.9'], ['TD-004', 'TD-014']],
            3 => [['Z34.9', 'Z30.4', 'D50.9'], ['TD-012', 'TD-013']],
        ];
        $rxProfil = ['J06.9' => [0, 12, 3], 'R50.9' => [0], 'I10' => [6], 'K29.7' => [4, 5], 'A09' => [19, 20], 'E11.9' => [8],
            'M54.5' => [2, 16], 'R51' => [0], 'J00' => [0, 3, 10], 'L30.9' => [15, 23], 'M10.9' => [2], 'J02.9' => [1, 0],
            'K02.1' => [16], 'K04.0' => [16, 1], 'K05.1' => [10], 'B34.9' => [14, 10], 'Z34.9' => [21, 22], 'D50.9' => [21]];

        $odonto = []; // kondisi gigi per pasien, berkembang antar kunjungan
        $odontoAcak = function (array $cur) use ($faker) {
            $gigiTetap = [16, 17, 26, 27, 36, 37, 46, 47, 14, 15, 24, 25, 34, 35, 44, 45, 11, 21];
            for ($i = 0, $n = $faker->numberBetween(1, 4); $i < $n; $i++) {
                $g = $faker->randomElement($gigiTetap);
                $r = $faker->numberBetween(1, 10);
                if ($r <= 5) {
                    $cur[$g]['s'][$faker->randomElement(['O', 'M', 'D'])] = 'car';
                } elseif ($r <= 8) {
                    $cur[$g]['s'][$faker->randomElement(['O', 'M', 'D'])] = $faker->randomElement(['cof', 'amf']);
                } elseif ($r === 9) {
                    $cur[$g] = ['k' => 'rct', 's' => ['O' => 'cof']];
                } else {
                    $cur[$faker->randomElement([18, 28, 38, 48])] = ['k' => $faker->randomElement(['mis', 'imp'])];
                }
            }

            return $cur;
        };

        for ($day = 30; $day >= 0; $day--) {
            $tgl = today()->subDays($day);
            if ($tgl->isSunday()) {
                continue;
            }
            $jumlah = $day === 0 ? 14 : $faker->numberBetween(8, 20);
            $antrian = [];

            for ($n = 0; $n < $jumlah; $n++) {
                $poliIdx = $faker->randomElement([0, 0, 0, 0, 1, 1, 2, 2, 3]);
                $poli = $polis[$poliIdx];
                $dokter = $dokters->where('poli_id', $poli->id)->random();
                $pasien = $pasiens->random();
                $antrian[$poli->id] = ($antrian[$poli->id] ?? 0) + 1;
                $jam = $tgl->copy()->setTime(8, 0)->addMinutes($n * 20 + $faker->numberBetween(0, 15));

                // Status hari ini dibuat bervariasi agar alur kerja dapat dicoba
                $status = 'selesai';
                if ($day === 0) {
                    $status = match (true) {
                        $n < 4 => 'selesai', $n < 6 => 'farmasi', $n < 8 => 'kasir', $n === 8 => 'diperiksa', $n === 9 => 'dipanggil', default => 'menunggu'
                    };
                }

                $k = Kunjungan::create([
                    'no_registrasi' => $awal('REG').$tgl->format('ymd').str_pad($n + 1, 4, '0', STR_PAD_LEFT),
                    'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $pasien->penjamin_id,
                    'tanggal' => $tgl, 'no_antrian' => $antrian[$poli->id], 'jenis' => $faker->boolean(25) ? 'baru' : 'lama',
                    'keluhan' => $faker->randomElement(['Demam sejak 2 hari', 'Batuk pilek', 'Sakit kepala', 'Nyeri ulu hati', 'Kontrol tekanan darah', 'Sakit gigi', 'Diare 3x sehari', 'Kontrol gula darah', 'Gatal-gatal', 'Periksa kehamilan', 'Nyeri pinggang']),
                    'status' => $status, 'created_by' => $users['pendaftaran']->id,
                    'sumber' => $penjamins->firstWhere('id', $pasien->penjamin_id)->jenis === 'bpjs' && $faker->boolean(35) ? 'mobile_jkn' : 'loket',
                    'jam_praktek' => $dokter->jam_praktek,
                    'bpjs_antrean' => $penjamins->firstWhere('id', $pasien->penjamin_id)->jenis === 'bpjs' ? 'terkirim' : null,
                    'bpjs_status' => $penjamins->firstWhere('id', $pasien->penjamin_id)->jenis === 'bpjs'
                        ? (in_array($status, ['selesai', 'farmasi']) ? 'terkirim' : ($status === 'kasir' && $day === 0 && $n === 6 ? 'gagal_kirim' : 'terdaftar')) : null,
                    'bpjs_no_urut' => $penjamins->firstWhere('id', $pasien->penjamin_id)->jenis === 'bpjs' ? 'A'.$antrian[$poli->id] : null,
                    'bpjs_no_kunjungan' => $penjamins->firstWhere('id', $pasien->penjamin_id)->jenis === 'bpjs' && in_array($status, ['selesai', 'farmasi'])
                        ? '0114U163'.$tgl->format('ymd').'Y'.str_pad((string) ($n + 1), 6, '0', STR_PAD_LEFT) : null,
                    'bpjs_error' => $status === 'kasir' && $day === 0 && $n === 6 && $penjamins->firstWhere('id', $pasien->penjamin_id)->jenis === 'bpjs' ? '[412] PRECONDITION_FAILED — kdDokter: Kode dokter tidak valid (contoh galat)' : null,
                    'bpjs_synced_at' => $penjamins->firstWhere('id', $pasien->penjamin_id)->jenis === 'bpjs' ? $jam : null,
                    'dipanggil_at' => in_array($status, ['menunggu']) ? null : $jam->copy()->addMinutes(10),
                    'selesai_periksa_at' => in_array($status, ['menunggu', 'dipanggil', 'diperiksa']) ? null : $jam->copy()->addMinutes(25),
                    'created_at' => $jam, 'updated_at' => $jam,
                ]);

                if (in_array($status, ['menunggu', 'dipanggil'])) {
                    continue;
                }

                [$dxList, $txList] = $profil[$poliIdx];
                $dx = $faker->randomElement($dxList);
                $k->pemeriksaan()->create([
                    'tekanan_darah' => $faker->numberBetween(105, 160).'/'.$faker->numberBetween(65, 100), 'nadi' => $faker->numberBetween(65, 100),
                    'suhu' => $faker->randomFloat(1, 36.2, 38.8), 'respirasi' => $faker->numberBetween(16, 24), 'spo2' => $faker->numberBetween(95, 100),
                    'berat_badan' => $faker->randomFloat(1, 12, 85), 'tinggi_badan' => $faker->randomFloat(1, 90, 178),
                    'subjektif' => $k->keluhan, 'objektif' => 'Keadaan umum baik, kesadaran compos mentis.',
                    'asesmen' => $icds[$dx]->nama, 'plan' => 'Terapi simptomatik, edukasi pasien.',
                    'tindak_lanjut' => $tl = (in_array($dx, ['I10', 'E11.9', 'K04.0', 'Z34.9', 'D50.9']) && $faker->boolean(25) ? 'rujuk' : $faker->randomElement(['pulang', 'pulang', 'pulang', 'kontrol'])),
                    'user_id' => $dokter->user_id, 'created_at' => $jam,
                ]);
                $k->diagnosas()->create(['icd10_id' => $icds[$dx]->id, 'jenis' => 'primer']);

                // Imunisasi (Z23): berikan dosis berikutnya sesuai jadwal yang belum tercatat
                if ($dx === 'Z23') {
                    $sudah = Imunisasi::where('pasien_id', $pasien->id)->with('vaksin')->get()->map(fn ($i) => $i->vaksin->antigen.'#'.$i->dosis_ke)->all();
                    $berikut = collect(Imunisasi::JADWAL)->reject(fn ($j) => in_array($j[0].'#'.$j[1], $sudah, true))->take($faker->numberBetween(1, 2));
                    foreach ($berikut as $j) {
                        $v = $vaksins[$j[0]];
                        $k->imunisasis()->create([
                            'pasien_id' => $pasien->id, 'vaksin_id' => $v->id, 'dosis_ke' => $j[1], 'program' => $j[4],
                            'no_batch' => strtoupper($faker->bothify('??####')), 'kedaluwarsa' => $tgl->copy()->addMonths($faker->numberBetween(3, 18)),
                            'rute' => $v->rute, 'lokasi' => $v->rute === 'PO' ? 'MO' : ($v->rute === 'ID' ? 'RA' : $faker->randomElement(['LT', 'RT'])),
                            'catatan' => $faker->optional(0.15)->randomElement(['Demam ringan pasca imunisasi, edukasi kompres', 'Bengkak lokal ringan']),
                            'user_id' => $dokter->user_id, 'created_at' => $jam,
                        ]);
                    }
                }

                if ($tl === 'rujuk') {
                    $isBpjsK = $k->bpjs_status !== null;
                    $tuj = ['I10' => ['JAN', 'JANTUNG DAN PEMBULUH DARAH', '56', 'JANTUNG DAN PEMBULUH DARAH'], 'E11.9' => ['INT', 'PENYAKIT DALAM', '8', 'ENDOKRIN-METABOLIK-DIABETES'],
                        'K04.0' => ['GIG', 'GIGI', '131', 'KONSERVASI GIGI'], 'Z34.9' => ['OBG', 'OBSTETRI & GINEKOLOGI', '64', 'FETOMATERNAL'], 'D50.9' => ['INT', 'PENYAKIT DALAM', '3', 'PENYAKIT DALAM']][$dx];
                    $rs = $faker->randomElement([['0114R001', 'RSUD KOTA CONTOH', 'Jl. Merdeka No. 1'], ['0114R002', 'RS UMUM SEJAHTERA', 'Jl. Sudirman No. 45']]);
                    $k->rujukan()->create([
                        'jenis' => $isBpjsK ? 'spesialis' : 'manual',
                        'kd_spesialis' => $isBpjsK ? $tuj[0] : null, 'nm_spesialis' => $isBpjsK ? $tuj[1] : 'Poli '.ucwords(strtolower($tuj[1])),
                        'kd_subspesialis' => $isBpjsK ? $tuj[2] : null, 'nm_subspesialis' => $isBpjsK ? $tuj[3] : null,
                        'kd_ppk' => $isBpjsK ? $rs[0] : null, 'nm_ppk' => $rs[1], 'alamat_ppk' => $rs[2],
                        'tgl_est_rujuk' => $tgl->copy()->addDay(), 'tgl_akhir_rujuk' => $tgl->copy()->addDays(91),
                        'kd_tacc' => $icds[$dx]->non_spesialis ? 3 : -1, 'alasan_tacc' => $icds[$dx]->non_spesialis ? 'Komplikasi, perlu evaluasi spesialis' : null,
                        'catatan' => 'Mohon evaluasi dan tatalaksana lebih lanjut.',
                        'status' => $isBpjsK ? (in_array($status, ['selesai', 'farmasi']) ? 'terkirim' : 'draft') : 'lokal',
                        'no_rujukan' => $isBpjsK && in_array($status, ['selesai', 'farmasi']) ? '0114U163'.$tgl->format('ymd').'Y'.str_pad((string) ($n + 1), 6, '0', STR_PAD_LEFT) : null,
                        'user_id' => $dokter->user_id, 'created_at' => $jam,
                    ]);
                }

                if ($poli->odontogram) {
                    $odonto[$pasien->id] = $odontoAcak($odonto[$pasien->id] ?? []);
                    Odontogram::create([
                        'kunjungan_id' => $k->id, 'pasien_id' => $pasien->id, 'data' => Odontogram::bersihkan($odonto[$pasien->id]),
                        'catatan' => $faker->randomElement(['Oral hygiene baik', 'Kalkulus +, OH sedang', 'Oklusi normal', null]),
                        'user_id' => $dokter->user_id, 'created_at' => $jam,
                    ]);
                }

                if ($faker->boolean(35)) {
                    $t = $tindakans->firstWhere('kode', $faker->randomElement($txList));
                    $k->tindakans()->create(['tindakan_id' => $t->id, 'qty' => 1, 'tarif' => $t->tarif, 'subtotal' => $t->tarif]);
                }
                if ($status === 'diperiksa') {
                    continue;
                }

                $resep = null;
                if (isset($rxProfil[$dx])) {
                    $resep = $k->resep()->create(['no_resep' => $awal('RSP').$tgl->format('ymd').str_pad($k->id, 5, '0', STR_PAD_LEFT), 'status' => 'menunggu', 'created_at' => $jam]);
                    foreach ($rxProfil[$dx] as $oi) {
                        $o = $obats[$oi];
                        $qty = in_array($o->satuan, ['Tablet', 'Kapsul']) ? $faker->randomElement([6, 10, 10, 15]) : 1;
                        $resep->items()->create(['obat_id' => $o->id, 'qty' => $qty, 'aturan_pakai' => $faker->randomElement(['3 x 1 sesudah makan', '2 x 1 sesudah makan', '1 x 1 sesudah makan']), 'harga' => $o->harga_jual, 'subtotal' => $o->harga_jual * $qty]);
                    }
                }
                if ($status === 'kasir') {
                    continue;
                }

                $k->load(['tindakans', 'resep.items', 'dokter', 'penjamin']);
                $sub = $k->dokter->tarif_konsul + $k->tindakans->sum('subtotal') + ($k->resep?->items->sum('subtotal') ?? 0) + 5000;
                $tanggung = $k->penjamin->jenis === 'umum' ? 0 : $sub;
                $metode = $tanggung ? 'penjamin' : $faker->randomElement(['tunai', 'tunai', 'qris', 'debit']);
                $bayar = $tanggung ? 0 : ceil($sub / 10000) * 10000;
                Pembayaran::create([
                    'no_invoice' => $awal('INV').$tgl->format('ymd').str_pad($k->id, 4, '0', STR_PAD_LEFT), 'kunjungan_id' => $k->id,
                    'biaya_konsul' => $k->dokter->tarif_konsul, 'biaya_tindakan' => $k->tindakans->sum('subtotal'),
                    'biaya_obat' => $k->resep?->items->sum('subtotal') ?? 0, 'biaya_admin' => 5000, 'diskon' => 0, 'total' => $sub,
                    'ditanggung_penjamin' => $tanggung, 'bayar' => $metode === 'tunai' ? $bayar : $sub - $tanggung,
                    'kembali' => $metode === 'tunai' ? $bayar - $sub : 0, 'metode' => $metode, 'kasir_id' => $users['kasir']->id,
                    'created_at' => $jam->copy()->addMinutes(35), 'updated_at' => $jam->copy()->addMinutes(35),
                ]);

                // Kunjungan yang sudah lewat pemeriksaan = rekam medis final (ditandatangani dokter)
                if (! in_array($status, ['menunggu', 'dipanggil', 'diperiksa'])) {
                    $k->pemeriksaan->forceFill(['final_at' => $jam->copy()->addMinutes(25), 'final_by' => $dokter->user_id])->save();
                    $k->pemeriksaan->forceFill(['hash' => $k->pemeriksaan->hitungHash()])->save();

                    // Status SATUSEHAT (dummy): mayoritas terkirim, sebagian belum / gagal
                    $ss = $day === 0 ? 'belum' : $faker->randomElement(['terkirim', 'terkirim', 'terkirim', 'terkirim', 'terkirim', 'terkirim', 'belum', 'gagal']);
                    $enc = (string) Str::uuid();
                    $k->update($ss === 'terkirim'
                        ? ['ss_status' => 'terkirim', 'ss_encounter_id' => $enc, 'ss_synced_at' => $jam->copy()->addMinutes(26),
                            'ss_resources' => ['encounter' => $enc, 'condition' => [$dx => (string) Str::uuid()], 'observation' => ['sistol' => (string) Str::uuid()], 'finished' => true]
                                + ($k->imunisasis()->exists() ? ['immunization' => $k->imunisasis()->pluck('id')->mapWithKeys(fn ($id) => [$id => (string) Str::uuid()])->all()] : [])
                                + ($k->tindakans()->exists() ? ['procedure' => $k->tindakans()->pluck('id')->mapWithKeys(fn ($id) => [$id => (string) Str::uuid()])->all()] : [])
                                + ($resep ? ['medication_request' => $resep->items()->pluck('id')->mapWithKeys(fn ($id) => [$id => (string) Str::uuid()])->all()] : [])]
                        : ['ss_status' => $ss, 'ss_error' => $ss === 'gagal' ? $faker->randomElement(['NIK pasien belum diisi / tidak valid (16 digit).', 'Tidak dapat terhubung ke server SATUSEHAT.']) : null,
                            'ss_synced_at' => $ss === 'gagal' ? $jam->copy()->addMinutes(26) : null]);
                }

                if ($resep && $status === 'selesai') {
                    foreach ($resep->items()->with('obat')->get() as $item) {
                        $item->obat->mutasi(-min($item->qty, $item->obat->fresh()->stok), 'keluar', 'Resep '.$pasien->nama, $resep->no_resep);
                    }
                    $resep->update(['status' => 'diserahkan', 'apoteker_id' => $users['apoteker']->id, 'diserahkan_at' => $jam->copy()->addMinutes(45)]);
                }
            }
        }

        $this->outletKedua($outletB, $faker, $users['dokter3'], $penjamins, $icds, $catatan);

        // Booking Mobile JKN untuk hari-hari berikutnya (demo)
        Outlet::pakai($outlet);
        $bpjsPasien = $pasiens->where('penjamin_id', $penjamins[1]->id)->values();
        foreach ([1, 1, 2, 3] as $i => $plus) {
            $tgl = today()->addDays($plus);
            if ($tgl->isSunday()) {
                $tgl->addDay();
            }
            $d = $dokters[$i % 2 === 0 ? 0 : 2];
            Kunjungan::daftarkan([
                'pasien_id' => $bpjsPasien[$i]->id, 'poli_id' => $d->poli_id, 'dokter_id' => $d->id, 'penjamin_id' => $penjamins[1]->id,
                'keluhan' => 'Booking via Mobile JKN', 'sumber' => 'mobile_jkn', 'jam_praktek' => $d->jam_praktek,
                'bpjs_status' => 'belum', 'bpjs_antrean' => 'terkirim',
            ], $tgl);
        }

        $this->call([RawatInapSeeder::class, ErpSeeder::class, PenunjangSeeder::class, PersalinanSeeder::class, FisioterapiSeeder::class, McuSeeder::class, AmbulansSeeder::class]);
    }

    /** Outlet B (klinik utama): master & transaksi sendiri, nomor berawalan B-. */
    private function outletKedua(Outlet $b, $faker, User $dokterSpesialis, $penjamins, $icds, string $catatan): void
    {
        Outlet::pakai($b);
        $staf = collect([['Lia Pendaftaran Timur', 'pendaftaran.b', 'pendaftaran'], ['dr. Hendra, Sp.PD', 'dokter.b', 'dokter'],
            ['Ners Yudi Timur', 'perawat.b', 'perawat'], ['Fitri Apoteker Timur', 'apoteker.b', 'apoteker'], ['Rudi Kasir Timur', 'kasir.b', 'kasir']])
            ->mapWithKeys(fn ($u) => [$u[2] => tap(User::create(['name' => $u[0], 'username' => $u[1], 'email' => $u[1].'@klinik.test', 'password' => 'password', 'role' => $u[2]]),
                fn ($x) => $x->outlets()->sync([$b->id]))]);

        $polis = collect([['A', 'Poli Penyakit Dalam', 'indigo', '005'], ['B', 'Poli Anak', 'amber', '003'], ['C', 'Poli Gigi Spesialis', 'sky', '002']])
            ->map(fn ($p) => Poli::create(['kode' => $p[0], 'nama' => $p[1], 'warna' => $p[2], 'kd_poli_bpjs' => $p[3], 'odontogram' => $p[0] === 'C', 'imunisasi' => $p[0] === 'B']));
        $dokters = collect([
            [$staf['dokter']->id, 0, 'dr. Hendra, Sp.PD', 'Spesialis Penyakit Dalam', 150000, '08:00-14:00'],
            [$dokterSpesialis->id, 1, 'dr. Budi Santoso, Sp.A', 'Spesialis Anak', 150000, '14:00-20:00'],
            [null, 2, 'drg. Nita, Sp.KG', 'Spesialis Konservasi Gigi', 175000, '09:00-15:00'],
        ])->map(fn ($d, $i) => Dokter::create(['user_id' => $d[0], 'poli_id' => $polis[$d[1]]->id, 'nama' => $d[2], 'spesialis' => $d[3], 'tarif_konsul' => $d[4],
            'jam_praktek' => $d[5], 'kuota_harian' => 30, 'sip' => 'SIP/B'.($i + 1).'/DINKES/2026', 'nik' => '320100'.str_pad((string) (2000000001 + $i), 10, '0', STR_PAD_LEFT)]));
        foreach ([['OB0001', 'Paracetamol 500 mg', 'Tablet', 300, 600], ['OB0002', 'Amlodipine 10 mg', 'Tablet', 500, 900], ['OB0003', 'Metformin 850 mg', 'Tablet', 400, 800],
            ['OB0004', 'Cefixime Sirup 60 ml', 'Botol', 25000, 40000], ['OB0005', 'Omeprazole 20 mg', 'Kapsul', 700, 1300]] as $i => $o) {
            Obat::create(['kode' => $o[0], 'nama' => $o[1], 'satuan' => $o[2], 'harga_beli' => $o[3], 'harga_jual' => $o[4], 'stok' => 0, 'stok_minimal' => 20,
                'kfa_kode' => '9399'.str_pad((string) (101 + $i), 4, '0', STR_PAD_LEFT)])->mutasi($o[2] === 'Botol' ? 40 : 600, 'masuk', 'Stok awal');
        }

        $pasiens = collect(range(1, 25))->map(function ($i) use ($faker, $penjamins, $b) {
            $jk = $faker->randomElement(['L', 'P']);
            $pj = $faker->randomElement([0, 1, 1, 2]);

            return Pasien::create(['no_rm' => $b->kode.'-'.str_pad($i, 6, '0', STR_PAD_LEFT), 'nik' => $faker->unique()->numerify('3202############'),
                'nama' => $faker->firstName($jk === 'L' ? 'male' : 'female').' '.$faker->lastName(), 'jenis_kelamin' => $jk,
                'tanggal_lahir' => $faker->dateTimeBetween('-70 years', '-1 years'), 'alamat' => $faker->streetAddress().', '.$faker->city(),
                'telepon' => '08'.$faker->numerify('##########'), 'penjamin_id' => $penjamins[$pj]->id,
                'no_kartu' => $pj === 1 ? $faker->numerify('0002#########') : null, 'created_at' => now()->subDays($faker->numberBetween(1, 60))]);
        });

        // Kunjungan 7 hari terakhir + hari ini (selesai & terbayar), hari ini sebagian masih menunggu
        for ($day = 7; $day >= 0; $day--) {
            $tgl = today()->subDays($day);
            if ($tgl->isSunday()) {
                continue;
            }
            for ($n = 0; $n < ($day === 0 ? 6 : $faker->numberBetween(3, 7)); $n++) {
                $d = $dokters->random();
                $p = $pasiens->random();
                $k = Kunjungan::daftarkan(['pasien_id' => $p->id, 'poli_id' => $d->poli_id, 'dokter_id' => $d->id, 'penjamin_id' => $p->penjamin_id,
                    'keluhan' => $faker->randomElement(['Kontrol hipertensi', 'Kontrol diabetes', 'Demam anak', 'Nyeri gigi berlubang', 'Batuk lama']),
                    'created_by' => $staf['pendaftaran']->id], $tgl);
                if ($day === 0 && $n >= 3) {
                    continue;
                }
                $jam = $tgl->copy()->setTime(9, 0)->addMinutes($n * 25);
                $dx = $icds[$faker->randomElement(['I10', 'E11.9', 'J06.9', 'K04.0', 'R50.9'])];
                $k->pemeriksaan()->create(['tekanan_darah' => $faker->numberBetween(110, 170).'/'.$faker->numberBetween(70, 100), 'nadi' => $faker->numberBetween(65, 100),
                    'suhu' => $faker->randomFloat(1, 36.2, 38.5), 'subjektif' => $k->keluhan, 'asesmen' => $dx->nama, 'tindak_lanjut' => 'kontrol', 'user_id' => $d->user_id, 'created_at' => $jam]);
                $k->diagnosas()->create(['icd10_id' => $dx->id, 'jenis' => 'primer']);
                $admin = 10000;
                $total = $d->tarif_konsul + $admin;
                $tanggung = $penjamins->firstWhere('id', $p->penjamin_id)->jenis === 'umum' ? 0 : $total;
                Pembayaran::create(['no_invoice' => $b->awalan('INV').$tgl->format('ymd').str_pad($k->id, 4, '0', STR_PAD_LEFT), 'kunjungan_id' => $k->id,
                    'biaya_konsul' => $d->tarif_konsul, 'biaya_tindakan' => 0, 'biaya_obat' => 0, 'biaya_admin' => $admin, 'diskon' => 0, 'total' => $total,
                    'ditanggung_penjamin' => $tanggung, 'bayar' => $total - $tanggung, 'kembali' => 0, 'metode' => $tanggung ? 'penjamin' : 'qris',
                    'kasir_id' => $staf['kasir']->id, 'created_at' => $jam->copy()->addMinutes(30), 'updated_at' => $jam->copy()->addMinutes(30)]);
                $k->update(['status' => 'selesai', 'dipanggil_at' => $jam, 'selesai_periksa_at' => $jam->copy()->addMinutes(20), 'ss_status' => 'belum']);
            }
        }
    }
}
