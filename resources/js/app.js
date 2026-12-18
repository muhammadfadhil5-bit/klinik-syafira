import './echo';
import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import notifikasi from './notifikasi';

window.Chart = Chart;
window.Alpine = Alpine;

window.rupiah = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');

/**
 * Umur dari tanggal lahir (YYYY-MM-DD), mis. "34 tahun 2 bulan", "8 bulan 12 hari", "5 hari".
 * Kosong bila tanggal tidak valid atau di masa depan.
 */
window.hitungUmur = (tgl, acuan = new Date()) => {
    if (!tgl || !/^\d{4}-\d{2}-\d{2}$/.test(tgl)) return '';
    const [y, m, d] = tgl.split('-').map(Number);
    const lahir = new Date(y, m - 1, d);
    const kini = new Date(acuan.getFullYear(), acuan.getMonth(), acuan.getDate());
    if (isNaN(lahir) || lahir > kini) return '';
    let th = kini.getFullYear() - lahir.getFullYear();
    let bl = kini.getMonth() - lahir.getMonth();
    let hr = kini.getDate() - lahir.getDate();
    if (hr < 0) { bl--; hr += new Date(kini.getFullYear(), kini.getMonth(), 0).getDate(); }
    if (bl < 0) { th--; bl += 12; }
    if (th > 0) return th + ' tahun' + (bl ? ' ' + bl + ' bulan' : '');
    if (bl > 0) return bl + ' bulan' + (hr ? ' ' + hr + ' hari' : '');
    return hr ? hr + ' hari' : 'Lahir hari ini';
};

/** Komponen autocomplete generik: x-data="lookup('/lookup/pasien')" */
Alpine.data('lookup', (url, extra = {}) => ({
    q: '', items: [], open: false, loading: false, active: 0, ...extra,
    async search() {
        if (this.q.length < 1) { this.items = []; this.open = false; return; }
        this.loading = true;
        const res = await fetch(url + (url.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent(this.q), { headers: { Accept: 'application/json' } });
        this.items = await res.json();
        this.loading = false; this.open = true; this.active = 0;
    },
    move(d) { if (this.items.length) this.active = (this.active + d + this.items.length) % this.items.length; },
}));

/** Odontogram interaktif (FDI, 5 permukaan). Logika temuan & DMF sama dengan App\Models\Odontogram. */
Alpine.data('odontogram', (init, kp, kg, mahkota) => ({
    od: JSON.parse(JSON.stringify(init || {})), tool: 'car',
    get json() { return JSON.stringify(this.od); },
    t(n) { return this.od[n] || {}; },
    fill(n, p) { const c = this.t(n).s?.[p]; return c && kp[c] ? kp[c][1] : '#ffffff'; },
    crown(n) { return mahkota[this.t(n).k] || 'none'; },
    sym(n) { const k = this.t(n).k; return k && !mahkota[k] && kg[k] ? kg[k][1] : ''; },
    symSize(n) { const l = [...this.sym(n)].length; return l <= 1 ? 24 : (l === 2 ? 13 : 10); },
    klik(n, p) {
        const cur = this.t(n);
        const t = { k: cur.k || null, s: { ...(cur.s || {}) } };
        if (this.tool === 'hapus') { if (t.s[p]) delete t.s[p]; else t.k = null; }
        else if (kp[this.tool]) { if (t.s[p] === this.tool) delete t.s[p]; else t.s[p] = this.tool; }
        else if (kg[this.tool]) { t.k = t.k === this.tool ? null : this.tool; }
        const od = { ...this.od };
        if (!t.k && !Object.keys(t.s).length) delete od[n];
        else od[n] = Object.fromEntries(Object.entries({ k: t.k, s: Object.keys(t.s).length ? t.s : null }).filter(([, v]) => v));
        this.od = od;
    },
    reset() { if (confirm('Kosongkan seluruh tanda odontogram?')) this.od = {}; },
    nama(n, p) { return p === 'O' && [1, 2, 3].includes(n % 10) ? 'I' : p; },
    get temuan() {
        return Object.keys(this.od).map(Number).sort((a, b) => a - b).map(n => {
            const t = this.od[n], bagian = [];
            if (t.k) bagian.push(kg[t.k]?.[0] ?? t.k);
            const per = {};
            Object.entries(t.s || {}).forEach(([p, c]) => (per[c] ??= []).push(this.nama(n, p)));
            Object.entries(per).forEach(([c, ps]) => bagian.push(`${kp[c]?.[0] ?? c} (${ps.join(', ')})`));
            return { gigi: n, teks: bagian.join('; ') };
        }).filter(r => r.teks);
    },
    get dmf() {
        const r = { D: 0, M: 0, F: 0, d: 0, e: 0, f: 0 };
        Object.entries(this.od).forEach(([n, t]) => {
            const tetap = Math.floor(n / 10) <= 4, s = Object.values(t.s || {}), k = t.k;
            if (k === 'mis') r[tetap ? 'M' : 'e']++;
            else if (s.includes('car') || k === 'rrx') r[tetap ? 'D' : 'd']++;
            else if (s.some(c => ['amf', 'cof', 'gic'].includes(c)) || mahkota[k]) r[tetap ? 'F' : 'f']++;
        });
        return { ...r, DMF: r.D + r.M + r.F, def: r.d + r.e + r.f };
    },
}));

/** Form rujukan lanjut (referensi spesialis/sarana/khusus & pencarian faskes dari PCare). */
Alpine.data('rujukanForm', (init, opts) => ({
    f: { ...init }, opts, list: { spesialis: [], sub: [], sarana: [], khusus: [] }, faskes: [], loading: false, err: '',
    async get(url) {
        const r = await fetch(url, { headers: { Accept: 'application/json' } });
        const j = await r.json();
        if (!r.ok || j.error) throw new Error(j.error || 'Gagal memuat data dari BPJS.');
        return j;
    },
    async init() {
        if (!opts.bpjs) return;
        try {
            [this.list.spesialis, this.list.sarana, this.list.khusus] = await Promise.all(['spesialis', 'sarana', 'khusus'].map(j => this.get(`${opts.ref}/${j}`)));
            if (this.f.kd_spesialis) this.list.sub = await this.get(`${opts.ref}/subspesialis?kode=${encodeURIComponent(this.f.kd_spesialis)}`);
        } catch (e) { this.err = e.message; }
    },
    nama(list, k, n, v) { return list.find(x => String(x[k]) === String(v))?.[n] ?? ''; },
    async pilihSpesialis() {
        this.f.nm_spesialis = this.nama(this.list.spesialis, 'kdSpesialis', 'nmSpesialis', this.f.kd_spesialis);
        this.f.kd_subspesialis = ''; this.f.nm_subspesialis = ''; this.list.sub = []; this.resetPpk();
        if (!this.f.kd_spesialis) return;
        try { this.list.sub = await this.get(`${opts.ref}/subspesialis?kode=${encodeURIComponent(this.f.kd_spesialis)}`); } catch (e) { this.err = e.message; }
    },
    resetPpk() { Object.assign(this.f, { kd_ppk: '', nm_ppk: '', alamat_ppk: '', telp_ppk: '' }); this.faskes = []; },
    pilihPpk(p) { Object.assign(this.f, { kd_ppk: p.kdppk, nm_ppk: p.nmppk, alamat_ppk: p.alamatPpk || '', telp_ppk: p.telpPpk || '' }); this.faskes = []; },
    async cariFaskes() {
        this.err = ''; this.loading = true; this.faskes = [];
        try {
            const q = new URLSearchParams({ jenis: this.f.jenis, tgl: this.f.tgl, kd_subspesialis: this.f.kd_subspesialis || '', kd_sarana: this.f.kd_sarana || '', kd_khusus: this.f.kd_khusus || '' });
            this.faskes = await this.get(`${opts.faskes}?${q}`);
            if (!this.faskes.length) this.err = 'Tidak ada faskes rujukan tersedia untuk pilihan & tanggal ini.';
        } catch (e) { this.err = e.message; }
        this.loading = false;
    },
}));

/**
 * Daftar alergi pasien berkode untuk SATUSEHAT (AllergyIntolerance).
 * Obat → cari kode KFA zat aktif lewat server; makanan & lingkungan → daftar SNOMED (App\Models\PasienAlergi::ALERGEN).
 * Alergi yang diketik bebas tanpa memilih saran tetap tersimpan, tetapi tidak terkirim ke SATUSEHAT.
 */
Alpine.data('alergiEditor', (init, urlKfa, alergen) => ({
    rows: init,
    aktif: null,
    saran: [],
    memuat: false,
    timer: null,
    tambah() { this.rows.push({ kategori: 'obat', nama: '', sistem: '', kode: '', reaksi: '' }); },
    gantiKategori(r) { r.sistem = ''; r.kode = ''; this.saran = []; },
    ketik(i) {
        const r = this.rows[i];
        r.sistem = ''; r.kode = '';
        this.aktif = i;
        clearTimeout(this.timer);
        const q = (r.nama || '').trim().toLowerCase();
        if (r.kategori !== 'obat') {
            this.saran = Object.entries(alergen)
                .filter(([, [kat, nama, en]]) => kat === r.kategori && (q === '' || nama.toLowerCase().includes(q) || en.toLowerCase().includes(q)))
                .map(([kode, [, nama, en]]) => ({ kode, nama, ket: 'SNOMED ' + kode + ' · ' + en }));
            return;
        }
        if (q.length < 3) { this.saran = []; return; }
        this.timer = setTimeout(async () => {
            this.memuat = true;
            try {
                const res = await fetch(urlKfa + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                this.saran = res.ok ? (await res.json()).map((z) => ({ ...z, ket: 'KFA zat aktif ' + z.kode })) : [];
            } catch { this.saran = []; }
            this.memuat = false;
        }, 350);
    },
    pilih(i, s) {
        const r = this.rows[i];
        r.nama = s.nama; r.kode = s.kode; r.sistem = r.kategori === 'obat' ? 'kfa' : 'snomed';
        this.saran = []; this.aktif = null;
    },
    tutup(i) { setTimeout(() => { if (this.aktif === i) { this.aktif = null; this.saran = []; } }, 200); },
}));

Alpine.data('notifikasi', notifikasi);
Alpine.start();
