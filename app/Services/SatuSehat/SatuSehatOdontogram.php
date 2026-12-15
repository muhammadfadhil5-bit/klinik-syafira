<?php

namespace App\Services\SatuSehat;

use App\Models\Kunjungan;
use App\Models\Odontogram;

/**
 * Pemeriksaan odontogram (Playbook Gigi bab 5): satu Observation "Pemeriksaan Odontogram" (OC000061) per kelompok temuan pada satu gigi,
 * dengan bodySite nomor gigi FDI, serta jumlah gigi decayed, missing, filled, dan catatan kondisi gigi dan mulut lainnya.
 * Kode ada di config/satusehat_odontogram.php.
 *
 * Pilihan bentuk (Playbook tidak memberi contoh isi di halaman yang bisa dibaca): temuan satu gigi dikelompokkan per kondisi;
 * kondisi seluruh gigi menjadi satu Observation, sedangkan temuan per permukaan dengan kondisi sama digabung dalam satu Observation
 * dengan satu komponen permukaan untuk tiap permukaan. Pemeriksaan mulut (oklusi, torus palatinus, torus mandibularis, palatum, diastema,
 * gigi anomali) dikirim sebagai Observation sendiri; oklusi memakai komponen berkode sama karena Playbook hanya menyebut component.valueCodeableConcept.
 */
class SatuSehatOdontogram
{
    public function __construct(private SatuSehatClient $client) {}

    /**
     * Idempoten lewat ss_resources['odonto']; kunci memuat isi temuan, sehingga temuan yang berubah dikirim sebagai data baru.
     *
     * @param  array<string, mixed>  $ids
     * @param  array{subject:array<string,mixed>, encounter:array<string,mixed>, dokter:array<string,mixed>}  $ref
     */
    public function kirim(Kunjungan $k, array &$ids, array $ref, callable $simpan): void
    {
        $k->loadMissing('odontogram');
        $o = $k->odontogram;
        if (! $o) {
            return;
        }
        $c = config('satusehat_odontogram');
        $kode = fn (string $system, string $code, string $display) => ['coding' => [['system' => $system, 'code' => $code, 'display' => $display]]];
        $komponen = fn (string $jenis, string $system, string $code, string $display) => [
            'code' => $kode(...$c['kode'][$jenis]),
            'valueCodeableConcept' => $kode($system, $code, $display),
        ];

        $daftar = [];
        foreach ((array) $o->data as $gigi => $t) {
            $gigi = (int) $gigi;
            if (! isset($c['fdi'][$gigi])) {
                continue;
            }
            if (! empty($t['k']) && isset($c['gigi'][$t['k']])) {
                [$jenis, $sistem, $kodeNilai, $nama] = $c['gigi'][$t['k']];
                $daftar["{$gigi}_{$t['k']}"] = [$gigi, [$komponen($jenis, $sistem, $kodeNilai, $nama)]];
            }
            $perKondisi = [];
            foreach ((array) ($t['s'] ?? []) as $permukaan => $kondisi) {
                if (isset($c['permukaan'][$permukaan], $c['permukaan_kondisi'][$kondisi])) {
                    $perKondisi[$kondisi][] = $permukaan;
                }
            }
            foreach ($perKondisi as $kondisi => $permukaans) {
                [$jenis, $sistem, $kodeNilai, $nama] = $c['permukaan_kondisi'][$kondisi];
                $isi = array_map(fn (string $p) => $komponen('permukaan', ...$c['permukaan'][$p]), $permukaans);
                $isi[] = $komponen($jenis, $sistem, $kodeNilai, $nama);
                $daftar["{$gigi}_{$kondisi}_".implode('', $permukaans)] = [$gigi, $isi];
            }
        }

        $waktu = ($o->updated_at ?? now())->toIso8601String();
        $dasar = fn (array $code, string $kategori = 'exam') => [
            'resourceType' => 'Observation',
            'status' => 'final',
            'category' => [$kode('http://terminology.hl7.org/CodeSystem/observation-category', $kategori, 'Exam')],
            'code' => $code,
            'subject' => $ref['subject'],
            'performer' => [$ref['dokter']],
            'encounter' => $ref['encounter'],
            'effectiveDateTime' => $waktu,
            'issued' => $waktu,
        ];
        $kirimSatu = function (string $kunci, array $body) use (&$ids, $k, $simpan): void {
            if (! empty($ids['odonto'][$kunci])) {
                return;
            }
            $res = $this->client->post('Observation', $body, $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("Odontogram $kunci: ".$res->error());
            }
            $ids['odonto'][$kunci] = $res->id();
            $simpan($ids);
        };

        foreach ($daftar as $kunci => [$gigi, $isi]) {
            $kirimSatu($kunci, $dasar($kode($c['kemkes'], ...$c['kode']['odontogram']))
                + ['bodySite' => $kode('http://snomed.info/sct', ...$c['fdi'][$gigi]), 'valueBoolean' => true, 'component' => $isi]);
        }

        $dmf = Odontogram::dmf((array) $o->data);
        foreach (['decayed' => $dmf['D'] + $dmf['d'], 'missing' => $dmf['M'] + $dmf['e'], 'filled' => $dmf['F'] + $dmf['f']] as $nama => $jumlah) {
            $kirimSatu("jumlah_{$nama}", $dasar($kode('http://snomed.info/sct', ...$c['kode'][$nama])) + ['valueString' => (string) $jumlah]);
        }
        foreach (config('satusehat_odontogram.mulut') as $kunci => [, $kodeObs, $jenis, $opsi]) {
            $nilai = $o->mulut[$kunci] ?? null;
            if ($jenis === 'multi') {
                $pilih = array_values(array_filter((array) $nilai, fn ($x) => isset($opsi[$x])));
                if ($pilih) {
                    $kirimSatu("mulut_{$kunci}_".implode('_', $pilih), $dasar($kode(...$kodeObs)) + ['component' => array_map(
                        fn (string $x) => ['code' => $kode(...$kodeObs), 'valueCodeableConcept' => $kode(...array_slice($opsi[$x], 1))], $pilih)]);
                }

                continue;
            }
            if (! is_string($nilai) || ! isset($opsi[$nilai])) {
                continue;
            }
            $nilaiKode = $kode(...array_slice($opsi[$nilai], 1));
            if ($jenis === 'ket' && $nilai === 'ada' && filled($o->mulut[$kunci.'_ket'] ?? null)) {
                $nilaiKode['text'] = $o->mulut[$kunci.'_ket'];
            }
            $kirimSatu("mulut_{$kunci}_{$nilai}", $dasar($kode(...$kodeObs)) + ['valueCodeableConcept' => $nilaiKode]);
        }
        if (trim((string) $o->catatan) !== '') {
            $kirimSatu('catatan', $dasar($kode($c['kemkes'], ...$c['kode']['catatan'])) + ['valueString' => trim((string) $o->catatan)]);
        }
    }
}
