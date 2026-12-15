<?php

namespace App\Services\SatuSehat;

use App\Models\Bed;
use App\Models\RanapTagihan;
use App\Models\RawatInap;
use App\Models\Ruang;
use Illuminate\Support\Carbon;

/**
 * Pengiriman episode rawat inap ke SATUSEHAT (FHIR R4), bertahap & idempoten:
 *   Saat admisi  : Location ruang (Ward) + bed (Bed, partOf ruang) → Encounter class IMP status in-progress.
 *   Selama rawat : Encounter.location diperbarui saat pindah kamar; Observation tanda vital per CPPT;
 *                  Procedure (tindakan ICD-9-CM); Medication + MedicationRequest + MedicationDispense (obat KFA, kategori inpatient).
 *   Saat pulang  : Condition diagnosa akhir (ICD-10) → Composition resume medis pulang → Encounter finished
 *                  + diagnosis + hospitalization.dischargeDisposition.
 * Id resource tersimpan di rawat_inaps.ss_resources sehingga kirim ulang hanya melanjutkan langkah yang belum.
 * Kode terminologi (dischargeDisposition, admitSource, LocationServiceClass) perlu dicek ulang terhadap Playbook SATUSEHAT terbaru.
 */
class SatuSehatRawatInap
{
    public const STATUS = [
        'belum' => ['Belum dikirim', 'slate'],
        'berjalan' => ['Encounter aktif', 'sky'],
        'terkirim' => ['Terkirim lengkap', 'emerald'],
        'sebagian' => ['Sebagian', 'amber'],
        'gagal' => ['Gagal', 'rose'],
        'batal' => ['Dibatalkan', 'slate'],
    ];

    /**
     * Cara pulang → HL7 discharge-disposition (Playbook Rawat Inap bab 27 Tabel 35 dan bab 28 Tabel 36).
     * "meninggal" tidak ada di sini: kodenya bergantung pada lama rawat (lihat kodeMeninggal).
     */
    public const DISPOSISI = [
        'sembuh' => ['home', 'Home'], 'membaik' => ['home', 'Home'], 'rujuk' => ['other-hcf', 'Other healthcare facility'],
        'aps' => ['aadvice', 'Left against advice'],
    ];

    /** Asal pasien → HL7 admit-source. */
    public const ASAL = [
        'igd' => ['emd', 'From accident/emergency department'], 'vk' => ['outp', 'From outpatient department'], 'poli' => ['outp', 'From outpatient department'],
        'rujukan' => ['hosp-trans', 'Transferred from other hospital'], 'langsung' => ['other', 'Other'],
    ];

    /** Kelas ruang → CodeSystem kelas layanan rawat inap Kemenkes. */
    public const KELAS = ['vip' => ['vip', 'Kelas VIP'], '1' => ['1', 'Kelas 1'], '2' => ['2', 'Kelas 2'], '3' => ['3', 'Kelas 3'], 'isolasi' => ['reguler', 'Ruang Isolasi']];

    private const LOINC_SISTOL = 'sistol';

    public function __construct(private SatuSehatService $ss) {}

    public function autoSync(): bool
    {
        return $this->ss->autoSync();
    }

    private function client(): SatuSehatClient
    {
        return $this->ss->client();
    }

    /**
     * Kode kondisi saat meninggalkan RS untuk pasien meninggal (Playbook Rawat Inap bab 27 Kondisi saat Meninggalkan Rumah Sakit, Tabel 35):
     * exp-lt48h "Meninggal <48 jam" atau exp-gt48h "Meninggal >48 jam" (CodeSystem discharge-disposition Kemenkes), menurut lama rawat
     * (waktu masuk rawat inap sampai waktu meninggal/keluar). Playbook menulis "<48 jam" dan ">48 jam" tanpa menyebut tepat 48 jam;
     * di sini tepat 48 jam = exp-gt48h [asumsi, PT-5].
     * Waktu masuk atau keluar kosong: kode meninggal tidak dikirim, alasannya dicatat di satusehat_logs, dan dikirim pilihan resmi
     * "Lain-lain" (oth, bab 28 Tabel 36) dengan teks "Meninggal".
     *
     * @return array{0: string, 1: string, 2: string} [sistem, kode, display]
     */
    private function kodeMeninggal(RawatInap $ri): array
    {
        if (! $ri->masuk_at || ! $ri->keluar_at) {
            $this->client()->catatLewati('Encounter', 'Kode meninggal (exp-lt48h / exp-gt48h) tidak dikirim: waktu masuk atau waktu keluar rawat inap kosong, lama rawat tidak bisa dihitung.', $ri->kunjungan_id);

            return ['http://terminology.hl7.org/CodeSystem/discharge-disposition', 'oth', 'Other'];
        }
        $kemkes = 'http://terminology.kemkes.go.id/CodeSystem/discharge-disposition';

        return $ri->keluar_at->getTimestamp() - $ri->masuk_at->getTimestamp() < 48 * 3600
            ? [$kemkes, 'exp-lt48h', 'Meninggal <48 jam']
            : [$kemkes, 'exp-gt48h', 'Meninggal >48 jam'];
    }

    private function org(): string
    {
        return $this->client()->orgId();
    }

    // ------------------------------------------------------------------ Location

    public function lokasiRuang(Ruang $ruang): string
    {
        if ($ruang->ss_location_id) {
            return $ruang->ss_location_id;
        }
        $body = [
            'resourceType' => 'Location',
            'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/location/'.$this->org(), 'value' => 'RI-'.$ruang->kode]],
            'status' => $ruang->is_active ? 'active' : 'inactive',
            'name' => 'Ruang '.$ruang->nama,
            'description' => 'Ruang rawat inap '.$ruang->nama.' — '.$ruang->kelasLabel(),
            'mode' => 'instance',
            'physicalType' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/location-physical-type', 'code' => 'wa', 'display' => 'Ward']]],
            'managingOrganization' => ['reference' => 'Organization/'.$this->org()],
        ];
        if ($k = self::KELAS[$ruang->kelas] ?? null) {
            $body['extension'] = [['url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/LocationServiceClass',
                'valueCodeableConcept' => ['coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/locationServiceClass-Inpatient', 'code' => $k[0], 'display' => $k[1]]]]]];
        }
        $res = $this->client()->post('Location', $body);
        if (! $res->ok() || ! $res->id()) {
            throw new SatuSehatException("Location ruang {$ruang->nama}: ".$res->error());
        }
        $ruang->update(['ss_location_id' => $res->id()]);

        return $res->id();
    }

    public function lokasiBed(Bed $bed): string
    {
        if ($bed->ss_location_id) {
            return $bed->ss_location_id;
        }
        $ward = $this->lokasiRuang($bed->ruang);
        $res = $this->client()->post('Location', [
            'resourceType' => 'Location',
            'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/location/'.$this->org(), 'value' => 'RI-'.$bed->ruang->kode.'-'.$bed->kode]],
            'status' => 'active',
            'operationalStatus' => ['system' => 'http://terminology.hl7.org/CodeSystem/v2-0116', 'code' => $bed->status === 'terisi' ? 'O' : ($bed->status === 'dibersihkan' ? 'H' : 'U'),
                'display' => $bed->status === 'terisi' ? 'Occupied' : ($bed->status === 'dibersihkan' ? 'Housekeeping' : 'Unoccupied')],
            'name' => 'Bed '.$bed->kode,
            'description' => 'Tempat tidur '.$bed->kode.', ruang '.$bed->ruang->nama,
            'mode' => 'instance',
            'physicalType' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/location-physical-type', 'code' => 'bd', 'display' => 'Bed']]],
            'managingOrganization' => ['reference' => 'Organization/'.$this->org()],
            'partOf' => ['reference' => "Location/$ward", 'display' => 'Ruang '.$bed->ruang->nama],
        ]);
        if (! $res->ok() || ! $res->id()) {
            throw new SatuSehatException("Location bed {$bed->kode}: ".$res->error());
        }
        $bed->update(['ss_location_id' => $res->id()]);

        return $res->id();
    }

    // ------------------------------------------------------------------ kirim episode

    public function kirim(RawatInap $ri): RawatInap
    {
        if ($ri->status === 'batal') {
            throw new SatuSehatException('Admisi yang dibatalkan tidak dikirim ke SATUSEHAT.');
        }
        $ri->loadMissing(['pasien', 'dokter', 'kamars.bed.ruang', 'cppts', 'tagihans.obat', 'tagihans.tindakan', 'diagnosaAkhir', 'kunjungan']);
        $this->client()->konteksRawatInap($ri->id);
        $ids = $ri->ss_resources ?? [];
        $pulang = in_array($ri->status, ['pulang', 'lunas'], true);
        $lewati = [];

        try {
            $patient = $this->ss->ihsPasien($ri->pasien);
            $practitioner = $this->ss->ihsPraktisi($ri->dokter);
            foreach ($ri->kamars as $k) {
                $this->lokasiBed($k->bed);
            }
            if ($ri->bed && ! $ri->bed->ss_location_id) {
                $this->lokasiBed($ri->bed->loadMissing('ruang'));
            }

            $subject = ['reference' => "Patient/$patient", 'display' => $ri->pasien->nama];
            $dpjp = ['reference' => "Practitioner/$practitioner", 'display' => $ri->dokter->nama];

            // 1. Encounter rawat inap (in-progress)
            if (empty($ids['encounter'])) {
                $res = $this->client()->post('Encounter', $this->encounter($ri, $subject, $dpjp, 'in-progress', $ids));
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException('Encounter: '.$res->error());
                }
                $ids['encounter'] = $res->id();
                $ids['lokasi'] = $ri->kamars->count();
                $this->simpan($ri, $ids);
            }
            $enc = ['reference' => 'Encounter/'.$ids['encounter'], 'display' => 'Rawat inap '.$ri->pasien->nama.' '.$ri->no_ranap];

            // 1b. Pindah kamar → perbarui Encounter.location (selama masih in-progress)
            if (! $pulang && empty($ids['finished']) && ($ids['lokasi'] ?? 0) !== $ri->kamars->count()) {
                $res = $this->client()->put('Encounter/'.$ids['encounter'], ['id' => $ids['encounter']] + $this->encounter($ri, $subject, $dpjp, 'in-progress', $ids));
                if (! $res->ok()) {
                    throw new SatuSehatException('Perbarui lokasi Encounter: '.$res->error());
                }
                $ids['lokasi'] = $ri->kamars->count();
                $this->simpan($ri, $ids);
            }

            // 2. Observation tanda vital per CPPT
            foreach ($ri->cppts->sortBy('waktu') as $c) {
                foreach ($this->vital($c) as $key => $nilai) {
                    $kunci = $c->id.'-'.$key;
                    if (! empty($ids['observation'][$kunci])) {
                        continue;
                    }
                    [$loinc, $display, $unit, $tampil] = SatuSehatService::VITAL[$key];
                    $res = $this->client()->post('Observation', [
                        'resourceType' => 'Observation',
                        'status' => 'final',
                        'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'vital-signs', 'display' => 'Vital Signs']]]],
                        'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => $loinc, 'display' => $display]]],
                        'subject' => ['reference' => "Patient/$patient"],
                        'performer' => [['reference' => "Practitioner/$practitioner"]],
                        'encounter' => $enc,
                        'effectiveDateTime' => $c->waktu->toIso8601String(),
                        'issued' => $c->created_at->toIso8601String(),
                        'valueQuantity' => ['value' => $nilai, 'unit' => $tampil, 'system' => 'http://unitsofmeasure.org', 'code' => $unit],
                        'note' => [['text' => 'CPPT '.$c->profesi]],
                    ]);
                    if (! $res->ok() || ! $res->id()) {
                        throw new SatuSehatException("Observation $display: ".$res->error());
                    }
                    $ids['observation'][$kunci] = $res->id();
                    $this->simpan($ri, $ids);
                }
            }

            // 3. Procedure (tindakan dengan kode ICD-9-CM)
            foreach ($ri->tagihans->where('jenis', 'tindakan') as $t) {
                if (! empty($ids['procedure'][$t->id])) {
                    continue;
                }
                if (! $t->tindakan?->icd9_kode) {
                    $lewati[] = "tindakan {$t->uraian} (kode ICD-9-CM kosong)";

                    continue;
                }
                $procedureBody = [
                    'resourceType' => 'Procedure',
                    'status' => 'completed',
                    'category' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => '387713003', 'display' => 'Surgical procedure']], 'text' => $t->tindakan->kategori ?? 'Tindakan'],
                    'code' => ['coding' => [['system' => SatuSehatService::ICD9, 'code' => $t->tindakan->icd9_kode, 'display' => $t->tindakan->nama]]],
                    'subject' => $subject,
                    'encounter' => $enc,
                    'performedDateTime' => $this->waktuItem($t, $ri)->toIso8601String(),
                    'performer' => [['actor' => $dpjp]],
                ];
                if ($t->qty > 1) {
                    $procedureBody['note'] = [['text' => 'Dilakukan '.(float) $t->qty.' kali']];
                }
                $res = $this->client()->post('Procedure', $procedureBody);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("Procedure {$t->uraian}: ".$res->error());
                }
                $ids['procedure'][$t->id] = $res->id();
                $this->simpan($ri, $ids);
            }

            // 4. Obat rawat inap: Medication + MedicationRequest + MedicationDispense (kategori inpatient)
            foreach ($ri->tagihans->where('jenis', 'obat') as $t) {
                $obat = $t->obat;
                if (! $obat) {
                    continue;
                }
                if (! $obat->kfa_kode) {
                    $lewati[] = "obat {$obat->nama} (kode KFA kosong)";

                    continue;
                }
                $noItem = $ri->no_ranap.'-'.$t->id;
                $waktu = $this->waktuItem($t, $ri)->toIso8601String();
                $rxId = [
                    ['system' => 'http://sys-ids.kemkes.go.id/prescription/'.$this->org(), 'use' => 'official', 'value' => $ri->no_ranap],
                    ['system' => 'http://sys-ids.kemkes.go.id/prescription-item/'.$this->org(), 'use' => 'official', 'value' => $noItem],
                ];
                if (empty($ids['medication'][$t->id])) {
                    $res = $this->client()->post('Medication', [
                        'resourceType' => 'Medication',
                        'meta' => ['profile' => ['https://fhir.kemkes.go.id/r4/StructureDefinition/Medication']],
                        'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/medication/'.$this->org(), 'use' => 'official', 'value' => $noItem]],
                        'code' => ['coding' => [['system' => SatuSehatService::KFA, 'code' => $obat->kfa_kode, 'display' => $obat->nama]]],
                        'status' => 'active',
                        'extension' => [['url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType',
                            'valueCodeableConcept' => ['coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-type', 'code' => 'NC', 'display' => 'Non-compound']]]]],
                    ]);
                    if (! $res->ok() || ! $res->id()) {
                        throw new SatuSehatException("Medication {$obat->nama}: ".$res->error());
                    }
                    $ids['medication'][$t->id] = $res->id();
                    $this->simpan($ri, $ids);
                }
                $med = ['reference' => 'Medication/'.$ids['medication'][$t->id], 'display' => $obat->nama];
                $qty = SatuSehatService::jumlahObat((int) $t->qty, $obat->satuan);
                if (empty($ids['medication_request'][$t->id])) {
                    $res = $this->client()->post('MedicationRequest', [
                        'resourceType' => 'MedicationRequest',
                        'identifier' => $rxId,
                        'status' => 'completed',
                        'intent' => 'order',
                        'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/medicationrequest-category', 'code' => 'inpatient', 'display' => 'Inpatient']]]],
                        'medicationReference' => $med,
                        'subject' => $subject,
                        'encounter' => $enc,
                        'authoredOn' => $waktu,
                        'requester' => $dpjp,
                        'dosageInstruction' => [['sequence' => 1, 'text' => 'Sesuai instruksi DPJP (rawat inap)']],
                        'dispenseRequest' => ['quantity' => $qty, 'performer' => ['reference' => 'Organization/'.$this->org()]],
                    ]);
                    if (! $res->ok() || ! $res->id()) {
                        throw new SatuSehatException("MedicationRequest {$obat->nama}: ".$res->error());
                    }
                    $ids['medication_request'][$t->id] = $res->id();
                    $this->simpan($ri, $ids);
                }
                if (empty($ids['medication_dispense'][$t->id])) {
                    $bed = $this->bedPada($ri, $this->waktuItem($t, $ri));
                    $res = $this->client()->post('MedicationDispense', [
                        'resourceType' => 'MedicationDispense',
                        'identifier' => $rxId,
                        'status' => 'completed',
                        'category' => ['coding' => [['system' => 'http://terminology.hl7.org/fhir/CodeSystem/medicationdispense-category', 'code' => 'inpatient', 'display' => 'Inpatient']]],
                        'medicationReference' => $med,
                        'subject' => $subject,
                        'context' => $enc,
                        'performer' => [['actor' => $dpjp]],
                        'location' => ['reference' => 'Location/'.$bed->ss_location_id, 'display' => 'Bed '.$bed->kode],
                        'authorizingPrescription' => [['reference' => 'MedicationRequest/'.$ids['medication_request'][$t->id]]],
                        'quantity' => $qty,
                        'whenPrepared' => $waktu,
                        'whenHandedOver' => $waktu,
                    ]);
                    if (! $res->ok() || ! $res->id()) {
                        throw new SatuSehatException("MedicationDispense {$obat->nama}: ".$res->error());
                    }
                    $ids['medication_dispense'][$t->id] = $res->id();
                    $this->simpan($ri, $ids);
                }
            }

            if ($pulang) {
                $dx = $ri->diagnosaAkhir;
                if (! $dx) {
                    throw new SatuSehatException('Diagnosa utama pulang (ICD-10) belum diisi.');
                }

                // 5. Condition diagnosa akhir
                if (empty($ids['condition'])) {
                    $conditionBody = [
                        'resourceType' => 'Condition',
                        'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical',
                            'code' => in_array($ri->cara_pulang, ['sembuh'], true) ? 'resolved' : 'active', 'display' => in_array($ri->cara_pulang, ['sembuh'], true) ? 'Resolved' : 'Active']]],
                        'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/condition-category', 'code' => 'encounter-diagnosis', 'display' => 'Encounter Diagnosis']]]],
                        'code' => ['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $dx->kode, 'display' => $dx->namaResmi()]]],
                        'subject' => $subject,
                        'encounter' => $enc,
                        'onsetDateTime' => $ri->masuk_at->toIso8601String(),
                        'recordedDate' => $ri->keluar_at->toIso8601String(),
                    ];
                    if ($ri->diagnosa_masuk) {
                        $conditionBody['note'] = [['text' => 'Diagnosa masuk: '.$ri->diagnosa_masuk]];
                    }
                    $res = $this->client()->post('Condition', $conditionBody);
                    if (! $res->ok() || ! $res->id()) {
                        throw new SatuSehatException("Condition {$dx->kode}: ".$res->error());
                    }
                    $ids['condition'] = $res->id();
                    $this->simpan($ri, $ids);
                }

                // 6. Composition resume medis pulang
                if (empty($ids['composition'])) {
                    $res = $this->client()->post('Composition', $this->resume($ri, $subject, $dpjp, $enc, $ids));
                    if (! $res->ok() || ! $res->id()) {
                        throw new SatuSehatException('Composition resume pulang: '.$res->error());
                    }
                    $ids['composition'] = $res->id();
                    $this->simpan($ri, $ids);
                }

                // 7. Encounter finished + diagnosis + disposisi pulang
                if (empty($ids['finished'])) {
                    $body = ['id' => $ids['encounter']] + $this->encounter($ri, $subject, $dpjp, 'finished', $ids);
                    $res = $this->client()->put('Encounter/'.$ids['encounter'], $body);
                    if (! $res->ok()) {
                        throw new SatuSehatException('Encounter selesai: '.$res->error());
                    }
                    $ids['finished'] = true;
                    $ids['lokasi'] = $ri->kamars->count();
                }
            }
        } catch (SatuSehatException $e) {
            $ri->update(['ss_status' => 'gagal', 'ss_resources' => $ids ?: null, 'ss_error' => mb_substr($e->getMessage(), 0, 500), 'ss_synced_at' => now()]);
            throw $e;
        } finally {
            $this->client()->konteksRawatInap(null);
        }

        $status = $lewati ? 'sebagian' : (! empty($ids['finished']) ? 'terkirim' : 'berjalan');
        $ri->update([
            'ss_status' => $status, 'ss_encounter_id' => $ids['encounter'], 'ss_resources' => $ids,
            'ss_error' => $lewati ? mb_substr('Belum terkirim: '.implode('; ', array_unique($lewati)).'.', 0, 500) : null, 'ss_synced_at' => now(),
        ]);

        return $ri;
    }

    /** Batalkan Encounter di SATUSEHAT saat admisi dibatalkan. */
    public function batalkan(RawatInap $ri): RawatInap
    {
        if (! $ri->ss_encounter_id) {
            $ri->update(['ss_status' => null, 'ss_error' => null]);

            return $ri;
        }

        $ri->loadMissing(['pasien', 'dokter', 'kamars.bed.ruang', 'kunjungan']);
        $this->client()->konteksRawatInap($ri->id);
        $ids = $ri->ss_resources ?? [];

        try {
            $patient = $this->ss->ihsPasien($ri->pasien);
            $practitioner = $this->ss->ihsPraktisi($ri->dokter);
            foreach ($ri->kamars as $k) {
                $this->lokasiBed($k->bed);
            }

            $subject = ['reference' => "Patient/$patient", 'display' => $ri->pasien->nama];
            $dpjp = ['reference' => "Practitioner/$practitioner", 'display' => $ri->dokter->nama];
            $body = ['id' => $ri->ss_encounter_id] + $this->encounter($ri, $subject, $dpjp, 'cancelled', $ids);
            $res = $this->client()->put('Encounter/'.$ri->ss_encounter_id, $body);
            if (! $res->ok()) {
                throw new SatuSehatException('Batalkan Encounter: '.$res->error());
            }
            $ids['cancelled'] = true;
            $ri->update(['ss_status' => 'batal', 'ss_resources' => $ids, 'ss_error' => null, 'ss_synced_at' => now()]);
        } catch (SatuSehatException $e) {
            $ri->update(['ss_status' => 'gagal', 'ss_error' => mb_substr($e->getMessage(), 0, 500), 'ss_synced_at' => now()]);
            throw $e;
        } finally {
            $this->client()->konteksRawatInap(null);
        }

        return $ri;
    }

    /** Ringkasan jumlah resource terkirim untuk tampilan. */
    public static function ringkas(?array $ids): array
    {
        $ids ??= [];

        return array_filter([
            'Observation' => count($ids['observation'] ?? []), 'Procedure' => count($ids['procedure'] ?? []),
            'Obat' => count($ids['medication_request'] ?? []), 'Condition' => empty($ids['condition']) ? 0 : 1, 'Resume' => empty($ids['composition']) ? 0 : 1,
        ]);
    }

    // ------------------------------------------------------------------ penyusun resource

    private function encounter(RawatInap $ri, array $subject, array $dpjp, string $status, array $ids): array
    {
        $mulai = $ri->masuk_at;
        $selesai = in_array($status, ['finished', 'cancelled'], true) ? ($ri->keluar_at ?? now()) : null;
        $history = [['status' => 'in-progress', 'period' => ['start' => $mulai->toIso8601String()] + ($selesai ? ['end' => $selesai->toIso8601String()] : [])]];
        if ($selesai) {
            $history[] = ['status' => $status, 'period' => ['start' => $selesai->toIso8601String(), 'end' => $selesai->toIso8601String()]];
        }

        $lokasi = $ri->kamars->map(function ($k) use ($status) {
            $loc = [
                'location' => ['reference' => 'Location/'.$k->bed->ss_location_id, 'display' => 'Bed '.$k->bed->kode.', ruang '.$k->bed->ruang->nama],
                'status' => $k->selesai || in_array($status, ['finished', 'cancelled'], true) ? 'completed' : 'active',
                'period' => ['start' => $k->mulai->toIso8601String()] + ($k->selesai ? ['end' => $k->selesai->toIso8601String()] : []),
            ];
            if ($kls = self::KELAS[$k->kelas] ?? null) {
                $loc['extension'] = [['url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/ServiceClass', 'extension' => [
                    ['url' => 'value', 'valueCodeableConcept' => ['coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/locationServiceClass-Inpatient', 'code' => $kls[0], 'display' => $kls[1]]]]],
                    ['url' => 'upgradeClassIndicator', 'valueCodeableConcept' => ['coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/locationUpgradeClass', 'code' => 'kelas-tetap', 'display' => 'Kelas Tetap Perawatan']]]],
                ]]];
            }

            return $loc;
        })->values()->all();

        [$asalKode, $asalDisplay] = self::ASAL[$ri->asal] ?? self::ASAL['langsung'];
        $hosp = ['admitSource' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/admit-source', 'code' => $asalKode, 'display' => $asalDisplay]]]];
        if ($ri->diet) {
            $hosp['dietPreference'] = [['text' => $ri->diet]];
        }
        if ($status === 'finished' && $selesai) {
            [$sistem, $dk, $dd] = $ri->cara_pulang === 'meninggal'
                ? $this->kodeMeninggal($ri)
                : ['http://terminology.hl7.org/CodeSystem/discharge-disposition', ...(self::DISPOSISI[$ri->cara_pulang] ?? self::DISPOSISI['membaik'])];
            $hosp['dischargeDisposition'] = ['coding' => [['system' => $sistem, 'code' => $dk, 'display' => $dd]],
                'text' => RawatInap::CARA_PULANG[$ri->cara_pulang] ?? $ri->cara_pulang];
        }

        $body = [
            'resourceType' => 'Encounter',
            'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/encounter/'.$this->org(), 'value' => $ri->no_ranap]],
            'status' => $status,
            'class' => ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => 'IMP', 'display' => 'inpatient encounter'],
            'subject' => $subject,
            'participant' => [['type' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType', 'code' => 'ATND', 'display' => 'attender']]]], 'individual' => $dpjp]],
            'period' => ['start' => $mulai->toIso8601String()] + ($selesai ? ['end' => $selesai->toIso8601String()] : []),
            'location' => $lokasi,
            'statusHistory' => $history,
            'hospitalization' => $hosp,
            'serviceProvider' => ['reference' => 'Organization/'.$this->org()],
        ];
        // Episode lanjutan dari kunjungan rawat jalan yang sudah terkirim
        if ($ri->kunjungan?->ss_encounter_id) {
            $body['partOf'] = ['reference' => 'Encounter/'.$ri->kunjungan->ss_encounter_id];
        }
        if ($selesai && ! empty($ids['condition'])) {
            $body['diagnosis'] = [[
                'condition' => ['reference' => 'Condition/'.$ids['condition'], 'display' => $ri->diagnosaAkhir->nama],
                'use' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role', 'code' => 'DD', 'display' => 'Discharge diagnosis']]],
                'rank' => 1,
            ]];
        }

        return $body;
    }

    /**
     * Resume medis pulang (Playbook Rawat Inap bab 30 "Pengiriman Data Resume Medis", Tabel 37, tipe LOINC 34105-7):
     * bagian dan kodenya dari config/satusehat_resume.php. Bagian tanpa data tidak dikirim.
     * Peresepan dan pengeluaran obat selama dirawat masuk "Obat Saat Kunjungan"; obat pulang, instruksi pulang, dan ringkasan
     * perawatan yang berupa tulisan memakai teks bagian (text) karena belum berupa resource.
     *
     * @param  array<string, mixed>  $ids
     */
    private function resume(RawatInap $ri, array $subject, array $dpjp, array $enc, array $ids): array
    {
        $cfg = config('satusehat_resume.rawat_inap');
        $div = fn (string $t) => '<div xmlns="http://www.w3.org/1999/xhtml">'.nl2br(e($t)).'</div>';
        $rujuk = fn (string $tipe, iterable $daftar) => collect($daftar)->filter()->values()->map(fn ($id) => ['reference' => $tipe.'/'.$id])->all();
        $kode = fn (array $c) => ['coding' => [['system' => $c[0], 'code' => $c[1], 'display' => $c[2]]]];

        $isi = [
            'tanda_vital' => $rujuk('Observation', $ids['observation'] ?? []),
            'diagnosis_akhir' => $rujuk('Condition', [$ids['condition'] ?? null]),
            'tindakan' => $rujuk('Procedure', $ids['procedure'] ?? []),
            'obat_saat_kunjungan' => [...$rujuk('MedicationRequest', $ids['medication_request'] ?? []), ...$rujuk('MedicationDispense', $ids['medication_dispense'] ?? [])],
        ];
        $teks = [
            'obat_pulang' => $ri->obat_pulang,
            'tindak_lanjut' => trim(($ri->instruksi_pulang ?? '').($ri->tanggal_kontrol ? "\nKontrol: ".$ri->tanggal_kontrol->translatedFormat('d F Y') : '')),
            'perjalanan' => $ri->resume,
        ];
        $satu = function (string $kunci, array $d) use ($isi, $teks, $kode, $div): ?array {
            $entry = $isi[$kunci] ?? [];
            $text = filled($teks[$kunci] ?? null) ? $teks[$kunci] : null;
            if (! $entry && $text === null) {
                return null;
            }

            return ['title' => $d[0], 'code' => $kode($d[1])]
                + ($text !== null ? ['text' => ['status' => 'generated', 'div' => $div($text)]] : [])
                + ($entry ? ['entry' => $entry] : []);
        };

        $bagian = [];
        foreach ($cfg['bagian'] as $kunci => $b) {
            if (! empty($b[2])) {
                $anak = array_values(array_filter(array_map(fn ($kk) => $satu($kk, $b[2][$kk]), array_keys($b[2]))));
                if ($anak) {
                    $bagian[] = ['title' => $b[0], 'code' => $kode($b[1]), 'section' => $anak];
                }
            } elseif ($s = $satu($kunci, $b)) {
                $bagian[] = $s;
            }
        }

        return [
            'resourceType' => 'Composition',
            'identifier' => ['system' => 'http://sys-ids.kemkes.go.id/composition/'.$this->org(), 'value' => $ri->no_ranap],
            'status' => 'final',
            'type' => $kode($cfg['type']),
            'category' => [$kode($cfg['category'])],
            'subject' => $subject,
            'encounter' => $enc,
            'date' => $ri->keluar_at->toIso8601String(),
            'author' => [$dpjp],
            'title' => $cfg['judul'],
            'custodian' => ['reference' => 'Organization/'.$this->org()],
            'section' => $bagian,
        ];
    }

    private function simpan(RawatInap $ri, array $ids): void
    {
        $ri->update(['ss_resources' => $ids, 'ss_encounter_id' => $ids['encounter'] ?? null]);
    }

    /** Waktu item order: tanggal order + jam pembuatan (tidak sebelum masuk). */
    private function waktuItem(RanapTagihan $t, RawatInap $ri): Carbon
    {
        return $t->tanggal->copy()->setTimeFrom($t->created_at)->max($ri->masuk_at);
    }

    /** Bed yang ditempati pasien pada waktu tertentu (untuk lokasi pemberian obat). */
    private function bedPada(RawatInap $ri, Carbon $waktu): Bed
    {
        $k = $ri->kamars->first(fn ($k) => $k->mulai->lte($waktu) && (! $k->selesai || $k->selesai->gt($waktu))) ?? $ri->kamars->last();

        return $k?->bed ?? $ri->bed;
    }

    /** Tanda vital dari CPPT (tekanan darah dipecah sistol/diastol). */
    private function vital($c): array
    {
        $v = ['nadi' => $c->nadi, 'respirasi' => $c->respirasi, 'suhu' => $c->suhu, 'spo2' => $c->spo2];
        if ($c->tekanan_darah && preg_match('/^(\d{2,3})\/(\d{2,3})$/', $c->tekanan_darah, $m)) {
            $v = [self::LOINC_SISTOL => (int) $m[1], 'diastol' => (int) $m[2]] + $v;
        }

        return collect($v)->filter(fn ($x) => $x !== null && (float) $x > 0)->map(fn ($x) => $x + 0)->all();
    }
}
