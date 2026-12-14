# SIKLINIK — Sistem Informasi Manajemen Klinik

Aplikasi manajemen klinik multi-outlet: rawat jalan, IGD, rawat inap, penunjang, farmasi, kasir, ERP (keuangan, pembelian,
rantai pasok, SDM), bridging BPJS (PCare & Antrean Online JKN) dan SATUSEHAT.

**Teknologi:** Laravel 13 (PHP ≥ 8.4) · MariaDB 10.6+/MySQL 8 · Tailwind CSS 4 · Alpine.js · Vite · Laravel Reverb (opsional).
Seluruh data pasien pada seeder adalah **data fiktif**.

## Alur pelayanan

```
Pendaftaran (skrining visual) ─► Antrean ─► Pemeriksaan (asesmen, SOAP, ICD-10, tindakan, resep, order penunjang)
        ─► Kasir (porsi penjamin, kwitansi, jurnal otomatis) ─► Farmasi (serah obat, stok & HPP) ─► Selesai
                                         └─► Rawat inap (admisi, CPPT, order, deposit, pelunasan)
```

## Modul

| Modul | Peran utama | Isi |
|---|---|---|
| Dashboard | semua | Statistik harian, tren, antrean per poli, diagnosa terbanyak, stok menipis |
| Data Pasien | pendaftaran, perawat, dokter | CRUD pasien, No. RM otomatis per outlet, nama kepala keluarga, riwayat kunjungan, kartu pasien |
| Pendaftaran & Booking | pendaftaran | Registrasi, skrining visual wajib (stabil / prioritas / gawat darurat), booking telepon & online, check-in, tiket antrean |
| Antrean | pendaftaran, perawat, dokter | Panggil/ulang, layar TV (`/antrean/layar`) dengan suara |
| Pemeriksaan & Rekam Medis | perawat, bidan, dokter, fisioterapis | Asesmen awal, tanda vital, SOAP, ICD-10, tindakan, e-resep (cek stok & alergi), odontogram, rujukan, addendum |
| IGD | pendaftaran, perawat, dokter | Pendaftaran cepat 24 jam, triase, disposisi (pulang / rawat inap / rujuk) |
| Rawat Inap | perawat, bidan, dokter, kasir | Admisi & bed, pindah kamar, CPPT, order obat/tindakan/visite, deposit, pelunasan, resume pulang |
| Persalinan, KIA, Imunisasi | bidan, dokter | Partus, observasi, data bayi, imunisasi |
| Penunjang | analis, radiografer, fisioterapis | Order laboratorium / radiologi, hasil & lampiran, program fisioterapi |
| MCU, Ambulans | pendaftaran, perawat, dokter | Paket MCU, permintaan ambulans |
| Kasir | kasir | Rincian biaya otomatis, diskon, porsi penjamin, tunai/debit/QRIS/transfer, revisi tagihan beralasan |
| Farmasi & Stok | apoteker | Resep masuk, serah obat (hanya bila lunas), etiket, kartu stok, stok opname |
| ERP | keuangan, inventory, purchasing, manajer | Jurnal otomatis, buku besar, neraca, laba rugi, piutang penjamin, PO & penerimaan (HPP rata-rata), retur, transfer antar-outlet, aset & penyusutan, penggajian |
| Laporan | kasir, dokter, manajer | Kunjungan, pendapatan, 10 besar penyakit, pemakaian obat; CSV & cetak |
| Audit | auditor, admin | Log aktivitas & perubahan data (tidak dapat diubah/dihapus), pengecualian, kepatuhan RME |
| Bridging | admin | BPJS PCare, Antrean Online JKN (WS untuk Mobile JKN), SATUSEHAT |
| Admin | admin | Master poli/dokter/tindakan/penjamin/ICD-10, pengguna & peran, outlet, layanan outlet, pengaturan |

Admin dapat mengakses semua menu. Peran yang tersedia: admin, pendaftaran, perawat, bidan, dokter, apoteker, analis,
radiografer, fisioterapis, kasir, inventory, purchasing, keuangan, manajer, auditor (`App\Models\User::ROLES`).

## Arsitektur singkat

- **Multi-outlet:** data transaksi memakai trait `MilikOutlet` (tersaring otomatis ke outlet aktif). Nomor RM, registrasi,
  resep, dan invoice berawalan kode outlet (`OUTLET_KODE`). Pengguna hanya dapat membuka outlet tempat ia ditugaskan.
- **Hibrid cloud:** server lokal di outlet (`KLINIK_PERAN=outlet`) tetap berjalan saat internet putus, mengirim data ke
  pusat (`klinik:sinkron`, tiap menit) dan menarik data master (`klinik:tarik-master`, tiap 5 menit). Server pusat
  (`KLINIK_PERAN=pusat`) menjadi konsolidasi owner. Pemulihan server lokal: `php artisan klinik:pulihkan`.
- **Akuntansi:** setiap transaksi kasir, farmasi, pembelian, rawat inap, gaji, dan aset membuat jurnal seimbang melalui
  `App\Services\Erp\Akuntansi`; revisi membuat jurnal pembalik, bukan menimpa.
- **Konkurensi:** nomor antrean/invoice, stok, pembayaran, dan perubahan status memakai `lockForUpdate` atau update
  bersyarat sehingga klik ganda tidak menggandakan data.

## Instalasi (pengembangan, Laragon)

```bash
composer install
npm install && npm run build
cp .env.example .env        # atur DB_DATABASE=klinik_syafira
php artisan key:generate
php artisan migrate --seed
```

Buka `http://klinik-syafira.test` (Laragon → *Reload*), atau `composer run dev`.

### Variabel environment penting

| Variabel | Keterangan |
|---|---|
| `OUTLET_KODE` | Kode outlet server ini (awalan nomor). Default `A`. |
| `KLINIK_PERAN` | `pusat` (default) atau `outlet` untuk server lokal hibrid. |
| `KLINIK_PUSAT_URL`, `KLINIK_SINKRON_TOKEN` | Alamat & token koneksi server outlet ke pusat (token dibuat di menu Outlet). |
| `BPJS_*`, `JKN_*` | Kredensial PCare dan WS Antrean Online. `BPJS_MODE=simulasi` untuk uji tanpa koneksi. |
| `SATUSEHAT_*` | Kredensial SATUSEHAT. `SATUSEHAT_MODE=simulasi` untuk uji tanpa koneksi. |
| `BROADCAST_CONNECTION`, `REVERB_*` | Notifikasi realtime (opsional). Tanpa Reverb aplikasi tetap berjalan. |

## Deploy produksi

1. `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, `APP_URL` sesuai domain (HTTPS disarankan).
2. `composer install --no-dev --optimize-autoloader`
3. Build aset di mesin yang memiliki Node (`npm ci && npm run build`) lalu unggah `public/build`.
4. `php artisan migrate --force && php artisan optimize`
5. Cron: `* * * * * cd /path/aplikasi && php artisan schedule:run >> /dev/null 2>&1`
   (membatalkan booking kedaluwarsa; di server outlet juga menjalankan sinkron).
6. Opsional: jalankan `php artisan reverb:start` sebagai service (systemd/supervisor) dan proksikan path WebSocket di web server.
7. Ganti semua password akun demo dan pastikan direktori `storage/` & `bootstrap/cache/` dapat ditulis web server.

## API

| Endpoint | Otentikasi | Kegunaan |
|---|---|---|
| `GET api/jkn[/{outlet}]/auth` | header `x-username`, `x-password` | Token WS Antrean Online JKN |
| `GET/POST/PUT api/jkn[/{outlet}]/antrean…`, `POST …/peserta` | header `x-token`, `x-username` | Status, ambil, sisa, batal antrean; pasien baru (spesifikasi BPJS) |
| `POST api/sinkron/kirim`, `GET api/sinkron/tarik/{tabel}`, `GET api/sinkron/pulih/{tabel}` | Bearer token sinkron outlet | Sinkron server outlet ↔ pusat (hanya di server pusat) |
| `GET booking/{outlet}` (web) | publik, rate-limited | Booking online pasien |

Semua endpoint publik dibatasi *rate limit*. Endpoint lain memerlukan login dan dibatasi per peran.

## Akun demo (password: `password`)

| Username | Peran |
|---|---|
| admin | Administrator |
| pendaftaran | Pendaftaran |
| perawat | Perawat |
| dokter / dokter2 / dokter3 | Dokter |
| apoteker | Apoteker |
| kasir | Kasir |

Login memakai captcha sederhana + rate limit 10 percobaan/menit. **Ganti semua password demo sebelum dipakai sungguhan.**

## Pengujian

```bash
mysql -uroot -e "CREATE DATABASE klinik_syafira_test"
php artisan test
```

`phpunit.xml` memaksa `OUTLET_KODE=A` dan `KLINIK_PERAN=pusat` agar setelan `.env` lokal (mis. server outlet B) tidak
memengaruhi test. Test mencakup alur pelayanan lengkap, perhitungan biaya & penjamin, jurnal & HPP, stok, klik ganda,
hak akses per peran, isolasi data antar-outlet, hibrid cloud, BPJS, dan SATUSEHAT.
