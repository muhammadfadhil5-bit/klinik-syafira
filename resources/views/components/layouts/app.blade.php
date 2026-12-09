<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} · SIKLINIK</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-700 antialiased" x-data="{ nav: false }">
@php
    $u = auth()->user();
    $menu = [
        ['Utama', [
            ['Dashboard', 'dashboard', 'home', 'dashboard', true],
        ]],
        ['Pelayanan', [
            ['Pendaftaran', 'pendaftaran.index', 'user-plus', 'pendaftaran*', $u->hasRole('pendaftaran')],
            ['Antrean', 'antrean.index', 'ticket', 'antrean*', $u->hasRole('pendaftaran', 'perawat', 'dokter')],
            ['Pemeriksaan', 'pemeriksaan.index', 'stethoscope', 'pemeriksaan*', $u->hasRole('perawat', 'dokter')],
            ['Data Pasien', 'pasien.index', 'users', 'pasien*', $u->hasRole('pendaftaran', 'perawat', 'dokter')],
            ['Rekam Medis', 'rekam-medis.index', 'file', 'rekam-medis*', $u->hasRole('perawat', 'dokter')],
            ['Rujukan', 'rujukan.index', 'building', 'rujukan*', $u->hasRole('pendaftaran', 'perawat', 'dokter')],
            ['Rawat Inap', 'rawat-inap.index', 'layers', 'rawat-inap*', \App\Models\Outlet::aktif()->rawat_inap && $u->hasRole('pendaftaran', 'perawat', 'dokter', 'kasir', 'apoteker')],
        ]],
        ['Farmasi & Keuangan', [
            ['Resep Masuk', 'farmasi.index', 'pill', 'farmasi*', $u->hasRole('apoteker')],
            ['Stok Obat', 'obat.index', 'box', 'obat*', $u->hasRole('apoteker', 'inventory')],
            ['Kasir', 'kasir.index', 'wallet', 'kasir*', $u->hasRole('kasir')],
            ['Bridging BPJS', 'bpjs.index', 'shield', 'bpjs*', $u->hasRole('pendaftaran', 'perawat', 'dokter', 'kasir')],
            ['SATUSEHAT', 'satusehat.index', 'layers', 'satusehat*', $u->hasRole('perawat', 'dokter')],
        ]],
        ['ERP Klinik', [
            ['Dashboard Eksekutif', 'erp.dashboard', 'activity', 'erp', $u->hasRole('manajer', 'keuangan')],
            ['Inventory & Gudang', [
                ['Ringkasan Inventory', 'erp.inventory.index', 'erp/inventory', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
                ['Stok Opname', 'erp.inventory.opname.index', 'erp/inventory/opname*', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
                ['Transfer Antar-Outlet', 'erp.inventory.transfer.index', 'erp/inventory/transfer*', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
            ], 'box'],
            ['Purchasing', [
                ['Permintaan Beli (PR)', 'erp.pr.index', 'erp/pr*', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
                ['Pembelian (PO)', 'erp.pembelian.index', 'erp/pembelian*', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
                ['Retur Pembelian', 'erp.retur.index', 'erp/retur*', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
                ['Hutang Supplier', 'erp.hutang', 'erp/hutang*', $u->hasRole('keuangan', 'manajer', 'purchasing')],
                ['Daftar Supplier', 'erp.supplier.index', 'erp/supplier*', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
            ], 'clipboard'],
            ['Rantai Pasok', [
                ['Analitik Rantai Pasok', 'erp.scm.index', 'erp/rantai-pasok*', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
            ], 'refresh'],
            ['Keuangan & Akuntansi', [
                ['Piutang Penjamin', 'erp.piutang.index', 'erp/piutang*', $u->hasRole('keuangan', 'manajer')],
                ['Jurnal Umum', 'erp.keuangan.jurnal', 'erp/keuangan/jurnal*', $u->hasRole('keuangan', 'manajer')],
                ['Buku Besar', 'erp.keuangan.buku-besar', 'erp/keuangan/buku-besar*', $u->hasRole('keuangan', 'manajer')],
                ['Laba Rugi', 'erp.keuangan.laba-rugi', 'erp/keuangan/laba-rugi*', $u->hasRole('keuangan', 'manajer')],
                ['Neraca', 'erp.keuangan.neraca', 'erp/keuangan/neraca*', $u->hasRole('keuangan', 'manajer')],
                ['Arus Kas', 'erp.keuangan.arus-kas', 'erp/keuangan/arus-kas*', $u->hasRole('keuangan', 'manajer')],
            ], 'wallet'],
            ['SDM & Penggajian', [
                ['Pegawai', 'erp.sdm.pegawai', 'erp/sdm/pegawai*', $u->hasRole('keuangan')],
                ['Jasa Medis', 'erp.sdm.jasa-medis', 'erp/sdm/jasa-medis*', $u->hasRole('keuangan', 'manajer')],
                ['Penggajian', 'erp.sdm.penggajian', 'erp/sdm/penggajian*', $u->hasRole('keuangan')],
            ], 'users'],
            ['Umum & Aset', [
                ['Aset & Penyusutan', 'erp.aset.index', 'erp/aset*', $u->hasRole('keuangan', 'manajer')],
            ], 'building'],
        ]],
        ['Laporan', [
            ['Kunjungan', 'laporan.kunjungan', 'chart', 'laporan/kunjungan*', $u->hasRole('kasir', 'dokter', 'manajer', 'keuangan')],
            ['Pendapatan', 'laporan.pendapatan', 'bar', 'laporan/pendapatan*', $u->hasRole('kasir', 'dokter', 'manajer', 'keuangan')],
            ['10 Besar Penyakit', 'laporan.penyakit', 'activity', 'laporan/penyakit*', $u->hasRole('kasir', 'dokter', 'manajer', 'keuangan')],
            ['Pemakaian Obat', 'laporan.obat', 'file', 'laporan/obat*', $u->hasRole('kasir', 'dokter', 'manajer', 'keuangan')],
        ]],
    ];
    $masters = [['poli', 'Poli', 'building'], ['dokter', 'Dokter', 'stethoscope'], ['tindakan', 'Tindakan & Tarif', 'syringe'], ['penjamin', 'Penjamin', 'shield'], ['icd10', 'ICD-10', 'book'], ['vaksin', 'Vaksin', 'syringe'], ['supplier', 'Supplier', 'box'], ['akun', 'Bagan Akun (COA)', 'book']];
@endphp

{{-- Sidebar --}}
<div x-show="nav" x-transition.opacity class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden" @click="nav=false" x-cloak></div>
<aside :class="nav ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
       class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-slate-200/80 bg-white transition-transform no-print">
    <div class="flex h-16 items-center px-5"><a href="{{ route('dashboard') }}"><x-logo /></a></div>
    <nav class="flex-1 overflow-y-auto px-3 pb-6">
        @foreach($menu as [$group, $items])
            @php
                $visible = collect($items)->map(function (array $item): ?array {
                    if (is_array($item[1])) {
                        $children = collect($item[1])->filter(fn (array $sub): bool => (bool) $sub[3])->values();
                        if ($children->isEmpty()) {
                            return null;
                        }

                        return [$item[0], $children, $item[2]];
                    }

                    return $item[4] ? $item : null;
                })->filter()->values();
            @endphp
            @if($visible->isNotEmpty())
                <div class="nav-group">{{ $group }}</div>
                @foreach($visible as $entry)
                    @if($entry[1] instanceof \Illuminate\Support\Collection)
                        @php
                            [$deptLabel, $children, $deptIcon] = $entry;
                            $deptActive = $children->contains(fn (array $sub): bool => request()->is($sub[2]));
                            $deptOpen = $deptActive || $visible->count() === 1;
                        @endphp
                        <div x-data="{ open: {{ $deptOpen ? 'true' : 'false' }} }">
                            <button type="button" @click="open=!open" @class(['nav-link w-full', 'font-semibold text-brand-700' => $deptActive])>
                                <x-icon :name="$deptIcon" class="size-[18px] shrink-0" />
                                <span class="truncate text-left">{{ $deptLabel }}</span>
                                <x-icon name="chevron-down" class="ml-auto size-4 shrink-0 transition" ::class="open && 'rotate-180'" />
                            </button>
                            <div x-show="open" x-transition @if(! $deptOpen) x-cloak @endif class="ml-5 mt-1 space-y-0.5 border-l border-slate-200 pl-3">
                                @foreach($children as [$subLabel, $subRoute, $subPattern])
                                    <a href="{{ route($subRoute) }}" @class(['nav-link py-1.5 text-[13px]', 'active' => request()->is($subPattern)])>{{ $subLabel }}</a>
                                @endforeach
                            </div>
                        </div>
                    @else
                        @php [$label, $route, $icon, $pattern] = $entry; @endphp
                        <a href="{{ route($route) }}" @class(['nav-link', 'active' => request()->is($pattern)])>
                            <x-icon :name="$icon" class="size-[18px] shrink-0" /> {{ $label }}
                        </a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if($u->hasRole('admin'))
            <div class="nav-group">Administrasi</div>
            <div x-data="{ open: {{ request()->is('master*') ? 'true' : 'false' }} }">
                <button type="button" @click="open=!open" @class(['nav-link w-full', 'text-slate-900' => request()->is('master*')])>
                    <x-icon name="database" class="size-[18px]" /> Data Master
                    <x-icon name="chevron-down" class="ml-auto size-4 transition" ::class="open && 'rotate-180'" />
                </button>
                <div x-show="open" x-transition class="ml-5 mt-1 space-y-0.5 border-l border-slate-200 pl-3">
                    @foreach($masters as [$e, $l])
                        <a href="{{ route('master.index', $e) }}" @class(['nav-link py-1.5 text-[13px]', 'active' => request()->is("master/$e")])>{{ $l }}</a>
                    @endforeach
                </div>
            </div>
            <a href="{{ route('pengguna.index') }}" @class(['nav-link', 'active' => request()->is('pengguna*')])><x-icon name="key" class="size-[18px]" /> Pengguna</a>
            <a href="{{ route('organisasi') }}" @class(['nav-link', 'active' => request()->is('organisasi')])><x-icon name="building" class="size-[18px]" /> Organisasi</a>
            <a href="{{ route('outlet.index') }}" @class(['nav-link', 'active' => request()->is('outlet') || request()->is('outlet/create')])><x-icon name="layers" class="size-[18px]" /> Outlet</a>
            <a href="{{ route('pengaturan') }}" @class(['nav-link', 'active' => request()->is('outlet/*/edit')])><x-icon name="settings" class="size-[18px]" /> Setelan Outlet</a>
        @endif
    </nav>
    <div class="m-3 rounded-2xl bg-gradient-to-br from-brand-600 to-brand-800 p-4 text-white">
        <div class="flex items-center gap-2 text-sm font-bold"><x-icon name="monitor" class="size-4" /> Layar Antrean</div>
        <p class="mt-1 text-xs text-brand-100">Tampilkan di TV ruang tunggu.</p>
        <a href="{{ route('antrean.layar') }}" target="_blank" class="mt-3 inline-flex rounded-lg bg-white/15 px-3 py-1.5 text-xs font-semibold hover:bg-white/25">Buka layar ↗</a>
    </div>
</aside>

<div class="lg:pl-64">
    {{-- Topbar --}}
    <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200/80 bg-white/85 px-4 backdrop-blur sm:px-6 no-print">
        <button class="btn-ghost -ml-1 rounded-lg p-2 lg:hidden" @click="nav=true"><x-icon name="menu" /></button>
        <div class="hidden items-center gap-2 text-sm text-slate-500 sm:flex">
            <x-icon name="calendar" class="size-4" /> {{ now()->translatedFormat('l, d F Y') }}
        </div>
        @php $oa = \App\Models\Outlet::aktif(); $pilihan = $outletPilihan ?? collect([$oa]); @endphp
        <div class="relative" x-data="{ o: false }">
            <button type="button" @click="o=!o" @click.outside="o=false" @disabled($pilihan->count() < 2)
                    class="flex items-center gap-2 rounded-xl bg-brand-50 py-1 pl-1 pr-2.5 text-left ring-1 ring-brand-100 enabled:hover:bg-brand-100" title="Outlet yang sedang dibuka">
                <span class="grid size-7 place-items-center rounded-lg bg-white font-mono text-sm font-black text-brand-700 ring-1 ring-brand-200">{{ $oa->kode }}</span>
                <span class="hidden max-w-[180px] truncate text-xs font-semibold text-brand-800 md:block">Outlet {{ $oa->kode }} · {{ $oa->nama }}</span>
                <span class="text-xs font-semibold text-brand-800 md:hidden">Outlet {{ $oa->kode }}</span>
                @if($pilihan->count() > 1)<x-icon name="chevron-down" class="size-3.5 text-brand-600" />@endif
            </button>
            @if($pilihan->count() > 1)
                <div x-show="o" x-transition x-cloak class="absolute left-0 top-11 z-30 w-72 rounded-xl bg-white p-1.5 shadow-lg ring-1 ring-slate-200">
                    <div class="px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Pindah outlet</div>
                    @foreach($pilihan as $p)
                        <form method="POST" action="{{ route('outlet.pilih') }}">@csrf<input type="hidden" name="outlet_id" value="{{ $p->id }}">
                            <button @class(['nav-link w-full', 'active' => $p->id === $oa->id])>
                                <span class="grid size-7 place-items-center rounded-lg bg-slate-100 font-mono text-xs font-black">{{ $p->kode }}</span>
                                <span class="min-w-0 flex-1 truncate text-left">{{ $p->nama }}</span>
                                @if($p->id === $oa->id)<x-icon name="check" class="size-4" />@endif
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="ml-auto flex items-center gap-2" x-data="{ open: false }">
            <button @click="open=!open" @click.outside="open=false" class="flex items-center gap-3 rounded-xl py-1.5 pl-1.5 pr-3 hover:bg-slate-100">
                <span class="grid size-9 place-items-center rounded-xl bg-brand-100 text-sm font-bold text-brand-700">{{ $u->initials() }}</span>
                <span class="hidden text-left leading-tight sm:block">
                    <span class="block text-sm font-semibold text-slate-800">{{ $u->name }}</span>
                    <span class="block text-xs text-slate-500">{{ $u->roleLabel() }}</span>
                </span>
                <x-icon name="chevron-down" class="size-4 text-slate-400" />
            </button>
            <div x-show="open" x-transition x-cloak class="absolute right-4 top-14 w-52 rounded-xl bg-white p-1.5 shadow-lg ring-1 ring-slate-200 sm:right-6">
                <a href="{{ route('profil') }}" class="nav-link"><x-icon name="user" class="size-4" /> Profil Saya</a>
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="nav-link w-full text-rose-600 hover:bg-rose-50 hover:text-rose-700"><x-icon name="logout" class="size-4" /> Keluar</button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-[1400px] p-4 sm:p-6 lg:p-8">
        @foreach(['success' => ['bg-emerald-50 text-emerald-800 ring-emerald-200', 'check'], 'error' => ['bg-rose-50 text-rose-800 ring-rose-200', 'alert'], 'warning' => ['bg-amber-50 text-amber-900 ring-amber-200', 'alert']] as $type => [$cls, $icon])
            @if(session($type))
                <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 6000)" x-transition
                     class="mb-5 flex items-start gap-3 rounded-xl px-4 py-3 text-sm ring-1 {{ $cls }} no-print">
                    <x-icon :name="$icon" class="mt-0.5 size-4 shrink-0" />
                    <div class="flex-1">{{ session($type) }}</div>
                    <button @click="show=false" class="opacity-60 hover:opacity-100"><x-icon name="x" class="size-4" /></button>
                </div>
            @endif
        @endforeach
        @if($errors->any() && ! ($hideErrors ?? false))
            <div class="mb-5 flex items-start gap-3 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200 no-print">
                <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                <div>Periksa kembali isian: <ul class="mt-1 list-disc pl-4">@foreach(array_slice($errors->all(), 0, 5) as $e)<li>{{ $e }}</li>@endforeach</ul></div>
            </div>
        @endif
        @if(session('print_tiket'))
            <script>window.addEventListener('load', () => window.open(@js(session('print_tiket')), 'tiket', 'width=380,height=560'));</script>
        @endif

        {{ $slot }}
    </main>
</div>
@stack('scripts')
</body>
</html>
