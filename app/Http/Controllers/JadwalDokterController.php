<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\JadwalKhususDokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Jadwal dokter: jadwal mingguan (dari data master dokter) plus jadwal khusus per tanggal,
 * yaitu dokter tidak hadir (dengan dokter pengganti) atau jam praktik berbeda.
 */
class JadwalDokterController extends Controller
{
    public function index(Request $request): View
    {
        $mulai = ($request->date('mulai') ?? today())->startOfDay();
        $hari = collect(range(0, 6))->map(fn (int $i) => $mulai->copy()->addDays($i));
        $dokters = Dokter::active()->with('poli')->orderBy('poli_id')->orderBy('nama')->get();

        return view('jadwal-dokter.index', [
            'mulai' => $mulai,
            'hari' => $hari,
            'dokters' => $dokters,
            'jadwal' => $dokters->mapWithKeys(fn (Dokter $d) => [$d->id => $hari->mapWithKeys(fn (Carbon $tgl) => [$tgl->toDateString() => [
                'jam' => $this->jamPada($d, $tgl),
                'ket' => $d->keteranganJadwalPada($tgl),
                'hadir' => $d->hadirPada($tgl),
                'pasien' => Kunjungan::where('dokter_id', $d->id)->whereDate('tanggal', $tgl)->where('status', '!=', 'batal')->count(),
            ]])]),
            'khusus' => JadwalKhususDokter::with(['dokter.poli', 'pengganti', 'user'])
                ->whereDate('tanggal_selesai', '>=', today())->orderBy('tanggal_mulai')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $o = Outlet::aktif()->id;
        $data = $request->validate([
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', $o)],
            'tanggal_mulai' => 'required|date|after_or_equal:today',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai|before_or_equal:'.today()->addDays(90)->toDateString(),
            'jenis' => ['required', Rule::in(array_keys(JadwalKhususDokter::JENIS))],
            'jam_praktek' => ['required_if:jenis,ubah_jam', 'nullable', 'regex:/^\d{2}:\d{2}-\d{2}:\d{2}$/'],
            'dokter_pengganti_id' => ['nullable', 'different:dokter_id', Rule::exists('dokters', 'id')->where('outlet_id', $o)->where('is_active', true)],
            'keterangan' => 'nullable|string|max:255',
            'pindahkan' => 'nullable|boolean',
        ], [
            'jam_praktek.required_if' => 'Isi jam praktik pengganti, mis. 13:00-17:00.',
            'jam_praktek.regex' => 'Format jam praktik 08:00-14:00.',
            'dokter_pengganti_id.different' => 'Dokter pengganti harus dokter lain.',
        ], ['dokter_pengganti_id' => 'dokter pengganti', 'tanggal_selesai' => 'tanggal selesai']);

        $dokter = Dokter::findOrFail($data['dokter_id']);
        if ($data['jenis'] === 'ubah_jam') {
            $data['dokter_pengganti_id'] = null;
        } else {
            $data['jam_praktek'] = null;
        }
        $pengganti = isset($data['dokter_pengganti_id']) ? Dokter::findOrFail($data['dokter_pengganti_id']) : null;
        if ($pengganti && $pengganti->poli_id !== $dokter->poli_id) {
            throw ValidationException::withMessages(['dokter_pengganti_id' => 'Dokter pengganti harus dari poli yang sama ('.$dokter->poli?->nama.').']);
        }
        if ($pengganti) {
            $this->pastikanPenggantiHadir($pengganti, Carbon::parse($data['tanggal_mulai']), Carbon::parse($data['tanggal_selesai']));
        }

        $dipindah = DB::transaction(function () use ($data, $dokter, $pengganti, $request): int {
            JadwalKhususDokter::create(collect($data)->except('pindahkan')->all() + ['user_id' => $request->user()->id]);

            if (! $pengganti || ! $request->boolean('pindahkan')) {
                return 0;
            }

            return Kunjungan::where('dokter_id', $dokter->id)->whereIn('status', ['booking', 'menunggu'])
                ->whereDate('tanggal', '>=', $data['tanggal_mulai'])->whereDate('tanggal', '<=', $data['tanggal_selesai'])
                ->get()->each(fn (Kunjungan $k) => $k->update(['dokter_id' => $pengganti->id, 'jam_praktek' => $pengganti->jamPraktekPada($k->tanggal)]))
                ->count();
        });

        $pesan = 'Jadwal khusus '.$dokter->nama.' disimpan.';
        if ($dipindah) {
            $pesan .= " $dipindah pasien terdaftar dipindahkan ke {$pengganti->nama}.";
        } elseif ($data['jenis'] === 'tidak_hadir' && ! $pengganti) {
            $terdaftar = Kunjungan::where('dokter_id', $dokter->id)->whereIn('status', ['booking', 'menunggu'])
                ->whereDate('tanggal', '>=', $data['tanggal_mulai'])->whereDate('tanggal', '<=', $data['tanggal_selesai'])->count();
            if ($terdaftar) {
                return back()->with('success', $pesan)->with('warning', "Ada $terdaftar pasien yang sudah terdaftar ke {$dokter->nama} pada tanggal tersebut. Hubungi pasien atau tetapkan dokter pengganti.");
            }
        }

        return back()->with('success', $pesan);
    }

    public function destroy(JadwalKhususDokter $jadwal): RedirectResponse
    {
        $jadwal->delete();

        return back()->with('success', 'Jadwal khusus '.$jadwal->dokter?->nama.' dihapus; dokter kembali ke jadwal biasa.');
    }

    /** Jam praktik yang tampil di kalender: jam khusus, jadwal mingguan hari itu, atau jam praktik umum. */
    private function jamPada(Dokter $dokter, Carbon $tanggal): ?string
    {
        if (! $dokter->hadirPada($tanggal)) {
            return null;
        }
        if ($dokter->jadwalKhususPada($tanggal)?->jenis === 'ubah_jam') {
            return $dokter->jamPraktekPada($tanggal);
        }
        $kunci = array_keys(Dokter::HARI)[$tanggal->dayOfWeekIso - 1];

        return $dokter->{"jadwal_$kunci"} ?: $dokter->jam_praktek;
    }

    private function pastikanPenggantiHadir(Dokter $pengganti, Carbon $mulai, Carbon $selesai): void
    {
        for ($tgl = $mulai->copy(); $tgl->lte($selesai); $tgl->addDay()) {
            if (! $pengganti->hadirPada($tgl)) {
                throw ValidationException::withMessages(['dokter_pengganti_id' => "{$pengganti->nama} juga tidak hadir pada {$tgl->translatedFormat('d M Y')}."]);
            }
        }
    }
}
