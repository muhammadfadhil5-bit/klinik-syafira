// Hero `/`: tur 3D klinik terpilih dengan bar langkah 01–05, ganti klinik tanpa memuat ulang model.
// Cadangan: video tur (perangkat lemah / 3D gagal / >8 detik); poster saja bila kurangi gerakan.
import { RUANG, WARNA_POLI, posisiSlot } from './alur.js';
import { tentukanTingkat } from './tingkat-3d.js';
import { TUR, durasiLangkah, DURASI_LANGKAH_VIDEO } from './tur.js';
import { ambil, dengar } from './antrean.js';

const BATAS_3D = 8000;
const LAMA_PENUTUP = 4500;

export function mulaiHero(el, data) {
  const $ = (s) => el.querySelector(s);
  const kanvas = $('[data-kanvas]'), poster = $('[data-poster]'), video = $('[data-video]'), bar = $('[data-bar-langkah]');
  const tombolJeda = $('[data-jeda]');
  const kurangiGerak = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const layarLebar = matchMedia('(min-width: 1024px)');
  const tingkat = tentukanTingkat();
  let tampilan = kurangiGerak ? 'poster' : tingkat === '2d' ? 'video' : '3d';
  // Poster tidak tampil saat pertama dibuka; hanya dipakai sebagai cadangan (kurangi gerakan, 3D gagal, video menyusul).
  if (tampilan !== '3d') poster.classList.remove('opacity-0');

  let klinik = null, berhenti = null, antrean = { online: true, pasien: [], poli: [] };
  let langkah = 0, jeda = kurangiGerak, putaran = 0, pulang = false, timer, timerPenutup, peta = null, siap = false, terlihat = true, dimulai = false;

  // ---- Bar langkah ----
  TUR.forEach((t, i) => {
    const li = document.createElement('li');
    li.innerHTML = `<button type="button" class="w-full text-left cursor-pointer group">
      <span class="block text-[11px] font-bold tabular-nums" data-no>0${i + 1}</span>
      <span class="block text-xs font-semibold truncate" data-label></span>
      <span class="block h-0.5 mt-1.5 bg-base-content/15 rounded-full overflow-hidden"><span class="block h-full bg-primary" data-isi style="width:0"></span></span></button>`;
    li.querySelector('[data-label]').textContent = t.label;
    li.firstChild.addEventListener('click', () => keLangkah(i));
    bar.appendChild(li);
  });

  function gambarBar() {
    [...bar.children].forEach((li, i) => {
      const b = li.firstChild, isi = li.querySelector('[data-isi]'), aktif = i === langkah;
      b.toggleAttribute('aria-current', aktif); if (aktif) b.setAttribute('aria-current', 'step');
      li.querySelector('[data-no]').className = `block text-[11px] font-bold tabular-nums ${aktif ? 'text-primary' : 'text-base-content/50'}`;
      li.querySelector('[data-label]').className = `block text-xs font-semibold truncate ${aktif ? '' : 'text-base-content/65 group-hover:text-base-content'}`;
      isi.style.animation = 'none'; void isi.offsetWidth;
      if (i < langkah) isi.style.width = '100%';
      else if (!aktif) isi.style.width = '0';
      else if (jeda || tampilan === 'poster') isi.style.width = '100%';
      else { isi.style.width = '0'; isi.style.animation = `isi-langkah ${tampilan === 'video' ? DURASI_LANGKAH_VIDEO : durasiLangkah(i)}ms linear forwards`; }
    });
    tombolJeda.innerHTML = jeda
      ? '<svg viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true"><path d="M7 4v16l13-8z"/></svg>'
      : '<svg viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg>';
    tombolJeda.setAttribute('aria-label', jeda ? 'Putar tur' : 'Jeda tur');
    const item = bar.children[langkah];
    if (bar.scrollWidth > bar.clientWidth && item) bar.scrollTo({ left: item.offsetLeft - bar.offsetLeft - 16, behavior: kurangiGerak ? 'auto' : 'smooth' });
  }

  function tampilkan() {
    const t = TUR[langkah];
    gambarBar();
    if (siap) { peta.fokus(t.ruangId, layarLebar.matches); peta.perbarui(penempatan()); }
    jadwalkan();
  }

  // ---- Orang di 3D ----
  function penempatan() {
    const hasil = [], isi = new Map();
    const tambah = (kunci, ruangId, urutanPoli, pemandu, milik) => {
      const ruang = RUANG.find((r) => r.id === ruangId);
      if (!ruang) return;
      const i = isi.get(ruang.id) ?? 0;
      isi.set(ruang.id, i + 1);
      hasil.push({ kunci, ruang, slot: posisiSlot(ruang, i), urutanPoli, milik, pemandu });
    };
    if (!pulang) tambah(`pemandu-${putaran}`, TUR[langkah].ruangId ?? 'tunggu', 0, true, false);
    for (const p of antrean.online ? antrean.pasien : []) tambah(`${klinik.kode}-${p.kunci}`, p.ruang, Math.max(0, WARNA_POLI.indexOf(p.warna)), false, !!p.milik);
    return hasil;
  }

  function jadwalkan() {
    clearTimeout(timer);
    if (jeda || tampilan !== '3d') return;
    const i = langkah;
    const tunggu = () => { timer = setTimeout(() => (document.hidden || !terlihat ? tunggu() : maju(i)), durasiLangkah(i)); };
    tunggu();
  }
  function maju(i) { if (i === TUR.length - 1) putaran++; langkah = (i + 1) % TUR.length; tampilkan(); }
  function keLangkah(i) {
    langkah = i;
    if (tampilan === 'video') { video.currentTime = (i * DURASI_LANGKAH_VIDEO) / 1000 + 0.05; jeda = false; video.play().catch(() => {}); }
    else jeda = true;
    tampilkan();
  }
  function saatKabar(kabar) {
    if (jeda || tampilan !== '3d') return;
    if (kabar === 'masuk' && langkah === 0) maju(0);
    if (kabar === 'keluar' && langkah === TUR.length - 1) {
      pulang = true; langkah = 0; tampilkan();
      clearTimeout(timerPenutup);
      timerPenutup = setTimeout(() => { putaran++; pulang = false; tampilkan(); }, LAMA_PENUTUP);
    }
  }
  tombolJeda.addEventListener('click', () => {
    jeda = !jeda;
    if (tampilan === 'video') jeda ? video.pause() : video.play().catch(() => {});
    tampilkan();
  });
  $('[data-lewati]').addEventListener('click', () => document.querySelector('[data-setelah-hero]')?.scrollIntoView({ behavior: kurangiGerak ? 'auto' : 'smooth' }));

  // ---- Video / 3D ----
  function keVideo() {
    if (!video) {
      // Tanpa video cadangan: tampilkan gambar poster saja dan hentikan putaran otomatis.
      tampilan = 'poster';
      siap = false;
      jeda = true;
      peta?.hancurkan(); peta = null;
      kanvas.classList.add('opacity-0');
      poster.classList.remove('opacity-0');
      tampilkan();
      return;
    }
    if (tampilan === 'video' && !video.classList.contains('hidden')) return;
    tampilan = 'video';
    siap = false;
    peta?.hancurkan(); peta = null;
    kanvas.classList.add('opacity-0');
    const s = video.querySelector('source');
    if (!s.src) { s.src = s.dataset.src; video.load(); }
    poster.classList.remove('opacity-0');
    video.classList.remove('hidden');
    video.addEventListener('canplay', () => poster.classList.add('opacity-0'), { once: true });
    video.addEventListener('timeupdate', () => {
      const i = Math.floor((video.currentTime * 1000) / DURASI_LANGKAH_VIDEO) % TUR.length;
      if (i !== langkah) { langkah = i; tampilkan(); }
    });
    if (!jeda) video.play().catch(() => {});
    tampilkan();
  }

  async function muat3d() {
    const batas = setTimeout(keVideo, BATAS_3D);
    try {
      const { Peta3D } = await import('./peta-3d.js');
      if (tampilan !== '3d') return;
      peta = new Peta3D(kanvas, tingkat, (id) => { const i = TUR.findIndex((t) => t.ruangId === id); if (i >= 0) keLangkah(i); }, keVideo, saatKabar);
      peta.namaKlinik = data.merek ?? '';
      peta.fokus(TUR[langkah].ruangId, layarLebar.matches);
      peta.setAktif(terlihat && !document.hidden);
      await peta.siap;
      clearTimeout(batas);
      if (tampilan !== '3d') return;
      siap = true;
      kanvas.classList.remove('opacity-0');
      poster.classList.add('opacity-0');
      tampilkan();
    } catch {
      clearTimeout(batas);
      keVideo();
    }
  }

  new IntersectionObserver(([e]) => { terlihat = e.isIntersecting; peta?.setAktif(terlihat && !document.hidden); }).observe(el);
  document.addEventListener('visibilitychange', () => peta?.setAktif(terlihat && !document.hidden));
  layarLebar.addEventListener('change', () => peta?.fokus(TUR[langkah].ruangId, layarLebar.matches));

  function mulai() {
    if (dimulai) return;
    dimulai = true;
    if (tampilan === '3d') {
      const muat = () => muat3d();
      'requestIdleCallback' in window ? requestIdleCallback(muat, { timeout: 1500 }) : setTimeout(muat, 300);
    } else if (tampilan === 'video') keVideo();
  }

  return {
    /** Ganti klinik di hero: model 3D tidak dimuat ulang, hanya orang-orangnya (§6.5). */
    pilihKlinik(kode) {
      const baru = data.klinik.find((k) => k.kode === kode);
      if (!baru) return;
      berhenti?.();
      klinik = baru;
      antrean = { online: true, pasien: [], poli: [] };
      berhenti = dengar(kode, (d) => { antrean = d; if (siap) peta.perbarui(penempatan()); });
      ambil(kode);
      if (tampilan !== '3d') { tampilkan(); } else { tampilkan(); }
      mulai();
    },
    jeda(b) { if (b && !jeda) { jeda = true; if (tampilan === 'video') video.pause(); gambarBar(); clearTimeout(timer); peta?.setAktif(false); } else if (!b) peta?.setAktif(terlihat && !document.hidden); },
  };
}
