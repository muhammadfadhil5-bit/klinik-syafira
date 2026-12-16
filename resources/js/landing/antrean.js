// Antrean publik. Data hanya nomor antrean, ruang, dan warna poli: tidak pernah memuat nama pasien.
// Sementara membaca GET /antrean/{kode} tiap 5 detik. Siaran realtime lewat channel publik `antrean.{outlet}`
// (Echo + Reverb) adalah pekerjaan lanjutan (§13B.10): butuh perubahan di luar modul Landing.
const JEDA = 5000;
const pendengar = new Map(); // kode -> Set(fn)
const cache = new Map(); // kode -> data
let urlDasar = '/antrean';
let tiket = { kode: null, nomor: '' };

export const pesanOffline = (nama) => `Antrean ${nama} sedang tidak tersedia. Data akan muncul lagi saat klinik terhubung.`;
export const ambilCache = (kode) => cache.get(kode);

export function aturAntrean(url, awal) {
  urlDasar = url;
  for (const [k, d] of Object.entries(awal ?? {})) cache.set(k, d);
}

/** Berlangganan antrean satu klinik. Mengembalikan fungsi berhenti. */
export function dengar(kode, fn) {
  if (!pendengar.has(kode)) pendengar.set(kode, new Set());
  pendengar.get(kode).add(fn);
  if (cache.has(kode)) fn(cache.get(kode));
  return () => pendengar.get(kode)?.delete(fn);
}

export async function ambil(kode) {
  const q = tiket.kode === kode && tiket.nomor ? `?tiket=${encodeURIComponent(tiket.nomor)}` : '';
  let d;
  try {
    const r = await fetch(`${urlDasar}/${encodeURIComponent(kode)}${q}`, { headers: { Accept: 'application/json' } });
    if (!r.ok) throw new Error(String(r.status));
    d = await r.json();
  } catch {
    d = { online: false, pasien: [], poli: [], menunggu: 0 };
  }
  cache.set(kode, d);
  pendengar.get(kode)?.forEach((fn) => fn(d));
  return d;
}

export function cariTiket(kode, nomor) {
  tiket = { kode, nomor: nomor.trim().toUpperCase() };
  return ambil(kode);
}

export function mulaiPolling() {
  const putar = () => { if (!document.hidden) for (const k of pendengar.keys()) if (pendengar.get(k).size) ambil(k); };
  setInterval(putar, JEDA);
}

/** Isi kartu klinik di bagian "Antrean hari ini". */
export function gambarKartuAntrean(el, nama, d) {
  const isi = el.querySelector('[data-isi-antrean]');
  el.querySelector('[data-total-menunggu]').textContent = d.online ? d.poli.reduce((n, p) => n + Number(p.menunggu), 0) : '-';
  if (!d.online) { isi.innerHTML = `<p class="rounded-2xl bg-base-200 p-3 text-sm text-warning font-semibold"></p>`; isi.firstChild.textContent = pesanOffline(nama); return; }
  if (!d.poli.length) { isi.innerHTML = '<p class="rounded-2xl bg-base-200 p-3 text-sm text-base-content/70">Belum ada antrean hari ini.</p>'; return; }
  const kolom = 'grid grid-cols-[minmax(0,1fr)_repeat(3,3.75rem)] sm:grid-cols-[minmax(0,1fr)_repeat(3,4.5rem)] items-center gap-1 px-2.5';
  const judul = document.createElement('p');
  judul.className = `${kolom} pb-1.5 pt-1 text-[10px] font-bold uppercase tracking-wide text-base-content/55`;
  judul.setAttribute('aria-hidden', 'true');
  judul.innerHTML = '<span>Poli</span><span class="text-center">Dilayani</span><span class="text-center">Menunggu</span><span class="text-center">Total</span>';
  const ul = document.createElement('ul');
  ul.className = 'space-y-1';
  const angka = (label, kunci, warna = '') => `<span class="text-center"><span class="sr-only">${label} </span><b class="text-lg tabular-nums ${warna}" data-${kunci}></b></span>`;
  for (const p of d.poli) {
    const li = document.createElement('li');
    li.className = `${kolom} min-h-13 rounded-2xl py-2 odd:bg-base-200`;
    li.innerHTML = `<span class="flex items-center gap-2.5 text-sm font-bold leading-snug"><span class="size-2.5 rounded-full shrink-0" data-warna></span><span data-nama></span></span>
      ${angka('Dilayani', 'dilayani', 'text-primary')}${angka('Menunggu', 'menunggu')}${angka('Total', 'total', 'text-base-content/60')}`;
    li.querySelector('[data-warna]').style.background = p.warna;
    for (const kunci of ['nama', 'menunggu', 'total']) li.querySelector(`[data-${kunci}]`).textContent = p[kunci];
    li.querySelector('[data-dilayani]').textContent = p.dilayani ?? '-';
    ul.appendChild(li);
  }
  isi.replaceChildren(judul, ul);
}
