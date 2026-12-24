<!DOCTYPE html>
<html lang="id" data-aset="{{ asset('') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="description" content="@yield('description', 'Klinik Syafira: lihat layanan, jadwal dokter, dan antrean, lalu booking kunjungan tanpa membuat akun.')">
    <title>@yield('title', 'Klinik Syafira')</title>
    <link rel="preload" as="image" href="{{ asset('3d/klinik-poster.jpg') }}" fetchpriority="high">
    @fonts
    @vite(['resources/css/landing.css', 'resources/js/landing/app.js'])
</head>
<body class="bg-base-200 text-base-content antialiased">
<a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 btn btn-sm btn-primary">Lewati ke isi</a>

@php $home = route('landing'); $onHome = request()->routeIs('landing'); $links = ['antrean' => 'Antrean', 'dokter' => 'Dokter', 'faq' => 'Bantuan']; @endphp
<header class="fixed top-3 inset-x-0 z-40 px-3 sm:px-6">
    <div class="max-w-6xl mx-auto h-16 pl-3 sm:pl-4 pr-2 sm:pr-3 bg-base-100/95 backdrop-blur border border-brand-100 rounded-2xl shadow-lg shadow-brand-900/10 flex items-center gap-4">
        @php $utama = \App\Models\Outlet::bawaan(); $namaPt = \App\Models\Organisasi::utama()->nama; @endphp
        <a href="{{ $home }}" class="flex items-center gap-2.5 min-w-0" aria-label="{{ $namaPt }}, ke beranda">
            @if($utama?->logoMelebar())
                <img src="{{ $utama->logoUrl() }}" alt="{{ $utama->nama }}" class="h-11 w-auto object-contain">
            @else
            {{-- Logo sama dengan logo web (components/logo.blade.php) --}}
            <span class="relative grid size-10 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-md shadow-brand-600/30" aria-hidden="true">
                <x-icon name="heart" class="size-5" />
                <span class="absolute -right-0.5 -top-0.5 size-2.5 rounded-full bg-amber-400 ring-2 ring-white"></span>
            </span>
            <span class="leading-tight min-w-0">
                <span class="block max-w-full truncate text-base font-extrabold tracking-tight text-primary sm:max-w-72" title="{{ $namaPt }}">{{ $namaPt }}</span>
                <span class="hidden sm:block text-[11px] font-medium text-base-content/55">Layanan klinik &amp; booking</span>
            </span>
            @endif
        </a>
        <nav class="hidden lg:flex gap-1 text-sm font-semibold mx-auto" aria-label="Navigasi utama">
            @foreach($links as $id => $label)<a href="{{ $onHome ? '' : $home }}#{{ $id }}" class="rounded-xl px-4 py-2 hover:bg-brand-50 hover:text-brand-700 transition-colors">{{ $label }}</a>@endforeach
        </nav>
        <div class="ml-auto lg:ml-0 flex shrink-0 items-center gap-1.5">
            <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="btn btn-primary hidden lg:inline-flex h-10 px-5 shadow-md shadow-brand-700/30">
                <x-icon name="user" class="size-4" /> {{ auth()->check() ? 'Dashboard' : 'Masuk' }}
            </a>
            <button type="button" class="btn btn-ghost btn-circle lg:hidden" data-menu-buka aria-controls="menu-hp" aria-expanded="false" aria-label="Buka menu">
                <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
        </div>
    </div>
</header>

<div id="menu-hp" class="fixed inset-0 z-50 hidden" data-menu-hp role="dialog" aria-modal="true" aria-label="Menu">
    <div class="absolute inset-0 bg-black/40" data-menu-tutup></div>
    <nav class="absolute right-0 top-0 h-full w-72 max-w-[85vw] bg-base-100 p-5 flex flex-col gap-1 shadow-xl">
        <button type="button" class="btn btn-ghost btn-sm self-end" data-menu-tutup aria-label="Tutup menu">✕</button>
        @foreach($links as $id => $label)<a href="{{ $onHome ? '' : $home }}#{{ $id }}" class="btn btn-ghost justify-start" data-menu-tutup>{{ $label }}</a>@endforeach
        <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="btn btn-outline btn-primary justify-start mt-3">
            <x-icon name="user" class="size-4" /> {{ auth()->check() ? 'Dashboard' : 'Masuk' }}
        </a>
    </nav>
</div>

<main id="isi">
    @yield('content')
</main>

<footer class="bg-neutral text-neutral-content">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 pt-10 sm:pt-14 pb-8 grid gap-8 lg:grid-cols-3">
        <div>
            <p class="text-xl font-extrabold text-secondary">{{ $namaPt ?? \App\Models\Organisasi::utama()->nama }}</p>
            <p class="text-sm text-neutral-content/75 mt-2 max-w-xs leading-relaxed">Booking kunjungan tanpa perlu membuat akun, dan pantau antrean dari rumah.</p>
            <nav class="flex flex-wrap gap-2 mt-5" aria-label="Tautan bawah">
                <a href="{{ route('booking.pilih') }}" class="rounded-full bg-secondary/20 border border-white/15 px-4 py-2 text-sm font-semibold hover:bg-white/10 transition-colors">Booking</a>
                @foreach($links as $id => $label)<a href="{{ $onHome ? '' : $home }}#{{ $id }}" class="rounded-full border border-white/15 px-4 py-2 text-sm font-semibold hover:bg-white/10 transition-colors">{{ $label }}</a>@endforeach
            </nav>
        </div>
        <div class="lg:col-span-2 grid gap-3 sm:gap-4 sm:grid-cols-2">
            @foreach($klinik ?? [] as $o)
                <div class="rounded-3xl border border-white/10 bg-white/5 p-5 text-sm">
                    <p class="font-extrabold text-base leading-snug">{{ $o['nama'] }}</p>
                    <ul class="mt-3 space-y-2.5 text-neutral-content/80">
                        @if($o['alamat'])<li class="flex gap-3"><x-icon name="home" class="size-4 shrink-0 mt-0.5 text-secondary" /><span>{{ $o['alamat'] }}</span></li>@endif
                        @if($o['telepon'])<li class="flex gap-3"><x-icon name="phone" class="size-4 shrink-0 mt-0.5 text-secondary" /><span>Telp. <a class="link link-hover font-semibold" href="tel:{{ preg_replace('/[^0-9+]/', '', $o['telepon']) }}">{{ $o['telepon'] }}</a></span></li>@endif
                        @if($o['jam'])<li class="flex gap-3"><x-icon name="clock" class="size-4 shrink-0 mt-0.5 text-secondary" /><span>{{ $o['jam'] }}</span></li>@endif
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
    <div class="border-t border-white/10">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 pt-5 pb-20 sm:pb-5 sm:pr-20 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-neutral-content/60">
            <p>© {{ now()->year }} {{ \App\Models\Organisasi::utama()->nama }}</p>
            <a href="{{ route('login') }}" class="link link-hover">Masuk</a>
        </div>
    </div>
</footer>

<button type="button" data-ke-atas class="fixed bottom-5 right-5 z-30 btn btn-circle btn-primary shadow-lg hidden" aria-label="Kembali ke atas">
    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg>
</button>
</body>
</html>
