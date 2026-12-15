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
        $this->kirimKlinis($o, $k, $c, $kode, $dasar, $kirimSatu, $ids, $ref, $simpan, $waktu);
        if (trim((string) $o->catatan) !== '') {
            $kirimSatu('catatan', $dasar($kode($c['kemkes'], ...$c['kode']['catatan'])) + ['valueString' => trim((string) $o->catatan)]);
        }
    }
    /**
     * Status kehamilan (Playbook Gigi bab 3 butir 3), indeks OHIS per gigi indeks (bab 4 butir 1) dan prognosis (bab 11,
     * ClinicalImpression). Nilai kosong atau skor tanpa kode (0) tidak dikirim; skor total dan interpretasi OHIS tidak dikirim
     * karena rumusnya merujuk Permenkes 30/2022 (config/satusehat_gigi.php).
     */
    private function kirimKlinis(Odontogram $o, Kunjungan $k, array $c, callable $kode, callable $dasar, callable $kirimSatu, array &$ids, array $ref, callable $simpan, string $waktu): void
    {
        $g = config('satusehat_gigi');
        $klinis = (array) $o->klinis;

        $hamil = $g['kehamilan']['nilai'][$klinis['kehamilan'] ?? ''] ?? null;
        if ($hamil) {
            $kirimSatu('klinis_kehamilan_'.$klinis['kehamilan'], $dasar($kode(...$g['kehamilan']['kode']), 'survey') + ['valueCodeableConcept' => $kode('http://snomed.info/sct', $hamil[1], $hamil[2])]);
        }

        foreach (['debris', 'kalkulus'] as $jenis) {
            [$kodeObs, $namaObs, $nilaiSkor] = $g['ohis'][$jenis];
            foreach ((array) ($klinis['ohis'][$jenis] ?? []) as $fdi => $skor) {
                if (! isset($nilaiSkor[(int) $skor], $c['fdi'][(int) $fdi], $g['ohis']['gigi'][(int) $fdi])) {
                    continue;
                }
                $kirimSatu("klinis_{$jenis}_{$fdi}_{$skor}", $dasar($kode($g['ohis']['sistem'], $kodeObs, $namaObs))
                    + ['bodySite' => $kode('http://snomed.info/sct', ...$c['fdi'][(int) $fdi]), 'valueCodeableConcept' => $kode($g['ohis']['sistem'], ...$nilaiSkor[(int) $skor])]);
            }
        }

        $prognosis = $g['prognosis']['nilai'][$klinis['prognosis'] ?? ''] ?? null;
        $kunci = 'klinis_prognosis_'.($klinis['prognosis'] ?? '');
        if ($prognosis && empty($ids['odonto'][$kunci])) {
            $res = $this->client->post('ClinicalImpression', [
                'resourceType' => 'ClinicalImpression',
                'status' => 'completed',
                'code' => $kode(...$g['prognosis']['kode']),
                'subject' => $ref['subject'],
                'encounter' => $ref['encounter'],
                'effectiveDateTime' => $waktu,
                'date' => $waktu,
                'assessor' => $ref['dokter'],
                'prognosisCodeableConcept' => [$kode('http://snomed.info/sct', $prognosis[1], $prognosis[2])],
            ], $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException('Prognosis gigi: '.$res->error());
            }
            $ids['odonto'][$kunci] = $res->id();
            $simpan($ids);
        }
    }
}
