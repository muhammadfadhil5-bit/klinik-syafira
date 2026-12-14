<?php

namespace App\Http\Controllers;

use App\Models\Notifikasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Daftar notifikasi pengguna (lonceng di header) & tandai dibaca. Notifikasi baru datang realtime lewat Reverb. */
class NotifikasiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = Notifikasi::untuk($user)->where('created_at', '>=', now()->subDays(3))->latest('id')->limit(30)->get();
        $dibaca = DB::table('notifikasi_dibaca')->where('user_id', $user->id)->whereIn('notifikasi_id', $items->pluck('id'))->pluck('notifikasi_id')->all();

        return response()->json([
            'items' => $items->map(fn ($n) => $n->untukKlien(in_array($n->id, $dibaca, true)))->values(),
            'belum' => Notifikasi::untuk($user)->where('created_at', '>=', now()->subDays(3))->belumDibaca($user)->count(),
        ]);
    }

    /** Tandai satu (id) atau semua notifikasi dibaca. */
    public function baca(Request $request): JsonResponse
    {
        $user = $request->user();
        $ids = Notifikasi::untuk($user)->belumDibaca($user)
            ->when($request->filled('id'), fn ($q) => $q->whereKey((int) $request->input('id')))
            ->pluck('id');
        DB::table('notifikasi_dibaca')->insertOrIgnore($ids->map(fn ($id) => ['notifikasi_id' => $id, 'user_id' => $user->id, 'dibaca_at' => now()])->all());

        return response()->json(['ok' => true]);
    }

    /** Buka tautan notifikasi sekaligus menandainya dibaca. */
    public function buka(Request $request, Notifikasi $notifikasi): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Notifikasi::untuk($user)->whereKey($notifikasi->id)->exists(), 404);
        DB::table('notifikasi_dibaca')->insertOrIgnore(['notifikasi_id' => $notifikasi->id, 'user_id' => $user->id, 'dibaca_at' => now()]);

        return redirect($notifikasi->url ?: route('dashboard'));
    }
}
