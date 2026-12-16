const LEBAR = 32;
const DALAM = 7;
const LORONG_Z = 5.5;
const JALAN_DATANG = [{ x: -3, z: 10.5 }, { x: 3, z: 10.5 }];
const PINTU_MASUK = { x: 3, z: 8.3 };
const PINTU_KELUAR = { x: LEBAR + 1.5, z: LORONG_Z };
const RUANG = [
  {
    id: "tunggu",
    status: "WAITING",
    nomor: 1,
    nama: "Pendaftaran & ruang tunggu",
    singkat: "Pendaftaran",
    // ruangannya melebar ke bekas ruang triage, jadi kamera digeser dan dimundurkan
    fokusX: 5.6,
    jarak: 1.3,
    x: 0,
    z: 0,
    w: 6,
    d: 4,
    warna: "#dcefed",
    ket: "Daftar di loket atau lewat Buat Janji, lalu tunggu nomor Anda dipanggil."
  },
  {
    id: "triage",
    status: null,
    nomor: null,
    nama: "",
    singkat: "",
    x: 6,
    z: 0,
    w: 4,
    d: 4,
    warna: "#dcebe0",
    ket: ""
  },
  {
    id: "dokter",
    status: "IN_CONSULTATION",
    nomor: 2,
    nama: "Pemeriksaan dokter",
    singkat: "Dokter",
    x: 10,
    z: 0,
    w: 6,
    d: 4,
    warna: "#d9e6f2",
    ket: "Dokter memeriksa, menentukan diagnosis, dan menulis resep bila perlu."
  },
  {
    id: "lab",
    status: "SUPPORTING_SERVICE",
    nomor: 3,
    nama: "Laboratorium",
    singkat: "Lab",
    x: 16,
    z: 0,
    w: 6,
    d: 4,
    warna: "#e7def0",
    ket: "Bila dokter meminta, sampel diperiksa di laboratorium lalu hasilnya kembali ke dokter."
  },
  {
    id: "kasir",
    status: "BILLING",
    nomor: 4,
    nama: "Kasir & farmasi",
    singkat: "Kasir/obat",
    x: 22,
    z: 0,
    w: 6,
    d: 4,
    warna: "#d6ecea",
    ket: "Bayar tagihan di kasir, lalu ambil obat di farmasi (peserta BPJS tidak membayar)."
  },
  // Bukan langkah pelayanan: ruang duduk untuk keluarga yang menunggu (tanpa nomor langkah).
  {
    id: "keluar",
    status: null,
    nomor: null,
    nama: "Ruang keluarga",
    singkat: "Ruang keluarga",
    x: 28,
    z: 0,
    w: 4,
    d: 4,
    warna: "#e6ecec",
    ket: "Ruang duduk untuk keluarga atau pengantar yang menunggu."
  }
];
const ruangDariStatus = (status) => RUANG.find((r) => r.status === status);
const depanPintu = (r) => ({ x: r.x + r.w / 2, z: LORONG_Z });
const KURSI_TUNGGU = [{ u: 2, v: 1.9 }, { u: 4, v: 1.9 }, { u: 0.8, v: 1.9 }, { u: 5.2, v: 1 }];
function posisiSlot(r, i) {
  if (r.id === "tunggu") {
    const k = KURSI_TUNGGU[Math.min(i, KURSI_TUNGGU.length - 1)];
    return { x: r.x + k.u, z: r.z + r.d - k.v };
  }
  const kolom = Math.max(1, Math.floor((r.w - 1.2) / 0.9));
  const baris = Math.max(1, Math.floor((r.d - 1.6) / 0.9));
  const n = Math.min(i, kolom * baris - 1);
  const atas = r.z < LORONG_Z;
  const zAwal = atas ? r.z + r.d - 0.8 : r.z + 0.8;
  return {
    x: r.x + 0.9 + n % kolom * 0.9,
    z: zAwal + (atas ? -1 : 1) * Math.floor(n / kolom) * 0.9
  };
}
const WARNA_POLI = ["#2f7fbf", "#d98a1c", "#c2477a", "#3f9a5c", "#7a59c2"];
export {
  DALAM,
  JALAN_DATANG,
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
