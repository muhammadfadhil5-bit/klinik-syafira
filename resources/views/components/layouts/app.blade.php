<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="broadcast-auth" content="{{ url('broadcasting/auth') }}">
    @if(config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'))
        <meta name="reverb" content="{{ json_encode(['key' => config('broadcasting.connections.reverb.key')] + config('broadcasting.connections.reverb.client')) }}">
    @endif
    <title>{{ $title ?? 'Dashboard' }} · SIKLINIK</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-700 antialiased" x-data="{ nav: false }">
@php
    $u = auth()->user();
    $oa = \App\Models\Outlet::aktif();
    // Mode Pusat: hanya menu manajemen (lintas outlet). Mode outlet: menu operasional mengikuti layanan & modul outlet aktif.
    $pusat = $modePusat ?? false;
    $op = ! $pusat;
    $menu = [
        ['Utama', [
            $pusat
                ? ['Dashboard Pusat', ['erp.dashboard', ['outlet' => 'semua']], 'home', 'erp', true]
                : ['Dashboard', 'dashboard', 'home', 'dashboard', true],
        ]],
        ['Rawat Jalan', [
            ['Kepesertaan', 'pasien.index', 'users', 'pasien*', $op && $u->hasRole('pendaftaran', 'perawat', 'bidan', 'dokter', 'fisioterapis')],
            ['Pendaftaran', 'pendaftaran.index', 'user-plus', 'pendaftaran*', $op && ! $oa->isApotek() && $u->hasRole('pendaftaran')],
            ['Jadwal Dokter', 'jadwal-dokter.index', 'calendar', 'jadwal-dokter*', $op && ! $oa->isApotek() && $u->hasRole('pendaftaran')],
            ['Antrean', 'antrean.index', 'ticket', 'antrean*', $op && ! $oa->isApotek() && $u->hasRole('pendaftaran', 'perawat', 'dokter')],
            ['Pemeriksaan', 'pemeriksaan.index', 'stethoscope', 'pemeriksaan*', $op && ! $oa->isApotek() && $u->hasRole('perawat', 'bidan', 'dokter')],
        ]],
        ['Gawat Darurat & Rawat Inap', [
            ['IGD', 'igd.index', 'alert', 'igd*', $op && $oa->punyaLayanan('igd') && $u->hasRole('pendaftaran', 'perawat', 'dokter')],
            ['Persalinan', 'persalinan.index', 'heart', 'persalinan*', $op && $oa->punyaLayanan('persalinan') && $u->hasRole('pendaftaran', 'bidan', 'perawat', 'dokter')],
            ['Rawat Inap', 'rawat-inap.index', 'layers', 'rawat-inap*', $op && $oa->rawat_inap && $u->hasRole('pendaftaran', 'perawat', 'bidan', 'dokter', 'kasir', 'apoteker')],
        ]],
        ['Penunjang Medis', [
            ['Laboratorium', ['penunjang.index', 'lab'], 'activity', 'penunjang/lab*', $op && $oa->punyaLayanan('laboratorium') && $u->hasRole('perawat', 'dokter', 'analis')],
            ['Radiologi', ['penunjang.index', 'rad'], 'monitor', 'penunjang/rad*', $op && $oa->punyaLayanan('radiologi') && $u->hasRole('perawat', 'dokter', 'radiografer')],
            ['Fisioterapi', 'fisioterapi.index', 'activity', 'fisioterapi*', $op && $oa->punyaLayanan('fisioterapi') && $u->hasRole('fisioterapis', 'dokter', 'perawat')],
            ['Medical Check-up', 'mcu.index', 'clipboard', 'mcu*', $op && $oa->punyaLayanan('mcu') && $u->hasRole('pendaftaran', 'perawat', 'dokter')],
            ['Ambulans', 'ambulans.index', 'refresh', 'ambulans*', $op && $oa->punyaLayanan('ambulans') && $u->hasRole('pendaftaran', 'perawat', 'dokter')],
        ]],
        ['Data Pasien & Rekam Medis', [
            ['Rekam Medis', 'rekam-medis.index', 'file', 'rekam-medis*', $op && $u->hasRole('perawat', 'bidan', 'dokter', 'fisioterapis')],
            ['Rujukan', 'rujukan.index', 'building', 'rujukan*', $op && $u->hasRole('pendaftaran', 'perawat', 'bidan', 'dokter')],
        ]],
        ['Farmasi', [
            ['Kasir Apotek (POS)', 'pos.index', 'wallet', 'pos', $op && $oa->punyaLayanan('pos') && $u->hasRole('kasir', 'apoteker')],
            ['Riwayat Penjualan', 'pos.riwayat', 'clipboard', 'pos/riwayat*', $op && $oa->punyaLayanan('pos') && $u->hasRole('kasir', 'apoteker')],
            ['Resep Masuk', 'farmasi.index', 'pill', 'farmasi*', $op && $oa->punyaLayanan('farmasi') && $u->hasRole('apoteker')],
            ['Stok Obat', 'obat.index', 'box', 'obat*', $op && $u->hasRole('apoteker', 'inventory')],
        ]],
        ['Kasir & Pembayaran', [
            ['Kasir', 'kasir.index', 'wallet', 'kasir*', $op && $u->hasRole('kasir')],
        ]],
        ['Integrasi', [
            ['Bridging BPJS', 'bpjs.index', 'shield', 'bpjs*', $op && $oa->modul('bpjs') && $u->hasRole('pendaftaran', 'perawat', 'dokter', 'kasir')],
            ['SATUSEHAT', 'satusehat.index', 'layers', 'satusehat*', $op && $oa->modul('satusehat') && $u->hasRole('perawat', 'dokter')],
        ]],
        ['ERP Klinik', [
            ['Dashboard Eksekutif', 'erp.dashboard', 'activity', 'erp', $op && $u->hasRole('manajer', 'keuangan')],
            ['Inventory & Gudang', [
                ['Ringkasan Inventory', 'erp.inventory.index', 'erp/inventory', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
                ['Stok Opname', 'erp.inventory.opname.index', 'erp/inventory/opname*', $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
                ['Transfer Antar-Outlet', 'erp.inventory.transfer.index', 'erp/inventory/transfer*', \App\Models\Outlet::active()->count() > 1 && $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
                ['Pesanan ke Apotek', 'erp.pesanan.index', 'erp/pesanan*', \App\Models\Outlet::active()->where('jenis_klinik', 'apotek')->exists() && $u->hasRole('inventory', 'purchasing', 'apoteker', 'keuangan', 'manajer')],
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
        ['Audit Owner', [
            ['Ringkasan Audit', 'audit.index', 'shield', 'audit', $u->hasRole('auditor')],
            ['Pengecualian Transaksi', 'audit.pengecualian', 'alert', 'audit/pengecualian*', $u->hasRole('auditor')],
            ['Kepatuhan Rekam Medis', 'audit.kepatuhan', 'clipboard', 'audit/kepatuhan*', $u->hasRole('auditor')],
            ['Log Aktivitas', 'audit.aktivitas', 'activity', 'audit/aktivitas*', $u->hasRole('auditor')],
            ['Status Sinkron', 'sinkron.index', 'refresh', 'sinkron*', $u->hasRole('auditor')],
        ]],
        ['Laporan', [
            ['Kunjungan', 'laporan.kunjungan', 'chart', 'laporan/kunjungan*', $op && $u->hasRole('kasir', 'dokter', 'manajer', 'keuangan')],
            ['Pendapatan', 'laporan.pendapatan', 'bar', 'laporan/pendapatan*', $op && $u->hasRole('kasir', 'dokter', 'manajer', 'keuangan')],
            ['10 Besar Penyakit', 'laporan.penyakit', 'activity', 'laporan/penyakit*', $op && $u->hasRole('kasir', 'dokter', 'manajer', 'keuangan')],
            ['Pemakaian Obat', 'laporan.obat', 'file', 'laporan/obat*', $op && $u->hasRole('kasir', 'dokter', 'manajer', 'keuangan')],
        ]],
    ];
    // Poli, dokter & armada ambulans milik outlet → disembunyikan di mode Pusat; master lain berlaku untuk semua outlet.
    $masters = array_values(array_filter([
        $op ? ['poli', 'Poli', 'building'] : null,
        $op ? ['dokter', 'Dokter', 'stethoscope'] : null,
        ['tindakan', 'Tindakan & Tarif', 'syringe'], ['penjamin', 'Penjamin', 'shield'], ['kelompok-tarif', 'Kelompok Tarif', 'layers'], ['icd10', 'ICD-10', 'book'],
        $pusat || $oa->punyaLayanan('imunisasi') ? ['vaksin', 'Vaksin', 'syringe'] : null,
        $op && $oa->punyaLayanan('ambulans') ? ['ambulans', 'Armada Ambulans', 'refresh'] : null,
        ['supplier', 'Supplier', 'box'], ['akun', 'Bagan Akun (COA)', 'book'],
    ]));
    if ($u->isAdminOutlet()) {
        $masters = array_values(array_filter($masters, fn (array $m): bool => in_array($m[0], \App\Http\Controllers\MasterController::ENTITAS_OUTLET, true)));
    }
@endphp

{{-- Sidebar --}}
<div x-show="nav" x-transition.opacity class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden" @click="nav=false" x-cloak></div>
<aside :class="nav ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
       class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-slate-200/80 bg-white transition-transform no-print">
    <div class="flex h-16 items-center px-5"><a href="{{ route('dashboard') }}" class="min-w-0"><x-logo mode="sidebar" :pusat="$modePusat ?? false" /></a></div>
    <nav class="flex-1 overflow-y-auto px-3 pb-6">
        @foreach($menu as [$group, $items])
            @php
                $visible = collect($items)->map(function (array $item): ?array {
                    if (is_array($item[1]) && is_array($item[1][0] ?? null)) {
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
                                    <a href="{{ is_array($subRoute) ? route(...$subRoute) : route($subRoute) }}" @class(['nav-link py-1.5 text-[13px]', 'active' => request()->is($subPattern)])>{{ $subLabel }}</a>
                                @endforeach
                            </div>
                        </div>
                    @else
                        @php [$label, $route, $icon, $pattern] = $entry; @endphp
                        <a href="{{ is_array($route) ? route(...$route) : route($route) }}" @class(['nav-link', 'active' => request()->is($pattern)])>
                            <x-icon :name="$icon" class="size-[18px] shrink-0" /> {{ $label }}
                        </a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if($op && $u->hasRole('admin_outlet', 'kwitansi'))
            <a href="{{ route('kwitansi.edit') }}" @class(['nav-link', 'active' => request()->is('pengaturan/kwitansi')])><x-icon name="printer" class="size-[18px]" /> Kwitansi</a>
        @endif

        @if($u->hasRole('admin_outlet') && ($u->hasRole('admin') || $op))
            <div class="nav-group">Administrasi</div>
            <div x-data="{ open: {{ request()->is('master*') ? 'true' : 'false' }} }">
                <button type="button" @click="open=!open" @class(['nav-link w-full', 'text-slate-900' => request()->is('master*')])>
                    <x-icon name="database" class="size-[18px]" /> Data Master
                    <x-icon name="chevron-down" class="ml-auto size-4 transition" ::class="open && 'rotate-180'" />
                </button>
                <div x-show="open" x-transition class="ml-5 mt-1 space-y-0.5 border-l border-slate-200 pl-3">
                    @foreach($masters as [$e, $l])
                        <a href="{{ route('master.index', $e) }}" @class(['nav-link py-1.5 text-[13px]', 'active' => request()->is("master/$e") || ($e === 'kelompok-tarif' && request()->is('kelompok-tarif/*')) || ($e === 'dokter' && request()->is('dokter/*/fee'))])>{{ $l }}</a>
                    @endforeach
                </div>
            </div>
            <a href="{{ route('pengguna.index') }}" @class(['nav-link', 'active' => request()->is('pengguna*')])><x-icon name="key" class="size-[18px]" /> Pengguna</a>
            @if($u->hasRole('admin'))
                <a href="{{ route('organisasi') }}" @class(['nav-link', 'active' => request()->is('organisasi')])><x-icon name="building" class="size-[18px]" /> Organisasi</a>
                <a href="{{ route('outlet.index') }}" @class(['nav-link', 'active' => request()->is('outlet') || request()->is('outlet/create')])><x-icon name="layers" class="size-[18px]" /> Outlet</a>
            @endif
            @if($op)
                <a href="{{ route('pengaturan') }}" @class(['nav-link', 'active' => request()->is('outlet/*/edit')])><x-icon name="settings" class="size-[18px]" /> Setelan Outlet</a>
            @endif
        @endif
    </nav>
    @if($op)
    <div class="m-3 rounded-2xl bg-gradient-to-br from-brand-600 to-brand-800 p-4 text-white">
        <div class="flex items-center gap-2 text-sm font-bold"><x-icon name="monitor" class="size-4" /> Layar Antrean</div>
        <p class="mt-1 text-xs text-brand-100">Tampilkan di TV ruang tunggu.</p>
        <a href="{{ route('antrean.layar') }}" target="_blank" class="mt-3 inline-flex rounded-lg bg-white/15 px-3 py-1.5 text-xs font-semibold hover:bg-white/25">Buka layar ↗</a>
    </div>
    @endif
</aside>

<div class="lg:pl-64">
    {{-- Topbar --}}
    <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200/80 bg-white/85 px-4 backdrop-blur sm:px-6 no-print">
        <button class="btn-ghost -ml-1 rounded-lg p-2 lg:hidden" @click="nav=true"><x-icon name="menu" /></button>
        <div class="hidden items-center gap-2 text-sm text-slate-500 sm:flex">
            <x-icon name="calendar" class="size-4" /> {{ now()->translatedFormat('l, d F Y') }}
        </div>
        @php $oa = \App\Models\Outlet::aktif(); $pilihan = $outletPilihan ?? collect([$oa]); $pusat = $modePusat ?? false; @endphp
        <div class="relative" x-data="{ o: false }">
            <button type="button" @click="o=!o" @click.outside="o=false" @disabled($pilihan->count() < 2)
                    class="flex items-center gap-2 rounded-xl bg-brand-50 py-1 pl-1 pr-2.5 text-left ring-1 ring-brand-100 enabled:hover:bg-brand-100"
                    title="{{ $pusat ? 'Tampilan Pusat (manajemen gabungan). Transaksi yang diinput tetap tercatat di Outlet '.$oa->kode.' — pilih outlet untuk bekerja di outlet lain.' : 'Outlet yang sedang dibuka' }}">
                @if($pusat)
                    <span class="grid size-7 place-items-center rounded-lg bg-brand-600 font-mono text-sm font-black text-white ring-1 ring-brand-700">P</span>
                    <span class="hidden max-w-[180px] truncate text-xs font-semibold text-brand-800 md:block">Pusat · Manajemen</span>
                    <span class="text-xs font-semibold text-brand-800 md:hidden">Pusat</span>
                @else
                    <span class="grid size-7 place-items-center rounded-lg bg-white font-mono text-sm font-black text-brand-700 ring-1 ring-brand-200">{{ $oa->kode }}</span>
                    <span class="hidden max-w-[180px] truncate text-xs font-semibold text-brand-800 md:block">Outlet {{ $oa->kode }} · {{ $oa->nama }}</span>
                    <span class="text-xs font-semibold text-brand-800 md:hidden">Outlet {{ $oa->kode }}</span>
                @endif
                @if($pilihan->count() > 1)<x-icon name="chevron-down" class="size-3.5 text-brand-600" />@endif
            </button>
            @if($pilihan->count() > 1)
                <div x-show="o" x-transition x-cloak class="absolute left-0 top-11 z-30 w-72 rounded-xl bg-white p-1.5 shadow-lg ring-1 ring-slate-200">
                    @if($bisaModePusat ?? false)
                        <form method="POST" action="{{ route('outlet.pilih') }}">@csrf<input type="hidden" name="outlet_id" value="pusat">
                            <button @class(['nav-link w-full', 'active' => $pusat])>
                                <span class="grid size-7 place-items-center rounded-lg bg-brand-600 font-mono text-xs font-black text-white">P</span>
                                <span class="min-w-0 flex-1 truncate text-left">Pusat · Manajemen<span class="block text-[11px] font-normal text-slate-400">Gabungan semua outlet</span></span>
                                @if($pusat)<x-icon name="check" class="size-4" />@endif
                            </button>
                        </form>
                    @endif
                    <div class="px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Pindah outlet</div>
                    @foreach($pilihan as $p)
                        <form method="POST" action="{{ route('outlet.pilih') }}">@csrf<input type="hidden" name="outlet_id" value="{{ $p->id }}">
                            <button @class(['nav-link w-full', 'active' => ! $pusat && $p->id === $oa->id])>
                                <span class="grid size-7 place-items-center rounded-lg bg-slate-100 font-mono text-xs font-black">{{ $p->kode }}</span>
                                <span class="min-w-0 flex-1 truncate text-left">{{ $p->nama }}</span>
                                @if(! $pusat && $p->id === $oa->id)<x-icon name="check" class="size-4" />@endif
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
        @php
            $kanalNotif = array_values(array_filter([
                'user.'.$u->id,
                ...array_map(fn ($peran) => 'outlet.'.$oa->id.'.'.$peran, $u->peranAktif()),
            ]));
        @endphp
        <div class="relative ml-auto" x-data="notifikasi(@js([
                'kanal' => $kanalNotif, 'urlDaftar' => route('notifikasi.index'), 'urlBaca' => route('notifikasi.baca'),
                'urlBuka' => route('notifikasi.buka', '__ID__'), 'csrf' => csrf_token(), 'bunyi' => true,
             ]))" @click.outside="buka=false">
            <button type="button" @click="buka=!buka; izinkanDesktop()" class="relative rounded-xl p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-700" title="Notifikasi">
                <x-icon name="megaphone" class="size-5" />
                <span x-show="belum > 0" x-cloak x-text="belum > 99 ? '99+' : belum" class="absolute -right-0.5 -top-0.5 grid min-w-[18px] place-items-center rounded-full bg-rose-600 px-1 text-[10px] font-bold leading-[18px] text-white"></span>
                <span class="absolute bottom-1 right-1 size-2 rounded-full ring-2 ring-white" :class="terhubung ? 'bg-emerald-500' : 'bg-slate-300'" :title="terhubung ? 'Realtime tersambung' : 'Realtime tidak tersambung — notifikasi muncul saat halaman dimuat'"></span>
            </button>
            <div x-show="buka" x-transition x-cloak class="absolute right-0 top-12 z-30 w-[22rem] max-w-[calc(100vw-2rem)] max-sm:fixed max-sm:inset-x-3 max-sm:top-16 max-sm:w-auto max-sm:max-w-none overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-slate-200">
                <div class="flex items-center justify-between border-b border-slate-100 px-4 py-2.5">
                    <span class="text-sm font-bold text-slate-800">Notifikasi</span>
                    <button type="button" x-show="belum > 0" @click="bacaSemua()" class="text-xs font-semibold text-brand-600">Tandai semua dibaca</button>
                </div>
                <div class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
                    <template x-for="n in items" :key="n.id">
                        <a :href="href(n)" class="flex gap-3 px-4 py-2.5 hover:bg-slate-50" :class="!n.dibaca && 'bg-brand-50/40'">
                            <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="{ darurat: 'bg-rose-500', penting: 'bg-amber-500', info: 'bg-sky-500' }[n.level]"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm" :class="n.dibaca ? 'text-slate-600' : 'font-semibold text-slate-800'" x-text="n.judul"></span>
                                <span class="block truncate text-xs text-slate-500" x-text="n.pesan"></span>
                                <span class="block text-[11px] text-slate-400" x-text="waktu(n.waktu)"></span>
                            </span>
                        </a>
                    </template>
                    <p x-show="!items.length" class="px-4 py-6 text-center text-sm text-slate-400">Belum ada notifikasi.</p>
                </div>
            </div>
            {{-- Toast notifikasi baru --}}
            <div class="pointer-events-none fixed bottom-4 right-4 z-50 flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2">
                <template x-for="t in toasts" :key="t.kunci">
                    <a :href="href(t)" x-transition class="pointer-events-auto block rounded-xl bg-white p-3 shadow-lg ring-1"
                       :class="{ darurat: 'ring-rose-300 bg-rose-50', penting: 'ring-amber-300', info: 'ring-slate-200' }[t.level]">
                        <span class="block text-sm font-bold" :class="t.level === 'darurat' ? 'text-rose-700' : 'text-slate-800'" x-text="t.judul"></span>
                        <span class="block text-xs text-slate-600" x-text="t.pesan"></span>
                    </a>
                </template>
            </div>
        </div>
        <div class="flex items-center gap-2" x-data="{ open: false }">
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
