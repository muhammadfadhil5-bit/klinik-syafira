// Langkah tur kamera hero 01–05 (teks sama dengan data/tur.ts sumber; "Buat Janji" → "Booking").
export const TUR = [
  { id: 'ikhtisar', ruangId: null, label: 'Datang', kicker: '', judul: 'Berobat Tenang.', aksen: 'Antrean Terpantau.', teks: 'Ikuti perjalanan pasien dari datang sampai pulang, ruang demi ruang.' },
  { id: 'tunggu', ruangId: 'tunggu', label: 'Pendaftaran', kicker: 'Langkah 1 · Pendaftaran', judul: 'Ambil Nomor,', aksen: 'Tunggu dari Rumah.', teks: 'Daftar di loket atau lewat Booking. Nomor yang sedang dipanggil terlihat di sini, jadi Anda bisa datang saat giliran sudah dekat.' },
  { id: 'dokter', ruangId: 'dokter', label: 'Dokter', kicker: 'Langkah 2 · Pemeriksaan dokter', judul: 'Konsultasi', aksen: 'Sesuai Keluhan Anda.', teks: 'Dokter umum, dokter gigi, dan dokter spesialis memeriksa, menentukan diagnosis, lalu menulis resep bila diperlukan.' },
  { id: 'lab', ruangId: 'lab', label: 'Laboratorium', kicker: 'Langkah 3 · Laboratorium', judul: 'Cek Lab', aksen: 'di Gedung yang Sama.', teks: 'Bila dokter meminta pemeriksaan penunjang, sampel diperiksa di laboratorium klinik dan hasilnya langsung dikirim kembali ke dokter.' },
  { id: 'kasir', ruangId: 'kasir', label: 'Kasir & farmasi', kicker: 'Langkah 4 · Kasir & farmasi', judul: 'Bayar di Kasir,', aksen: 'Obat di Farmasi.', teks: 'Bayar tagihan di kasir dulu (konsultasi, lab, dan obat jadi satu), lalu ambil obat di farmasi. Peserta BPJS tidak membayar.' },
];
const KHUSUS = { ikhtisar: 14000, tunggu: 18000, kasir: 26000 };
export const durasiLangkah = (i) => KHUSUS[TUR[i]?.id] ?? 11500;
export const DURASI_LANGKAH_VIDEO = 5000;
