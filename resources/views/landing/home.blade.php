@extends('landing.layout')
@section('title', $merek.' · Klinik')

@php
    $isPharmacy = false;
    $klinikTerpilih = $klinik->firstWhere('kode', $terpilih);
@endphp

@section('content')
{{-- 1. Hero: tur 3D klinik terpilih. --}}
<section id="hero" class="relative overflow-hidden bg-[#f1f7f6] flex flex-col lg:block lg:h-svh lg:min-h-[700px] scroll-mt-0" aria-label="Alur pelayanan klinik" data-hero>
    <script type="application/json" data-landing>@json($dataJs)</script>

    <div class="order-1 relative h-[50svh] min-h-[300px] mt-[4.5rem] lg:mt-0 lg:absolute lg:inset-0 lg:h-auto {{ $isPharmacy ? 'hidden' : '' }}" data-hero-3d>
        <img src="{{ asset('3d/klinik-poster.jpg') }}" alt="" aria-hidden="true" fetchpriority="high" decoding="async" data-poster
             class="absolute inset-0 size-full object-cover object-[78%_50%] lg:object-contain lg:object-center transition-opacity duration-700">
                <canvas data-kanvas class="absolute inset-0 size-full transition-opacity duration-700 opacity-0" aria-hidden="true"></canvas>
        <ol class="sr-only" aria-label="Langkah alur pelayanan">
            <li>Datang</li><li>Pendaftaran</li><li>Dokter</li><li>Laboratorium</li><li>Kasir &amp; farmasi</li>
        </ol>
    </div>
    <div class="hidden {{ $isPharmacy ? '' : 'lg:block' }} absolute inset-y-0 left-0 w-[56%] bg-gradient-to-r from-[#f1f7f6] via-[#f1f7f6]/90 to-transparent pointer-events-none" aria-hidden="true" data-hero-gradasi></div>

    {{-- Kolom klinik --}}
    <div class="order-3 relative lg:absolute lg:inset-y-0 lg:left-0 lg:w-[calc(max(1.5rem,calc((100vw-80rem)/2+1.5rem))+min(35rem,calc(38vw+2rem)))]
                px-4 sm:px-6 lg:pl-[max(1.5rem,calc((100vw-80rem)/2+1.5rem))] lg:pr-0 flex flex-col justify-center pt-5 lg:pt-20 pb-6 lg:pb-20 {{ $isPharmacy ? 'hidden' : '' }}" data-hero-klinik>
        <p class="text-[10px] font-bold uppercase tracking-[0.3em] text-base-content/60" data-kicker>{{ $klinikTerpilih['nama'] ?? '' }}</p>
        <h1 class="text-[clamp(1.75rem,8.4vw,2.5rem)] lg:text-[clamp(2rem,3.6vw,3.25rem)] leading-[1.06] font-extrabold tracking-[-0.03em] mt-3">
            <span class="block whitespace-nowrap" data-judul>Berobat Tenang.</span>
            <span class="block whitespace-nowrap text-primary" data-aksen>Antrean Terpantau.</span>
        </h1>
        <p class="text-sm xl:text-[15px] leading-relaxed text-base-content/75 mt-4 max-w-[26rem] text-pretty lg:[@media(max-height:820px)]:hidden" data-teks>Ikuti perjalanan pasien dari datang sampai pulang, ruang demi ruang.</p>
        @if($klinik->count() > 1)
            <div class="mt-4 max-w-[26rem] flex gap-1 rounded-full bg-base-100/95 p-1 shadow-lg shadow-black/5" role="group" aria-label="Pilih klinik">
                @foreach($klinik as $c)
                    <button type="button" class="flex-1 min-w-0 truncate rounded-full px-3 py-1.5 text-xs font-bold text-base-content/70 transition-colors aria-pressed:bg-primary aria-pressed:text-primary-content" data-pilih-klinik="{{ $c['kode'] }}" aria-pressed="false" title="{{ $c['nama'] }}">{{ \Illuminate\Support\Str::afterLast($c['nama'], ' ') }}</button>
                @endforeach
            </div>
        @endif
        <div class="mt-2 max-w-[26rem] bg-base-100/95 rounded-3xl shadow-xl shadow-black/5 p-4 sm:p-5" data-kartu aria-live="polite"></div>
        <form class="max-w-[26rem] mt-2 rounded-3xl bg-base-100/95 shadow-lg shadow-black/5 p-2.5" data-cari-saya id="cari-saya">
            <label for="kode-tiket" class="block text-xs font-bold text-base-content/70 px-1">Sudah punya kode booking?</label>
            <div class="flex items-center gap-1.5 mt-1.5 rounded-full bg-base-200 p-1 pl-3.5 focus-within:ring-2 focus-within:ring-primary/40">
                <x-icon name="search" class="size-4 shrink-0 text-base-content/45" />
                <input id="kode-tiket" class="flex-1 min-w-0 bg-transparent text-sm font-semibold uppercase outline-none placeholder:normal-case placeholder:font-normal placeholder:text-base-content/45" name="tiket" placeholder="Contoh: AB12CD34" autocomplete="off">
                <button type="submit" class="btn btn-sm h-9 btn-primary rounded-full px-4">Cari saya</button>
            </div>
        </form>
        <p class="text-xs text-base-content/75 mt-1.5 max-w-[26rem] hidden" aria-live="polite" data-pesan-tiket></p>
        @if($namaPasien)
            <form method="POST" action="{{ route('landing.lupakan') }}" class="text-xs text-base-content/75 mt-2 max-w-[26rem]">
                @csrf
                Halo, <b>{{ $namaPasien }}</b>. Nama ini hanya tampil di perangkat Anda. <button type="submit" class="link">Bukan saya</button>
            </form>
        @endif
    </div>

    <div class="hidden" data-hero-apotek></div>

    {{-- Bar langkah (§6.4) --}}
    <div class="order-2 relative lg:absolute inset-x-0 bottom-0 px-4 sm:px-6 pt-3 lg:pt-0 pb-1 lg:pb-5 {{ $isPharmacy ? 'hidden' : '' }}" data-hero-bar>
        <div class="max-w-7xl mx-auto flex items-end gap-3">
            <ol class="flex-1 grid grid-flow-col auto-cols-[minmax(5.5rem,1fr)] gap-3 overflow-x-auto pb-1" aria-label="Langkah alur pelayanan" data-bar-langkah></ol>
            <button type="button" class="btn btn-ghost btn-sm btn-circle" data-jeda aria-label="Jeda tur"></button>
            <button type="button" class="btn btn-ghost btn-sm hidden sm:inline-flex" data-lewati>Lewati
                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
        </div>
    </div>
</section>

{{-- 3. Antrean hari ini --}}
<section id="antrean" class="bg-base-200 border-y border-base-300 scroll-mt-20" data-setelah-hero>
    <div class="max-w-6xl mx-auto px-4 sm:px-6 py-10 sm:py-14">
        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
            <div>
                <h2 class="text-[1.75rem] sm:text-3xl font-extrabold tracking-tight">Antrean hari ini</h2>
                <p class="text-sm sm:text-base text-base-content/70 mt-1">Pantau antrean dari rumah, datang saat giliran sudah dekat.</p>
            </div>
            <div class="flex items-center justify-between gap-3">
                <span class="inline-flex items-center gap-2 rounded-full bg-base-100 px-3 py-1.5 text-xs font-bold text-success"><span class="size-2 rounded-full bg-success denyut" aria-hidden="true"></span> Diperbarui otomatis</span>
                <a href="#cari-saya" class="btn btn-sm rounded-full btn-primary" data-cek-tiket><x-icon name="search" class="size-4" /> Cek booking</a>
            </div>
        </div>
        {{-- Di ponsel tombol berbagi lebar sama rata dengan nama pendek. --}}
        <div class="grid grid-flow-col auto-cols-fr gap-1.5 sm:flex sm:gap-2 mt-5" role="group" aria-label="Pilih klinik antrean">
            <button type="button" class="btn btn-sm h-10 rounded-full px-3 sm:px-4 aria-[pressed=false]:bg-base-100" data-filter-antrean=""><span class="sm:hidden">Semua</span><span class="hidden sm:inline">Semua klinik</span></button>
            @foreach($klinik as $c)<button type="button" class="btn btn-sm h-10 rounded-full px-3 sm:px-4 aria-[pressed=false]:bg-base-100" data-filter-antrean="{{ $c['kode'] }}"><span class="sm:hidden">{{ \Illuminate\Support\Str::afterLast($c['nama'], ' ') }}</span><span class="hidden sm:inline">{{ $c['nama'] }}</span></button>@endforeach
        </div>
        <div class="flex flex-wrap justify-center items-start gap-4 sm:gap-5 mt-5" aria-live="polite">
            @forelse($klinik as $c)
                <article class="w-full md:w-[calc(50%-0.625rem)] overflow-hidden bg-base-100 border border-base-300 rounded-3xl shadow-lg shadow-black/5" data-kartu-antrean="{{ $c['kode'] }}">
                    <div class="flex items-center justify-between gap-3 bg-gradient-to-br from-brand-700 to-brand-900 text-white p-4 sm:p-5">
                        <div class="min-w-0">
                            <h3 class="font-extrabold leading-tight sm:text-lg">{{ $c['nama'] }}</h3>
                            <p class="text-xs text-white/75 mt-1">{{ $c['layanan'] }}</p>
                        </div>
                        <p class="shrink-0 min-w-20 rounded-2xl bg-white/15 px-3 py-2 text-center">
                            <b class="block text-2xl leading-none tabular-nums" data-total-menunggu>-</b>
                            <span class="text-[11px] font-semibold text-white/85">menunggu</span>
                        </p>
                    </div>
                    <div class="p-2 sm:p-3" data-isi-antrean></div>
                </article>
            @empty
                <p class="text-base-content/70">Belum ada klinik aktif.</p>
            @endforelse
        </div>
    </div>
</section>

{{-- 5. Dokter kami --}}
<section id="dokter" class="bg-base-100 border-y border-base-300 scroll-mt-20">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 py-12 sm:py-16">
        <div class="text-center">
            <h2 class="text-[1.75rem] sm:text-3xl font-extrabold tracking-tight">Dokter kami</h2>
            <p class="text-base-content/70 mt-1.5">Lihat jadwal praktik, lalu klik nama untuk membuat janji.</p>
        </div>
        @php
            $urutan = ['Dokter Umum' => 0, 'Dokter Gigi' => 1, 'Kebidanan' => 2];
            $kelompok = $dokter->groupBy('kelompok')->sortBy(fn ($baris, $judul) => $urutan[$judul] ?? 3);
        @endphp
        @forelse($kelompok as $judul => $baris)
            <div class="mt-8 sm:mt-10 muncul">
                <h3 class="flex items-center gap-3 text-xl sm:text-2xl font-extrabold tracking-tight">
                    <span class="grid place-items-center size-11 rounded-2xl bg-brand-50 text-primary" aria-hidden="true"><x-icon :name="match (true) {
                        str_contains($judul, 'Gigi') => 'tooth',
                        $judul === 'Kebidanan' => 'heart',
                        str_contains($judul, 'Anak') => 'baby',
                        str_contains($judul, 'Dalam') => 'activity',
                        default => 'stethoscope',
                    }" class="size-5" /></span>
                    {{ $judul }}
                </h3>
                <p class="mt-2 text-xs text-base-content/60 lg:hidden">Geser tabel ke samping untuk melihat hari lain.</p>
                <div class="mt-3 overflow-x-auto rounded-3xl border border-base-300 shadow-sm">
                    <table class="w-full min-w-[58rem] text-sm">
                        <thead class="bg-brand-700 text-white">
                            <tr>
                                <th scope="col" class="sticky left-0 z-10 bg-brand-700 px-4 py-4 text-left font-bold">Nama</th>
                                @foreach(\App\Models\Dokter::HARI as $hari)<th scope="col" class="px-2 py-4 text-center font-bold">{{ $hari }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($baris as $d)
                                <tr class="group border-t border-base-300 even:bg-base-200">
                                    <th scope="row" class="sticky left-0 z-10 bg-base-100 group-even:bg-base-200 px-4 py-4 text-left font-bold">
                                        <a href="{{ route('booking.form', $d['kode']) }}?poli_id={{ $d['poli_id'] }}" class="link link-hover">{{ $d['name'] }}</a>
                                        @if($klinik->count() > 1)<span class="block text-xs font-normal text-base-content/60">{{ $d['klinik'] }}</span>@endif
                                    </th>
                                    @if(array_filter($d['jadwal']))
                                        @foreach($d['jadwal'] as $isi)<td class="px-2 py-4 text-center text-base-content/80">{{ $isi ?: '—' }}</td>@endforeach
                                    @else
                                        <td colspan="{{ count($d['jadwal']) }}" class="px-2 py-4 text-center text-base-content/60">{{ $d['jam'] ? 'Jam praktik '.$d['jam'].' (jadwal per hari belum diisi)' : 'Jadwal belum diisi' }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <p class="mt-6 text-center text-base-content/70">Belum ada dokter terdaftar.</p>
        @endforelse
    </div>
</section>

{{-- 6. Berobat jadi lebih mudah --}}
<section class="max-w-6xl mx-auto px-4 sm:px-6 py-10 sm:py-16">
    <div class="relative overflow-hidden rounded-[2rem] bg-gradient-to-br from-brand-700 to-brand-900 px-4 pt-8 pb-4 sm:px-8 sm:pt-12 sm:pb-8 shadow-xl shadow-brand-900/20 muncul">
        <span class="pointer-events-none absolute -top-24 -right-16 size-64 rounded-full bg-white/5" aria-hidden="true"></span>
        <span class="pointer-events-none absolute -bottom-28 -left-20 size-72 rounded-full bg-white/5" aria-hidden="true"></span>
        <div class="relative text-center text-white">
            <h2 class="text-[1.5rem] sm:text-3xl font-extrabold tracking-tight text-balance">Berobat jadi lebih mudah</h2>
            <p class="text-sm sm:text-base text-white/80 mt-1.5">Dari booking sampai giliran dipanggil.</p>
        </div>
        <ul class="relative grid sm:grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4 mt-6 sm:mt-10">
            @foreach([
                ['home', 'Dekat dari rumah', 'Klinik Syafira siap melayani di dekat Anda.'],
                ['calendar', 'Janji temu online', 'Pilih poli, dokter, dan tanggal lewat Booking, tanpa membuat akun.'],
                ['clock', 'Antrean dari ponsel', 'Pantau nomor antrean dari rumah dan datang saat giliran dekat.'],
                ['shield', 'Umum, asuransi, dan BPJS', 'Booking online untuk pasien umum dan asuransi; peserta BPJS mendaftar lewat Mobile JKN.'],
            ] as [$ikon, $j, $t])
                <li class="flex items-start gap-3.5 lg:flex-col lg:items-center lg:text-center rounded-2xl bg-base-100 p-4 lg:p-6">
                    <span class="grid place-items-center size-11 lg:size-14 shrink-0 rounded-full bg-brand-50 text-primary ring-4 ring-brand-50/60"><x-icon :name="$ikon" class="size-5 lg:size-7" /></span>
                    <div>
                        <h3 class="font-extrabold leading-snug lg:mt-1">{{ $j }}</h3>
                        <p class="text-sm text-base-content/70 mt-1 lg:mt-2 leading-relaxed text-pretty">{{ $t }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="relative flex flex-col sm:flex-row justify-center gap-2.5 mt-5 sm:mt-8">
            <a href="{{ route('booking.pilih') }}" class="btn h-11 rounded-full px-6 bg-white border-white text-primary">Booking sekarang <x-icon name="chevron-right" class="size-4" /></a>
            <a href="#antrean" class="btn h-11 rounded-full px-6 bg-transparent border-white/40 text-white">Lihat antrean hari ini</a>
        </div>
    </div>
</section>

{{-- 7. Pertanyaan umum --}}
<section id="faq" class="bg-base-200 border-t border-base-300 scroll-mt-20">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 py-10 sm:py-16">
        <div class="sm:text-center">
            <h2 class="text-[1.75rem] sm:text-3xl font-extrabold tracking-tight">Pertanyaan umum</h2>
            <p class="text-sm sm:text-base text-base-content/70 mt-1">Ketuk pertanyaan untuk melihat jawabannya.</p>
        </div>
        @foreach([
            'Booking' => [
                ['Bagaimana cara booking kunjungan?', 'Booking bisa dilakukan sendiri dari ponsel:', [
                    'Buka halaman Booking, lalu pilih cabang.',
                    'Isi data pasien. Pilih "Pernah berobat" atau "Pasien baru".',
                    'Pilih tanggal, poli, dan dokter.',
                    'Pilih cara bayar, centang persetujuan, lalu tekan "Booking sekarang".',
                    'Simpan kode booking dan nomor antrean yang muncul.',
                ]],
                ['Apakah perlu membuat akun?', 'Tidak perlu akun maupun kata sandi. Cukup kode booking yang Anda terima setelah mengisi formulir.', []],
                ['Data apa saja yang perlu disiapkan?', 'Tergantung apakah pasien sudah pernah berobat:', [
                    'Pasien lama: No. RM atau NIK, tanggal lahir, dan nomor HP.',
                    'Pasien baru: NIK 16 digit, nama lengkap, jenis kelamin, tanggal lahir, dan nomor HP. Alamat boleh ditambahkan.',
                ]],
                ['Sampai kapan bisa booking di muka?', 'Pilih salah satu tanggal yang tersedia di formulir.', [
                    'Hari Minggu tidak tersedia.',
                    'Untuk hari ini, dokter yang jam praktiknya sudah berakhir tidak bisa dipilih.',
                    'Setiap dokter punya kuota harian. Bila tertulis "Penuh", pilih dokter atau tanggal lain.',
                ]],
            ],
            'Datang dan antrean' => [
                ['Apa yang dilakukan saat tiba di klinik?', 'Booking belum menjadi antrean aktif sebelum Anda check-in.', [
                    'Tunjukkan kode booking di loket pendaftaran.',
                    'Datang paling lambat 15 menit sebelum jam praktik dokter.',
                    'Booking yang tidak check-in pada hari kunjungan otomatis batal.',
                ]],
                ['Bagaimana mengetahui giliran saya?', 'Ada dua cara:', [
                    'Lihat "Antrean hari ini" untuk nomor yang sedang dilayani dan jumlah yang menunggu di tiap poli.',
                    'Buka "Cek booking", masukkan kode booking dan tanggal lahir untuk melihat nomor antrean Anda dan jumlah orang sebelum Anda.',
                ]],
                ['Bagaimana cara membatalkan booking?', 'Pembatalan bisa dilakukan selama Anda belum check-in:', [
                    'Buka "Cek booking" di cabang tempat Anda booking.',
                    'Masukkan kode booking dan tanggal lahir pasien.',
                    'Di halaman bukti booking, isi tanggal lahir sekali lagi lalu tekan "Batalkan".',
                ]],
            ],
            'Pembayaran dan data' => [
                ['Apakah menerima BPJS?', 'Booking online di halaman ini untuk pasien umum dan asuransi atau perusahaan. Peserta BPJS mendaftar lewat aplikasi Mobile JKN atau langsung di loket.', []],
                ['Apakah data saya tampil di halaman ini?', 'Nama pasien lain tidak pernah ditampilkan.', [
                    'Halaman publik hanya menampilkan nomor antrean dan ruangan.',
                    'Nama Anda hanya tampil di perangkat yang dipakai untuk booking.',
                    'Bila perangkat dipakai bersama, hapus lewat tautan "Bukan saya".',
                ]],
            ],
        ] as $kelompok => $daftar)
            <h3 class="mt-8 mb-3 text-xs font-extrabold uppercase tracking-widest text-primary">{{ $kelompok }}</h3>
            <div class="space-y-3">
                @foreach($daftar as [$q, $a, $butir])
                    <details class="group bg-base-100 border border-base-300 rounded-2xl shadow-sm open:shadow-lg open:shadow-black/5">
                        <summary class="flex items-center justify-between gap-3 p-4 sm:px-5 cursor-pointer list-none [&::-webkit-details-marker]:hidden font-bold text-sm sm:text-base">
                            {{ $q }}
                            <span class="grid place-items-center size-8 shrink-0 rounded-full bg-brand-50 text-primary transition-transform group-open:rotate-180"><x-icon name="chevron-down" class="size-4" /></span>
                        </summary>
                        <div class="px-4 sm:px-5 pb-4 text-sm leading-relaxed text-base-content/75">
                            <p>{{ $a }}</p>
                            @if($butir)
                                <ul class="mt-2.5 space-y-2">
                                    @foreach($butir as $teks)<li class="flex gap-2.5"><x-icon name="check" class="size-4 shrink-0 mt-0.5 text-primary" /><span>{{ $teks }}</span></li>@endforeach
                                </ul>
                            @endif
                        </div>
                    </details>
                @endforeach
            </div>
        @endforeach
        <p class="mt-8 text-center text-sm text-base-content/70">Masih ada pertanyaan? Hubungi klinik lewat nomor telepon di bagian bawah halaman.</p>
    </div>
</section>
@endsection
