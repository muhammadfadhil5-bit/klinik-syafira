// Denah gedung Klinik Telagasari (satuan meter) untuk tur 3D di halaman depan.
// Semua angka diambil dari model Blender (gedung-klinik-dalam.blend): x denah = x Blender + 8,75; z denah = 11,75 - y Blender.
const LEBAR = 10.5;
const DALAM = 11.75;
const LORONG_Z = 6.15;
const PI = Math.PI;
// Garis jalan di trotoar: paving terang di tepi jalan raya (aspal mulai di z 25,4 denah), bukan di tengah aspal.
const Z_TROTOAR = 24.25;
// Lewat sisi tanda MASUK, menghindari papan batu (x -5,45..1,05 di Blender), lalu lurus ke pintu masuk.
const JALAN_DATANG = [{ x: -1.25, z: Z_TROTOAR }, { x: 10.95, z: Z_TROTOAR }, { x: 10.95, z: 16.25 }, { x: 7.25, z: 12.95 }];
const PINTU_MASUK = { x: 7.25, z: 11.6 };
const PINTU_KELUAR = { x: 10.5, z: 6.175 };
// Jalan pulang: lewat teras IGD, di kiri ambulans, menghindari kerucut dan mobil, lalu menjauh dari gedung.
const JALAN_PULANG = [{ x: 12.25, z: 6.15 }, { x: 12.25, z: 11.2 }, { x: 11.4, z: 12 }, { x: 11.4, z: Z_TROTOAR }, { x: 20.75, z: Z_TROTOAR }];
// Ruang tunggu: dua baris kursi, celah jalan di depan baris B (z 8,9) dan di antara kedua baris (z 9,88).
const JALAN_KURSI_B = 8.9;
const JALAN_KURSI_A = 9.88;
const UJUNG_BARIS = 4.3;
const X_KURSI = [3.64, 3.06, 2.48, 1.9, 1.32, 0.74];
const KURSI_TUNGGU = [
  ...X_KURSI.map((x) => ({ x, z: 9.4, hadap: PI, duduk: true, via: [{ x, z: JALAN_KURSI_B }] })),
  ...X_KURSI.map((x) => ({
    x,
    z: 10.35,
    hadap: PI,
    duduk: true,
    via: [{ x: UJUNG_BARIS, z: JALAN_KURSI_B }, { x: UJUNG_BARIS, z: JALAN_KURSI_A }, { x, z: JALAN_KURSI_A }]
  }))
];
/**
 * Setiap ruang punya:
 * - masuk: titik dari lorong sampai di dalam ruang (titik pertama selalu di garis lorong, z = LORONG_Z);
 * - slot: tempat pasien, urut. `via` = titik antara dari ujung `masuk` ke slot, `hadap` = arah saat diam
 *   (rotation.y), `duduk` = duduk di kursi. Tanpa `hadap`, arah mengikuti sisi ruang terhadap lorong;
 * - kamera: posisi dan titik pandang (x, z, tinggi) langkah tur di ruang itu.
 */
const RUANG = [
  {
    id: "tunggu",
    status: "WAITING",
    nomor: 1,
    nama: "Pendaftaran & ruang tunggu",
    singkat: "Pendaftaran",
    x: 0,
    z: 6.75,
    w: 10.5,
    d: 4.7,
    pintuX: 6.35,
    warna: "#dcefed",
    ket: "Daftar di loket atau lewat Buat Janji, lalu tunggu nomor Anda dipanggil.",
    masuk: [{ x: 6.35, z: LORONG_Z }, { x: 6.35, z: 6.75 }, { x: 6.35, z: JALAN_KURSI_B }],
    // Tempat pemandu mendaftar: berdiri di depan loket menghadap -z.
    loket: { x: 1.4, z: 8.7, hadap: PI },
    slot: KURSI_TUNGGU,
    kamera: { posisi: { x: -0.75, z: 16.55, y: 8.5 }, pandang: { x: 3.55, z: 9.15, y: 0.4 } }
  },
  {
    id: "dokter",
    status: "IN_CONSULTATION",
    nomor: 2,
    nama: "Pemeriksaan dokter",
    singkat: "Dokter",
    x: 0,
    z: 0,
    w: 4.75,
    d: 5.25,
    pintuX: 3.675,
    warna: "#d9e6f2",
    ket: "Dokter memeriksa, menentukan diagnosis, dan menulis resep bila perlu.",
    masuk: [{ x: 3.675, z: LORONG_Z }, { x: 3.675, z: 5.25 }, { x: 3.675, z: 4.5 }],
    // Kursi pasien, lalu kursi pendamping, di depan meja dokter.
    slot: [
      { x: 2.05, z: 4, hadap: PI, duduk: true, via: [{ x: 2.05, z: 4.5 }] },
      { x: 2.73, z: 4.05, hadap: PI, duduk: true, via: [{ x: 2.73, z: 4.5 }] }
    ],
    kamera: { posisi: { x: -1.25, z: 9.15, y: 7.6 }, pandang: { x: 2.45, z: 3.15, y: 0.5 } }
  },
  {
    id: "lab",
    status: "SUPPORTING_SERVICE",
    nomor: 3,
    nama: "Laboratorium",
    singkat: "Lab",
    x: 4.75,
    z: 0,
    w: 3.1,
    d: 5.25,
    pintuX: 6.275,
    warna: "#e7def0",
    ket: "Bila dokter meminta, sampel diperiksa di laboratorium lalu hasilnya kembali ke dokter.",
    masuk: [{ x: 6.275, z: LORONG_Z }, { x: 6.275, z: 5.25 }, { x: 5.85, z: 4.45 }],
    // Kursi ambil darah menghadap analis (+x), lalu berdiri menunggu; daun pintu lab terbuka di x 6,6.
    slot: [
      { x: 5.4, z: 3.55, hadap: PI / 2, duduk: true, via: [{ x: 5.85, z: 3.55 }] },
      { x: 6, z: 4.6, via: [] },
      { x: 7.2, z: 4.6, via: [{ x: 6.4, z: 4 }] }
    ],
    kamera: { posisi: { x: 2.75, z: 11.15, y: 9 }, pandang: { x: 6.35, z: 2.95, y: 0.4 } }
  },
  {
    id: "kasir",
    status: "BILLING",
    nomor: 4,
    nama: "Kasir & farmasi",
    singkat: "Kasir/obat",
    x: 7.85,
    z: 0,
    w: 2.65,
    d: 5.25,
    pintuX: 9.175,
    warna: "#d6ecea",
    ket: "Bayar tagihan di kasir, lalu ambil obat di farmasi (peserta BPJS tidak membayar).",
    // Konter terbuka ke lorong: pasien berdiri di lorong menghadap konter.
    masuk: [{ x: 8.5, z: LORONG_Z }],
    kasir: { x: 8.5, z: 5.9, hadap: PI },
    farmasi: { x: 9.75, z: 5.9, hadap: PI },
    jalanPulang: JALAN_PULANG,
    slot: [
      { x: 8.5, z: 5.9, hadap: PI, via: [] },
      { x: 9.75, z: 5.9, hadap: PI, via: [{ x: 9.75, z: LORONG_Z }] },
      { x: 7.6, z: LORONG_Z, via: [] },
      { x: 7, z: LORONG_Z, via: [] }
    ],
    kamera: { posisi: { x: 5.95, z: 12.95, y: 9 }, pandang: { x: 10.15, z: 5.15, y: 0.4 } }
  },
  // Bukan langkah pelayanan: pojok sofa untuk keluarga yang menunggu (tanpa nomor langkah).
  {
    id: "keluar",
    status: null,
    nomor: null,
    nama: "Ruang keluarga",
    singkat: "Ruang keluarga",
    x: 8.05,
    z: 6.9,
    w: 2.3,
    d: 2.05,
    warna: "#e6ecec",
    ket: "Ruang duduk untuk keluarga atau pengantar yang menunggu."
  }
];
const ruangDariStatus = (status) => RUANG.find((r) => r.status === status);
/** Titik di lorong tepat di depan pintu ruang. */
const depanPintu = (r) => ({ x: r.pintuX ?? r.x + r.w / 2, z: LORONG_Z });
/** Slot ke-i di ruang r (indeks dibatasi ke slot terakhir). Ruang tanpa slot memakai titik tengahnya. */
function posisiSlot(r, i) {
  if (!r.slot?.length) return { x: r.x + r.w / 2, z: r.z + r.d / 2, via: [] };
  return r.slot[Math.min(i, r.slot.length - 1)];
}
const WARNA_POLI = ["#2f7fbf", "#d98a1c", "#c2477a", "#3f9a5c", "#7a59c2"];
export {
  DALAM,
  JALAN_DATANG,
  JALAN_KURSI_B,
  LEBAR,
  LORONG_Z,
  PINTU_KELUAR,
  PINTU_MASUK,
  RUANG,
  WARNA_POLI,
  depanPintu,
  posisiSlot,
  ruangDariStatus
};
