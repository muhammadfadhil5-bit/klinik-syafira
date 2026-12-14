<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

abstract class ErpController extends Controller
{
    /**
     * Lingkup outlet laporan: outlet aktif, atau "semua" (konsolidasi) bagi manajer/admin.
     *
     * @return array{0:int[],1:string}
     */
    protected function lingkup(Request $request): array
    {
        if ($request->query('outlet') === 'semua' && $request->user()->bisaKonsolidasi()) {
            $ids = $request->user()->outletDiizinkan()->pluck('id')->all();

            return [$ids, 'Konsolidasi '.count($ids).' outlet'];
        }
        $o = Outlet::aktif();

        return [[$o->id], "Outlet {$o->kode} — {$o->nama}"];
    }

    /** @return array{0:Carbon,1:Carbon} */
    protected function periode(Request $request): array
    {
        $dari = $request->date('dari') ?? today()->startOfMonth();
        $sampai = $request->date('sampai') ?? today();
        if ($dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [$dari, $sampai];
    }
}
