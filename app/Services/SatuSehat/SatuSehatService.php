<?php

namespace App\Services\SatuSehat;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\OrderPenunjang;
use App\Models\OrderPenunjangItem;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\PasienAlergi;
use App\Models\Poli;
use App\Models\Tindakan;
use Illuminate\Support\Carbon;

/**
 * Pengiriman data rawat jalan ke SATUSEHAT (FHIR R4):
 *   Location (poli) → Patient & Practitioner (IHS lewat NIK) → Encounter (in-progress)
 *   → Condition (ICD-10) → AllergyIntolerance (alergi berkode) → Observation (tanda vital, LOINC) → Encounter finished + diagnosis
 *   → Procedure, Immunization, resep, hasil lab/radiologi (ServiceRequest → Specimen → Observation → DiagnosticReport), CarePlan.
 * Id resource yang sudah terkirim disimpan, sehingga kirim ulang hanya melanjutkan langkah yang belum.
 */
class SatuSehatService
{
    public const NIK = 'https://fhir.kemkes.go.id/id/nik';

    public const KFA = 'http://sys-ids.kemkes.go.id/kfa';

    public const ICD9 = 'http://hl7.org/fhir/sid/icd-9-cm';

    public const CLINICAL_TERM = 'http://terminology.kemkes.go.id/CodeSystem/clinical-term';

    /** Rute pemberian vaksin → kode rute (sistem WHO ATC sesuai panduan SATUSEHAT Imunisasi). Periksa ulang terhadap Playbook terbaru. */
    public const RUTE = ['IM' => ['inj.intramuscular', 'Injection Intramuscular'], 'SC' => ['inj.subcutaneous', 'Injection Subcutaneous'],
        'ID' => ['inj.intradermal', 'Injection Intradermal'], 'PO' => ['O', 'Oral']];

    public const SITE = ['LA' => 'left arm', 'RA' => 'right arm', 'LT' => 'left thigh', 'RT' => 'right thigh', 'MO' => 'mouth'];

    /** Alasan imunisasi (program). Kode mengikuti CodeSystem immunization-reason Kemenkes — verifikasi di sandbox. */
    public const PROGRAM = ['rutin' => ['IM-Program', 'Imunisasi Program'], 'lanjutan' => ['IM-Program', 'Imunisasi Program'],
        'bias' => ['IM-Program', 'Imunisasi Program'], 'catch_up' => ['IM-Program-Catch-Up', 'Imunisasi Kejar'],
        'pilihan' => ['IM-Pilihan', 'Imunisasi Pilihan']];

    /** [kolom pemeriksaan, LOINC, display, unit UCUM, satuan tampilan] */
    public const VITAL = [
        'sistol' => ['8480-6', 'Systolic blood pressure', 'mm[Hg]', 'mmHg'],
        'diastol' => ['8462-4', 'Diastolic blood pressure', 'mm[Hg]', 'mmHg'],
        'nadi' => ['8867-4', 'Heart rate', '/min', 'beats/minute'],
        'respirasi' => ['9279-1', 'Respiratory rate', '/min', 'breaths/minute'],
        'suhu' => ['8310-5', 'Body temperature', 'Cel', 'C'],
        'spo2' => ['59408-5', 'Oxygen saturation in Arterial blood by Pulse oximetry', '%', '%'],
        'berat_badan' => ['29463-7', 'Body weight', 'kg', 'kg'],
        'tinggi_badan' => ['8302-2', 'Body height', 'cm', 'cm'],
    ];

    /**
     * Satuan lab umum → kode UCUM. SATUSEHAT menolak satuan non-UCUM; satuan di luar daftar dikirim sebagai teks (valueString).
     * Kunci dibandingkan tanpa spasi & huruf kecil.
     */
    public const UCUM = [
        'g/dl' => 'g/dL', 'mg/dl' => 'mg/dL', 'mg/l' => 'mg/L', 'g/l' => 'g/L', '%' => '%', 'mmol/l' => 'mmol/L', 'umol/l' => 'umol/L',
        'meq/l' => 'meq/L', 'u/l' => 'U/L', 'iu/l' => '[IU]/L', 'miu/ml' => 'm[IU]/mL', 'uiu/ml' => 'u[IU]/mL', 'ng/ml' => 'ng/mL', 'pg/ml' => 'pg/mL',
        'fl' => 'fL', 'pg' => 'pg', 'mm/jam' => 'mm/h', 'mm/h' => 'mm/h', 'detik' => 's', 'menit' => 'min',
        'ribu/ul' => '10*3/uL', 'rb/ul' => '10*3/uL', '10^3/ul' => '10*3/uL', '10³/ul' => '10*3/uL', 'x10^3/ul' => '10*3/uL', '/ul' => '/uL', 'sel/ul' => '/uL',
        'juta/ul' => '10*6/uL', '10^6/ul' => '10*6/uL', '10⁶/ul' => '10*6/uL', 'x10^6/ul' => '10*6/uL', '/lpb' => '/[HPF]', '/lpk' => '/[LPF]',
    ];

    public function __construct(private SatuSehatClient $client) {}

    /** Kode UCUM untuk satuan lab, null bila tidak dikenali. */
    public static function ucum(?string $satuan): ?string
    {
        $kunci = mb_strtolower(str_replace([' ', 'µ', 'μ'], ['', 'u', 'u'], (string) $satuan));

        return $kunci === '' ? null : (self::UCUM[$kunci] ?? null);
    }

    public function client(): SatuSehatClient
    {
        return $this->client;
    }

    public function autoSync(): bool
    {
        return (bool) config('satusehat.auto_sync') && Outlet::aktif()->modul('satusehat');
    }

    private function org(): string
    {
        return $this->client->orgId();
    }

    /** IHS Number pasien berdasarkan NIK (disimpan ke data pasien). */
    public function ihsPasien(Pasien $pasien, ?int $kunjunganId = null): string
    {
        if ($pasien->ihs_number) {
            return $pasien->ihs_number;
        }
        if (! preg_match('/^\d{16}$/', (string) $pasien->nik)) {
            throw new SatuSehatException("NIK pasien {$pasien->nama} belum diisi / tidak valid (16 digit).");
        }
        $res = $this->client->get('Patient?identifier='.self::NIK.'|'.$pasien->nik, $kunjunganId);
        $id = $res->ok() ? ($res->entries()[0]['id'] ?? null) : null;
        if (! $id) {
            throw new SatuSehatException($res->ok() ? "Pasien {$pasien->nama} (NIK {$pasien->nik}) tidak ditemukan di SATUSEHAT." : 'Cari pasien gagal: '.$res->error());
        }
        $pasien->update(['ihs_number' => $id]);

        return $id;
    }

    /** IHS Number dokter/tenaga kesehatan berdasarkan NIK. */
    public function ihsPraktisi(Dokter $dokter, ?int $kunjunganId = null): string
    {
        if ($dokter->ihs_number) {
            return $dokter->ihs_number;
        }
        if (! preg_match('/^\d{16}$/', (string) $dokter->nik)) {
            throw new SatuSehatException("NIK {$dokter->nama} belum diisi di Master Dokter.");
        }
        $res = $this->client->get('Practitioner?identifier='.self::NIK.'|'.$dokter->nik, $kunjunganId);
        $id = $res->ok() ? ($res->entries()[0]['id'] ?? null) : null;
        if (! $id) {
            throw new SatuSehatException($res->ok() ? "{$dokter->nama} (NIK {$dokter->nik}) tidak terdaftar sebagai tenaga kesehatan di SATUSEHAT." : 'Cari praktisi gagal: '.$res->error());
        }
        $dokter->update(['ihs_number' => $id]);

        return $id;
    }

    /** Location untuk poli — dibuat otomatis bila belum ada. */
    public function lokasi(Poli $poli, ?int $kunjunganId = null): string
    {
        if ($poli->ss_location_id) {
            return $poli->ss_location_id;
        }
        $res = $this->client->post('Location', [
            'resourceType' => 'Location',
            'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/location/'.$this->org(), 'value' => $poli->kode]],
            'status' => 'active',
            'name' => $poli->nama,
            'description' => $poli->nama.' — rawat jalan',
            'mode' => 'instance',
            'physicalType' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/location-physical-type', 'code' => 'ro', 'display' => 'Room']]],
            'managingOrganization' => ['reference' => 'Organization/'.$this->org()],
        ], $kunjunganId);
        if (! $res->ok() || ! $res->id()) {
            throw new SatuSehatException("Membuat Location {$poli->nama} gagal: ".$res->error());
        }
        $poli->update(['ss_location_id' => $res->id()]);

        return $res->id();
    }

    public function kirimKunjungan(Kunjungan $k): Kunjungan
    {
        $k->loadMissing(['pasien.alergis', 'dokter', 'poli', 'pemeriksaan', 'diagnosas.icd10', 'tindakans.tindakan', 'resep.items.obat', 'imunisasis.vaksin', 'skrining',
            'orderPenunjangs' => fn ($q) => $q->where('status', 'selesai')->with(['items.tindakan.parameters', 'dokter'])]);
        if (! $k->pemeriksaan?->isFinal()) {
            throw new SatuSehatException('Rekam medis kunjungan ini belum difinalisasi.');
        }
        if ($k->diagnosas->isEmpty()) {
            throw new SatuSehatException('Kunjungan belum memiliki diagnosa.');
        }

        $ids = $k->ss_resources ?? [];
        try {
            $patient = $this->ihsPasien($k->pasien, $k->id);
            $practitioner = $this->ihsPraktisi($k->dokter, $k->id);
            $location = $this->lokasi($k->poli, $k->id);

            [$tiba, $mulai, $selesai] = $this->waktu($k);
            $ref = [
                'subject' => ['reference' => "Patient/$patient", 'display' => $k->pasien->nama],
                'participant' => [['type' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType', 'code' => 'ATND', 'display' => 'attender']]]],
                    'individual' => ['reference' => "Practitioner/$practitioner", 'display' => $k->dokter->nama]]],
                'location' => [['location' => ['reference' => "Location/$location", 'display' => $k->poli->nama]]],
            ];

            // 1. Encounter (in-progress)
            if (empty($ids['encounter'])) {
                $res = $this->client->post('Encounter', $this->encounter($k, $ref, 'in-progress', $tiba, $mulai, $selesai), $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException('Encounter: '.$res->error());
                }
                $ids['encounter'] = $res->id();
                $this->simpan($k, $ids);
            }
            $enc = ['reference' => 'Encounter/'.$ids['encounter'], 'display' => 'Kunjungan '.$k->pasien->nama.' '.$k->tanggal->translatedFormat('d F Y')];

            // 2. Condition per diagnosa
            foreach ($k->diagnosas as $d) {
                $kode = $d->icd10->kode;
                if (! empty($ids['condition'][$kode])) {
                    continue;
                }
                $res = $this->client->post('Condition', [
                    'resourceType' => 'Condition',
                    'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical', 'code' => 'active', 'display' => 'Active']]],
                    'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/condition-category', 'code' => 'encounter-diagnosis', 'display' => 'Encounter Diagnosis']]]],
                    'code' => ['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $kode, 'display' => $d->icd10->nama]]],
                    'subject' => $ref['subject'],
                    'encounter' => $enc,
                    'onsetDateTime' => $mulai->toIso8601String(),
                    'recordedDate' => $selesai->toIso8601String(),
                ], $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("Condition $kode: ".$res->error());
                }
                $ids['condition'][$kode] = $res->id();
                $this->simpan($k, $ids);
            }

            // 2b. Alergi pasien berkode (sekali kirim per alergi; dirujuk ke kunjungan saat pertama terkirim)
            $lewati = [];
            foreach ($k->pasien->alergis as $alergi) {
                if ($alergi->ss_id) {
                    continue;
                }
                if (! $alergi->berkode()) {
                    $lewati[] = "alergi {$alergi->nama} (belum berkode KFA/SNOMED)";

                    continue;
                }
                $body = [
                    'resourceType' => 'AllergyIntolerance',
                    'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/allergy/'.$this->org(), 'use' => 'official', 'value' => (string) $alergi->uuid]],
                    'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical', 'code' => 'active', 'display' => 'Active']]],
                    'verificationStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-verification', 'code' => 'confirmed', 'display' => 'Confirmed']]],
                    'category' => [PasienAlergi::KATEGORI[$alergi->kategori][1] ?? 'medication'],
                    'code' => ['coding' => [['system' => PasienAlergi::SISTEM[$alergi->sistem], 'code' => $alergi->kode, 'display' => $alergi->display()]], 'text' => $alergi->nama],
                    'patient' => ['reference' => "Patient/$patient", 'display' => $k->pasien->nama],
                    'encounter' => $enc,
                    'recordedDate' => $mulai->toIso8601String(),
                    'recorder' => ['reference' => "Practitioner/$practitioner"],
                ];
                if (filled($alergi->reaksi)) {
                    $body['reaction'] = [['manifestation' => [['text' => $alergi->reaksi]], 'description' => $alergi->reaksi]];
                }
                $res = $this->client->post('AllergyIntolerance', $body, $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("AllergyIntolerance {$alergi->nama}: ".$res->error());
                }
                $alergi->update(['ss_id' => $res->id()]);
            }

            // 3. Observation tanda vital
            foreach ($this->vital($k) as $key => $nilai) {
                if (! empty($ids['observation'][$key])) {
                    continue;
                }
                [$loinc, $display, $unit, $tampil] = self::VITAL[$key];
                $res = $this->client->post('Observation', [
                    'resourceType' => 'Observation',
                    'status' => 'final',
                    'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'vital-signs', 'display' => 'Vital Signs']]]],
                    'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => $loinc, 'display' => $display]]],
                    'subject' => ['reference' => "Patient/$patient"],
                    'performer' => [['reference' => "Practitioner/$practitioner"]],
                    'encounter' => $enc,
                    'effectiveDateTime' => $mulai->toIso8601String(),
                    'issued' => $selesai->toIso8601String(),
                    'valueQuantity' => ['value' => $nilai, 'unit' => $tampil, 'system' => 'http://unitsofmeasure.org', 'code' => $unit],
                ], $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("Observation $display: ".$res->error());
                }
                $ids['observation'][$key] = $res->id();
                $this->simpan($k, $ids);
            }

            // 3b. Skrining awal loket: risiko jatuh, nyeri (Observation) & skrining batuk (QuestionnaireResponse)
            if ($k->skrining?->punyaRincian()) {
                $ids = $this->kirimSkrining($k, $ids, $patient, $practitioner, $enc, $tiba);
            }

            // 4. Encounter finished + diagnosis
            if (empty($ids['finished'])) {
                $body = ['id' => $ids['encounter']] + $this->encounter($k, $ref, 'finished', $tiba, $mulai, $selesai);
                $body['diagnosis'] = $k->diagnosas->sortBy(fn ($d) => $d->jenis === 'primer' ? 0 : 1)->values()->map(fn ($d, $i) => [
                    'condition' => ['reference' => 'Condition/'.$ids['condition'][$d->icd10->kode], 'display' => $d->icd10->nama],
                    'use' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role', 'code' => 'DD', 'display' => 'Discharge diagnosis']]],
                    'rank' => $i + 1,
                ])->all();
                $res = $this->client->put('Encounter/'.$ids['encounter'], $body, $k->id);
                if (! $res->ok()) {
                    throw new SatuSehatException('Encounter selesai: '.$res->error());
                }
                $ids['finished'] = true;
            }

            // 5. Procedure per tindakan (ICD-9-CM)
            foreach ($k->tindakans as $t) {
                if (! empty($ids['procedure'][$t->id])) {
                    continue;
                }
                if (! $t->tindakan->icd9_kode) {
                    $lewati[] = "tindakan {$t->tindakan->nama} (kode ICD-9-CM kosong)";

                    continue;
                }
                $res = $this->client->post('Procedure', [
                    'resourceType' => 'Procedure',
                    'status' => 'completed',
                    'category' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => '103693007', 'display' => 'Diagnostic procedure']], 'text' => $t->tindakan->kategori ?? 'Tindakan'],
                    'code' => ['coding' => [['system' => self::ICD9, 'code' => $t->tindakan->icd9_kode, 'display' => $t->tindakan->nama]]],
                    'subject' => $ref['subject'],
                    'encounter' => $enc,
                    'performedPeriod' => ['start' => $mulai->toIso8601String(), 'end' => $selesai->toIso8601String()],
                    'performer' => [['actor' => ['reference' => "Practitioner/$practitioner", 'display' => $k->dokter->nama]]],
                    'reasonCode' => $k->diagnosas->map(fn ($d) => ['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $d->icd10->kode, 'display' => $d->icd10->nama]]])->values()->all(),
                    'note' => $t->qty > 1 ? [['text' => "Dilakukan {$t->qty} kali"]] : [],
                ], $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("Procedure {$t->tindakan->nama}: ".$res->error());
                }
                $ids['procedure'][$t->id] = $res->id();
                $this->simpan($k, $ids);
            }

            // 5b. Imunisasi (vaksin KFA, batch, rute, lokasi, dosis ke-, program)
            foreach ($k->imunisasis as $im) {
                if (! empty($ids['immunization'][$im->id])) {
                    continue;
                }
                $v = $im->vaksin;
                if (! $v->kfa_kode) {
                    $lewati[] = "vaksin {$v->nama} (kode KFA kosong)";

                    continue;
                }
                [$ruteKode, $ruteDisplay] = self::RUTE[$im->rute] ?? self::RUTE['IM'];
                $body = [
                    'resourceType' => 'Immunization',
                    'status' => 'completed',
                    'vaccineCode' => ['coding' => [['system' => self::KFA, 'code' => $v->kfa_kode, 'display' => $v->nama]]],
                    'patient' => ['reference' => "Patient/$patient", 'display' => $k->pasien->nama],
                    'encounter' => ['reference' => $enc['reference']],
                    'occurrenceDateTime' => $mulai->toIso8601String(),
                    'recorded' => $selesai->toIso8601String(),
                    'primarySource' => true,
                    'location' => ['reference' => "Location/$location", 'display' => $k->poli->nama],
                    'lotNumber' => $im->no_batch,
                    'expirationDate' => $im->kedaluwarsa?->toDateString(),
                    'route' => ['coding' => [['system' => 'http://www.whocc.no/atc', 'code' => $ruteKode, 'display' => $ruteDisplay]]],
                    'performer' => [['function' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v2-0443', 'code' => 'AP', 'display' => 'Administering Provider']]],
                        'actor' => ['reference' => "Practitioner/$practitioner"]]],
                    'reasonCode' => [['coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/immunization-reason', 'code' => self::PROGRAM[$im->program][0], 'display' => self::PROGRAM[$im->program][1]]]]],
                    'protocolApplied' => [['doseNumberPositiveInt' => (int) $im->dosis_ke]],
                ];
                if ($im->lokasi) {
                    $body['site'] = ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActSite', 'code' => $im->lokasi, 'display' => self::SITE[$im->lokasi] ?? $im->lokasi]]];
                }
                if ($v->dosis_ml) {
                    $body['doseQuantity'] = ['value' => $v->dosis_ml, 'unit' => 'mL', 'system' => 'http://unitsofmeasure.org', 'code' => 'mL'];
                }
                if ($im->catatan) {
                    $body['note'] = [['text' => $im->catatan]];
                }
                $res = $this->client->post('Immunization', $body, $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("Immunization {$v->nama}: ".$res->error());
                }
                $ids['immunization'][$im->id] = $res->id();
                $this->simpan($k, $ids);
            }

            // 5c. Hasil laboratorium & radiologi yang sudah divalidasi
            foreach ($k->orderPenunjangs as $order) {
                [$ids, $lewatiPenunjang] = $this->kirimPenunjang($k, $order, $ids, $patient, $enc);
                array_push($lewati, ...$lewatiPenunjang);
            }

            // 6. Resep: Medication (KFA) + MedicationRequest per item; MedicationDispense bila sudah diserahkan
            if ($k->resep) {
                $resep = $k->resep;
                foreach ($resep->items as $no => $item) {
                    $obat = $item->obat;
                    if (! $obat->kfa_kode) {
                        $lewati[] = "obat {$obat->nama} (kode KFA kosong)";

                        continue;
                    }

                    if (empty($ids['medication'][$item->id])) {
                        $res = $this->client->post('Medication', [
                            'resourceType' => 'Medication',
                            'meta' => ['profile' => ['https://fhir.kemkes.go.id/r4/StructureDefinition/Medication']],
                            'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/medication/'.$this->org(), 'use' => 'official', 'value' => $resep->no_resep.'-'.($no + 1)]],
                            'code' => ['coding' => [['system' => self::KFA, 'code' => $obat->kfa_kode, 'display' => $obat->nama]]],
                            'status' => 'active',
                            'extension' => [['url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType',
                                'valueCodeableConcept' => ['coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-type', 'code' => 'NC', 'display' => 'Non-compound']]]]],
                        ], $k->id);
                        if (! $res->ok() || ! $res->id()) {
                            throw new SatuSehatException("Medication {$obat->nama}: ".$res->error());
                        }
                        $ids['medication'][$item->id] = $res->id();
                        $this->simpan($k, $ids);
                    }
                    $med = ['reference' => 'Medication/'.$ids['medication'][$item->id], 'display' => $obat->nama];
                    $rxId = [
                        ['system' => 'http://sys-ids.kemkes.go.id/prescription/'.$this->org(), 'use' => 'official', 'value' => $resep->no_resep],
                        ['system' => 'http://sys-ids.kemkes.go.id/prescription-item/'.$this->org(), 'use' => 'official', 'value' => $resep->no_resep.'-'.($no + 1)],
                    ];

                    if (empty($ids['medication_request'][$item->id])) {
                        $res = $this->client->post('MedicationRequest', [
                            'resourceType' => 'MedicationRequest',
                            'identifier' => $rxId,
                            'status' => 'completed',
                            'intent' => 'order',
                            'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/medicationrequest-category', 'code' => 'outpatient', 'display' => 'Outpatient']]]],
                            'medicationReference' => $med,
                            'subject' => $ref['subject'],
                            'encounter' => $enc,
                            'authoredOn' => $selesai->toIso8601String(),
                            'requester' => ['reference' => "Practitioner/$practitioner", 'display' => $k->dokter->nama],
                            'reasonCode' => [['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $k->diagnosas->first()->icd10->kode, 'display' => $k->diagnosas->first()->icd10->nama]]]],
                            'dosageInstruction' => [['sequence' => 1, 'text' => $item->aturan_pakai ?: 'Sesuai petunjuk dokter']],
                            'dispenseRequest' => [
                                'quantity' => self::jumlahObat((int) $item->qty, $obat->satuan),
                                'performer' => ['reference' => 'Organization/'.$this->org()],
                            ],
                        ], $k->id);
                        if (! $res->ok() || ! $res->id()) {
                            throw new SatuSehatException("MedicationRequest {$obat->nama}: ".$res->error());
                        }
                        $ids['medication_request'][$item->id] = $res->id();
                        $this->simpan($k, $ids);
                    }

                    if ($resep->status === 'diserahkan' && empty($ids['medication_dispense'][$item->id])) {
                        $res = $this->client->post('MedicationDispense', [
                            'resourceType' => 'MedicationDispense',
                            'identifier' => $rxId,
                            'status' => 'completed',
                            'category' => ['coding' => [['system' => 'http://terminology.hl7.org/fhir/CodeSystem/medicationdispense-category', 'code' => 'outpatient', 'display' => 'Outpatient']]],
                            'medicationReference' => $med,
                            'subject' => $ref['subject'],
                            'context' => $enc,
                            'performer' => [['actor' => ['reference' => "Practitioner/$practitioner", 'display' => $k->dokter->nama]]],
                            'location' => ['reference' => "Location/$location", 'display' => $k->poli->nama],
                            'authorizingPrescription' => [['reference' => 'MedicationRequest/'.$ids['medication_request'][$item->id]]],
                            'quantity' => self::jumlahObat((int) $item->qty, $obat->satuan),
                            'whenPrepared' => ($resep->diserahkan_at ?? now())->toIso8601String(),
                            'whenHandedOver' => ($resep->diserahkan_at ?? now())->toIso8601String(),
                            'dosageInstruction' => [['sequence' => 1, 'text' => $item->aturan_pakai ?: 'Sesuai petunjuk dokter']],
                        ], $k->id);
                        if (! $res->ok() || ! $res->id()) {
                            throw new SatuSehatException("MedicationDispense {$obat->nama}: ".$res->error());
                        }
                        $ids['medication_dispense'][$item->id] = $res->id();
                        $this->simpan($k, $ids);
                    }
                }
            }

            // 7. Rencana rawat (isian "P" pada SOAP). Paling akhir agar kegagalannya tidak menahan resep.
            if (filled($k->pemeriksaan->plan) && empty($ids['careplan'])) {
                $res = $this->client->post('CarePlan', [
                    'resourceType' => 'CarePlan',
                    'title' => 'Rencana Rawat Pasien',
                    'status' => 'active',
                    'intent' => 'plan',
                    'category' => [['coding' => [['system' => 'http://snomed.info/sct', 'code' => '736271009', 'display' => 'Outpatient care plan']]]],
                    'description' => $k->pemeriksaan->plan,
                    'subject' => $ref['subject'],
                    'encounter' => $enc,
                    'created' => $selesai->toIso8601String(),
                    'author' => ['reference' => "Practitioner/$practitioner"],
                ], $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException('CarePlan: '.$res->error());
                }
                $ids['careplan'] = $res->id();
                $this->simpan($k, $ids);
            }
        } catch (SatuSehatException $e) {
            $k->update(['ss_status' => 'gagal', 'ss_resources' => $ids ?: null, 'ss_error' => mb_substr($e->getMessage(), 0, 500), 'ss_synced_at' => now()]);
            throw $e;
        }

        $k->update([
            'ss_status' => $lewati ? 'sebagian' : 'terkirim', 'ss_encounter_id' => $ids['encounter'], 'ss_resources' => $ids,
            'ss_error' => $lewati ? mb_substr('Belum terkirim: '.implode('; ', $lewati).'.', 0, 500) : null, 'ss_synced_at' => now(),
        ]);

        return $k;
    }

    /**
     * Kirim satu order penunjang yang sudah divalidasi, per item pemeriksaan:
     *  ServiceRequest (LOINC) → Specimen (lab) → Observation per parameter berkode LOINC → DiagnosticReport (LAB / RAD).
     * Aturan sandbox: DiagnosticReport wajib basedOn ServiceRequest & punya result; Observation lab wajib issued & performer;
     * kode LOINC & satuan UCUM divalidasi. Item/parameter tanpa LOINC dilewati dan dilaporkan.
     *
     * @param  array<string, mixed>  $ids
     * @param  array<string, mixed>  $enc
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function kirimPenunjang(Kunjungan $k, OrderPenunjang $order, array $ids, string $patient, array $enc): array
    {
        $lewati = [];
        $lab = $order->jenis === 'lab';
        $dokter = $order->dokter ?? $k->dokter;
        $peminta = $this->ihsPraktisi($dokter, $k->id);
        $diminta = ($order->created_at ?? now())->toIso8601String();
        $diambil = ($order->diproses_at ?? $order->created_at ?? now())->toIso8601String();
        $terbit = ($order->selesai_at ?? now())->toIso8601String();
        $performer = [['reference' => "Practitioner/$peminta"], ['reference' => 'Organization/'.$this->org()]];

        foreach ($order->items as $item) {
            $t = $item->tindakan;
            $simpan = $ids['penunjang'][$item->id] ?? [];
            if (! empty($simpan['dr'])) {
                continue;
            }
            if (! $t->loinc_kode) {
                $lewati[] = "{$order->jenisLabel()} {$t->nama} (kode LOINC kosong)";

                continue;
            }
            $kode = ['coding' => [['system' => 'http://loinc.org', 'code' => $t->loinc_kode, 'display' => $t->nama]], 'text' => $t->nama];
            $simpanKe = function (array $simpan) use (&$ids, $item, $k): void {
                $ids['penunjang'][$item->id] = $simpan;
                $this->simpan($k, $ids);
            };

            if (empty($simpan['sr'])) {
                $res = $this->client->post('ServiceRequest', [
                    'resourceType' => 'ServiceRequest',
                    'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/servicerequest/'.$this->org(), 'value' => $order->no_order.'-'.$item->id]],
                    'status' => 'completed',
                    'intent' => 'original-order',
                    'priority' => $order->cito ? 'stat' : 'routine',
                    'category' => [['coding' => [$lab
                        ? ['system' => 'http://snomed.info/sct', 'code' => '108252007', 'display' => 'Laboratory procedure']
                        : ['system' => 'http://snomed.info/sct', 'code' => '363679005', 'display' => 'Imaging']]]],
                    'code' => $kode,
                    'subject' => ['reference' => "Patient/$patient"],
                    'encounter' => $enc,
                    'occurrenceDateTime' => $diambil,
                    'authoredOn' => $diminta,
                    'requester' => ['reference' => "Practitioner/$peminta", 'display' => $dokter->nama],
                    'performer' => [['reference' => 'Organization/'.$this->org()]],
                    'reasonCode' => $k->diagnosas->map(fn ($d) => ['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $d->icd10->kode, 'display' => $d->icd10->nama]]])->values()->all(),
                    'note' => filled($order->catatan_klinis) ? [['text' => $order->catatan_klinis]] : [],
                ], $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("ServiceRequest {$t->nama}: ".$res->error());
                }
                $simpan['sr'] = $res->id();
                $simpanKe($simpan);
            }
            $sr = [['reference' => 'ServiceRequest/'.$simpan['sr']]];

            if ($lab && empty($simpan['specimen'])) {
                [, $spKode, $spDisplay] = Tindakan::SPESIMEN[$t->spesimen ?? 'darah'] ?? Tindakan::SPESIMEN['darah'];
                $res = $this->client->post('Specimen', [
                    'resourceType' => 'Specimen',
                    'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/specimen/'.$this->org(), 'value' => $order->no_order.'-'.$item->id,
                        'assigner' => ['reference' => 'Organization/'.$this->org()]]],
                    'status' => 'available',
                    'type' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => $spKode, 'display' => $spDisplay]]],
                    'collection' => ['collectedDateTime' => $diambil],
                    'receivedTime' => $diambil,
                    'subject' => ['reference' => "Patient/$patient"],
                    'request' => $sr,
                ], $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("Specimen {$t->nama}: ".$res->error());
                }
                $simpan['specimen'] = $res->id();
                $simpanKe($simpan);
            }

            $dasarObs = [
                'resourceType' => 'Observation',
                'status' => 'final',
                'category' => [['coding' => [$lab
                    ? ['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'laboratory', 'display' => 'Laboratory']
                    : ['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'imaging', 'display' => 'Imaging']]]],
                'subject' => ['reference' => "Patient/$patient"],
                'encounter' => $enc,
                'performer' => $performer,
                'effectiveDateTime' => $diambil,
                'issued' => $terbit,
                'basedOn' => $sr,
            ] + (! empty($simpan['specimen']) ? ['specimen' => ['reference' => 'Specimen/'.$simpan['specimen']]] : []);

            foreach ($this->hasilObservasi($item) as $kunci => [$loinc, $nama, $nilai]) {
                if (! empty($simpan['obs'][$kunci])) {
                    continue;
                }
                if (! $loinc) {
                    $lewati[] = "parameter {$nama} pada {$t->nama} (kode LOINC kosong)";

                    continue;
                }
                $res = $this->client->post('Observation', $dasarObs + [
                    'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => $loinc, 'display' => $nama]]],
                ] + $nilai, $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("Observation {$nama}: ".$res->error());
                }
                $simpan['obs'][$kunci] = $res->id();
                $simpanKe($simpan);
            }

            if (empty($simpan['obs'])) {
                $lewati[] = "{$order->jenisLabel()} {$t->nama} (tidak ada hasil berkode LOINC)";

                continue;
            }
            $kesimpulan = $lab ? $order->kesimpulan : (($item->hasil['kesan'] ?? null) ?: $order->kesimpulan);
            $res = $this->client->post('DiagnosticReport', array_filter([
                'resourceType' => 'DiagnosticReport',
                'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/diagnostic/'.$this->org().'/'.($lab ? 'lab' : 'rad'), 'use' => 'official', 'value' => $order->no_order.'-'.$item->id]],
                'status' => 'final',
                'category' => [['coding' => [$lab
                    ? ['system' => 'http://terminology.hl7.org/CodeSystem/v2-0074', 'code' => 'LAB', 'display' => 'Laboratory']
                    : ['system' => 'http://terminology.hl7.org/CodeSystem/v2-0074', 'code' => 'RAD', 'display' => 'Radiology']]]],
                'code' => $kode,
                'subject' => ['reference' => "Patient/$patient"],
                'encounter' => $enc,
                'effectiveDateTime' => $diambil,
                'issued' => $terbit,
                'performer' => $performer,
                'result' => collect($simpan['obs'])->map(fn ($id) => ['reference' => "Observation/$id"])->values()->all(),
                'specimen' => ! empty($simpan['specimen']) ? [['reference' => 'Specimen/'.$simpan['specimen']]] : null,
                'basedOn' => $sr,
                'conclusion' => filled($kesimpulan) ? $kesimpulan : null,
            ], fn ($v) => $v !== null), $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("DiagnosticReport {$t->nama}: ".$res->error());
            }
            $simpan['dr'] = $res->id();
            $simpanKe($simpan);
        }

        return [$ids, $lewati];
    }

    /**
     * Nilai hasil satu item penunjang sebagai Observation: [kunci => [LOINC, nama, value[x] (+ rujukan & interpretasi)]].
     * Lab berparameter: per parameter (LOINC parameter). Lab tanpa parameter & radiologi: satu nilai dengan LOINC pemeriksaan.
     *
     * @return array<string, array{0: ?string, 1: string, 2: array<string, mixed>}>
     */
    private function hasilObservasi(OrderPenunjangItem $item): array
    {
        $t = $item->tindakan;
        $hasil = $item->hasil ?? [];
        if ($t->jenis_penunjang === 'rad') {
            $teks = trim(($hasil['temuan'] ?? '') ?: ($hasil['kesan'] ?? ''));

            return $teks === '' ? [] : ['rad' => [$t->loinc_kode, $t->nama, ['valueString' => $teks]]];
        }
        if (! isset($hasil['parameter'])) {
            return filled($hasil['nilai'] ?? null) ? ['nilai' => [$t->loinc_kode, $t->nama, ['valueString' => (string) $hasil['nilai']]]] : [];
        }

        $parameters = $t->parameters->keyBy('id');
        $obs = [];
        foreach ($hasil['parameter'] as $p) {
            if (! filled($p['nilai'] ?? null)) {
                continue;
            }
            $param = $parameters->get($p['id'] ?? 0);
            $angka = str_replace(',', '.', trim((string) $p['nilai']));
            $ucum = self::ucum($p['satuan'] ?? $param?->satuan);
            if (is_numeric($angka) && $ucum) {
                $qty = fn (float $v) => ['value' => $v, 'unit' => $p['satuan'] ?? $ucum, 'system' => 'http://unitsofmeasure.org', 'code' => $ucum];
                $nilai = ['valueQuantity' => $qty((float) $angka)];
                $rentang = array_filter(['low' => $param?->rujukan_min !== null ? $qty($param->rujukan_min) : null, 'high' => $param?->rujukan_max !== null ? $qty($param->rujukan_max) : null]);
                if ($rentang) {
                    $nilai['referenceRange'] = [$rentang];
                }
            } else {
                $nilai = ['valueString' => trim($p['nilai'].' '.($p['satuan'] ?? ''))];
                if (filled($p['rujukan'] ?? null)) {
                    $nilai['referenceRange'] = [['text' => (string) $p['rujukan']]];
                }
            }
            if (! empty($p['flag'])) {
                $nilai['interpretation'] = [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-ObservationInterpretation',
                    'code' => $p['flag'], 'display' => $p['flag'] === 'H' ? 'High' : 'Low']]]];
            }
            $obs['p'.($p['id'] ?? $p['nama'])] = [$param?->loinc_kode, $p['nama'], $nilai];
        }

        return $obs;
    }

    /**
     * Kirim hasil skrining loket sesuai modul Asesmen Awal & Skrining SATUSEHAT (Pelayanan IGD):
     *  - Risiko jatuh: Observation kategori exam, Morse (LOINC 59461-4) / Humpty Dumpty (clinical-term OC000035), skor + interpretasi.
     *  - Nyeri: Observation "Pain" (SNOMED 22253000, valueBoolean) + hasMember skala NRS (SNOMED 1172399009) / Wong-Baker (LOINC 38221-8).
     *  - Skrining batuk: QuestionnaireResponse untuk Questionnaire Q0008.
     * Idempoten: resource yang sudah punya id di ss_resources['skrining'] tidak dikirim ulang.
     *
     * @param  array<string, mixed>  $ids
     * @param  array<string, mixed>  $enc
     * @return array<string, mixed>
     */
    private function kirimSkrining(Kunjungan $k, array $ids, string $patient, string $practitioner, array $enc, Carbon $waktu): array
    {
        $s = $k->skrining;
        $dasar = [
            'resourceType' => 'Observation',
            'status' => 'final',
            'subject' => ['reference' => "Patient/$patient"],
            'performer' => [['reference' => "Practitioner/$practitioner"]],
            'encounter' => $enc,
            'effectiveDateTime' => $waktu->toIso8601String(),
            'issued' => $s->created_at->toIso8601String(),
        ];
        $kategori = fn (string $kode, string $display) => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => $kode, 'display' => $display]]]];
        $kirim = function (string $kunci, string $resource, array $body, string $nama) use (&$ids, $k) {
            if (! empty($ids['skrining'][$kunci])) {
                return $ids['skrining'][$kunci];
            }
            $res = $this->client->post($resource, $body, $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("Skrining $nama: ".$res->error());
            }
            $ids['skrining'][$kunci] = $res->id();
            $this->simpan($k, $ids);

            return $res->id();
        };

        // Risiko jatuh
        [$kodeInterp, $displayInterp] = $s->interpretasiJatuh();
        $kodeSkala = $s->skala_jatuh === 'morse'
            ? ['system' => 'http://loinc.org', 'code' => '59461-4', 'display' => 'Fall risk level [Morse Fall Scale]']
            : ['system' => self::CLINICAL_TERM, 'code' => 'OC000035', 'display' => 'Humpty Dumpty Scale'];
        $kirim('risiko_jatuh', 'Observation', $dasar + [
            'category' => $kategori('exam', 'Exam'),
            'code' => ['coding' => [$kodeSkala]],
            'valueQuantity' => ['value' => (int) $s->skor_jatuh, 'unit' => '{score}', 'system' => 'http://unitsofmeasure.org', 'code' => '{score}'],
            'interpretation' => [['coding' => [['system' => self::CLINICAL_TERM, 'code' => $kodeInterp, 'display' => $displayInterp]], 'text' => $displayInterp]],
        ], 'risiko jatuh');

        // Nyeri: skala dikirim lebih dulu, lalu Observation "Pain" merujuknya lewat hasMember
        $anggota = [];
        if ($s->nyeri && $s->skor_nyeri !== null) {
            $kodeNyeri = $s->skala_nyeri === 'wong_baker'
                ? ['system' => 'http://loinc.org', 'code' => '38221-8', 'display' => 'Pain severity Wong-Baker FACES pain rating scale']
                : ['system' => 'http://snomed.info/sct', 'code' => '1172399009', 'display' => 'Numeric rating scale score'];
            $anggota[] = ['reference' => 'Observation/'.$kirim('skala_nyeri', 'Observation', $dasar + [
                'category' => $kategori('survey', 'Survey'),
                'code' => ['coding' => [$kodeNyeri]],
                'valueInteger' => (int) $s->skor_nyeri,
            ] + ($s->lokasi_nyeri ? ['bodySite' => ['text' => $s->lokasi_nyeri]] : []), 'skala nyeri')];
        }
        $kirim('nyeri', 'Observation', $dasar + [
            'category' => $kategori('survey', 'Survey'),
            'code' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => '22253000', 'display' => 'Pain']]],
            'valueBoolean' => (bool) $s->nyeri,
        ] + ($anggota ? ['hasMember' => $anggota] : []), 'nyeri');

        // Skrining batuk (Questionnaire Q0008)
        $jawab = fn (string $linkId, string $teks, bool $nilai) => ['linkId' => $linkId, 'text' => $teks, 'answer' => [['valueBoolean' => $nilai]]];
        $kirim('batuk', 'QuestionnaireResponse', [
            'resourceType' => 'QuestionnaireResponse',
            'questionnaire' => 'https://fhir.kemkes.go.id/Questionnaire/Q0008',
            'status' => 'completed',
            'subject' => ['reference' => "Patient/$patient", 'display' => $k->pasien->nama],
            'encounter' => ['reference' => $enc['reference']],
            'authored' => $s->created_at->toIso8601String(),
            'author' => ['reference' => "Practitioner/$practitioner"],
            'source' => ['reference' => "Patient/$patient"],
            'item' => [
                $jawab('1', 'Apakah memiliki riwayat demam?', (bool) $s->demam),
                $jawab('2', 'Apakah berkeringat pada malam hari walaupun tanpa aktivitas?', (bool) $s->keringat_malam),
                $jawab('3', 'Apakah memiliki riwayat berpergian dari daerah wabah?', (bool) $s->riwayat_wabah),
                $jawab('4', 'Apakah memiliki riwayat pemakaian obat jangka panjang?', (bool) $s->obat_jangka_panjang),
                $jawab('5', 'Apakah memiliki riwayat BB turun tanpa sebab yang diketahui?', (bool) $s->bb_turun),
            ],
        ], 'batuk');

        return $ids;
    }

    /** Jumlah obat (FHIR Quantity). SATUSEHAT menolak quantity tanpa system + code. */
    public static function jumlahObat(int $qty, string $satuan): array
    {
        $bentuk = ['tablet' => 'TAB', 'kapsul' => 'CAP'][strtolower($satuan)] ?? null;

        return ['value' => $qty, 'unit' => $satuan] + ($bentuk
            ? ['system' => 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm', 'code' => $bentuk]
            : ['system' => 'http://unitsofmeasure.org', 'code' => '{'.str_replace(' ', '_', $satuan).'}']);
    }

    private function simpan(Kunjungan $k, array $ids): void
    {
        $k->update(['ss_resources' => $ids, 'ss_encounter_id' => $ids['encounter'] ?? null]);
    }

    private function encounter(Kunjungan $k, array $ref, string $status, Carbon $tiba, Carbon $mulai, Carbon $selesai): array
    {
        $history = [
            ['status' => 'arrived', 'period' => ['start' => $tiba->toIso8601String(), 'end' => $mulai->toIso8601String()]],
            ['status' => 'in-progress', 'period' => ['start' => $mulai->toIso8601String()] + ($status === 'finished' ? ['end' => $selesai->toIso8601String()] : [])],
        ];
        if ($status === 'finished') {
            $history[] = ['status' => 'finished', 'period' => ['start' => $selesai->toIso8601String(), 'end' => $selesai->toIso8601String()]];
        }

        return [
            'resourceType' => 'Encounter',
            'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/encounter/'.$this->org(), 'value' => $k->no_registrasi]],
            'status' => $status,
            'class' => $k->poli?->igd
                ? ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => 'EMER', 'display' => 'emergency']
                : ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => 'AMB', 'display' => 'ambulatory'],
            'period' => ['start' => $tiba->toIso8601String()] + ($status === 'finished' ? ['end' => $selesai->toIso8601String()] : []),
            'statusHistory' => $history,
            'serviceProvider' => ['reference' => 'Organization/'.$this->org()],
        ] + $ref;
    }

    /** @return array{0:Carbon,1:Carbon,2:Carbon} waktu tiba, mulai diperiksa, selesai */
    private function waktu(Kunjungan $k): array
    {
        $tiba = $k->created_at->copy();
        $mulai = ($k->dipanggil_at ?? $tiba)->copy()->max($tiba);
        $selesai = ($k->selesai_periksa_at ?? $k->pemeriksaan->final_at ?? $mulai)->copy()->max($mulai);

        return [$tiba, $mulai, $selesai];
    }

    /** Tanda vital yang terisi. */
    private function vital(Kunjungan $k): array
    {
        $pm = $k->pemeriksaan;

        return collect([
            'sistol' => $pm->sistol, 'diastol' => $pm->diastol, 'nadi' => $pm->nadi, 'respirasi' => $pm->respirasi,
            'suhu' => $pm->suhu, 'spo2' => $pm->spo2, 'berat_badan' => $pm->berat_badan, 'tinggi_badan' => $pm->tinggi_badan,
        ])->filter(fn ($v) => $v !== null && $v !== '' && (float) $v > 0)->map(fn ($v) => $v + 0)->all();
    }
}
