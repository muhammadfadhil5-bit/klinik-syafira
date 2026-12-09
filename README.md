# SIKLINIK — Sistem Informasi Manajemen Klinik

Aplikasi manajemen klinik rawat jalan (Laravel 13 + MySQL/MariaDB + Tailwind CSS 4 + Alpine.js).
Konsep alur kerja terinspirasi dari aplikasi klinik yang ada, tetapi kode, tampilan, dan branding dibuat baru.
Seluruh data pasien pada seeder adalah **data fiktif**.

## Alur pelayanan

```
Pendaftaran ─► Antrean ─► Pemeriksaan (SOAP, ICD-10, tindakan, resep) ─► Kasir ─► Farmasi (serah obat, stok berkurang) ─► Selesai
```

## Modul

| Modul | Peran | Isi |
|---|---|---|
| Dashboard | semua | Statistik harian, tren 14 hari, antrean per poli, diagnosa terbanyak, stok menipis |
| Data Pasien | pendaftaran, perawat, dokter | CRUD pasien, No. RM otomatis, riwayat kunjungan, cetak kartu pasien |
| Pendaftaran | pendaftaran | Cari/registrasi pasien, pilih poli → dokter, nomor antrean otomatis per poli, cetak tiket |
| Antrean | pendaftaran, perawat, dokter | Panggil berikutnya / panggil ulang; **layar TV** (`/antrean/layar`) dengan suara & nama tersamar |
| Pemeriksaan | perawat, dokter | Tanda vital + IMT, SOAP, diagnosa ICD-10, tindakan, e-resep dengan cek stok & alergi, tindak lanjut |
| Kasir | kasir | Rincian biaya otomatis, diskon, porsi penjamin (BPJS/asuransi), tunai/debit/QRIS/transfer, kwitansi |
| Farmasi | apoteker | Resep masuk, siapkan → serahkan (hanya bila lunas), etiket obat |
| Stok Obat | apoteker | Master obat, kartu stok, mutasi masuk/keluar/stok opname, peringatan menipis & kedaluwarsa |
| Laporan | kasir, dokter | Kunjungan, pendapatan, 10 besar penyakit, pemakaian obat; unduh CSV & cetak |
| Admin | admin | Master poli/dokter/tindakan/penjamin/ICD-10, pengguna & peran, pengaturan klinik |

Admin dapat mengakses semua menu.

## Instalasi (Laragon)

```bash
composer install
npm install && npm run build
cp .env.example .env   # atur DB_DATABASE=klinik_syafira
php artisan key:generate
php artisan migrate --seed
```

Buka `http://klinik-syafira.test` (Laragon → *Reload* untuk membuat virtual host), atau `php artisan serve`.

## Akun demo (password: `password`)

| Username | Peran |
|---|---|
| admin | Administrator |
| pendaftaran | Pendaftaran |
| perawat | Perawat |
| dokter / dokter2 / dokter3 | Dokter |
| apoteker | Apoteker |
| kasir | Kasir |

Login memakai captcha sederhana (penjumlahan) + rate limit 10 percobaan/menit.
**Ganti semua password demo sebelum dipakai sungguhan.**

## Pengujian

```bash
mysql -uroot -e "CREATE DATABASE klinik_syafira_test"
php artisan test
```

Test mencakup alur lengkap, perhitungan biaya & penjamin, validasi stok, anti-pendaftaran ganda, dan hak akses per peran.
