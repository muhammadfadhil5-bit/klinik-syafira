<?php

namespace App\Http\Controllers;

use App\Models\Outlet;

/** Pengaturan = setelan outlet yang sedang dibuka (lihat OutletController). */
class SettingController extends Controller
{
    public function edit()
    {
        return redirect()->route('outlet.edit', Outlet::aktif());
    }
}
