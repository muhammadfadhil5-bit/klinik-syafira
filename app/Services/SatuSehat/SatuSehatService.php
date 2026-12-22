<?php

namespace App\Services\SatuSehat;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\KunjunganDiagnosa;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\RawatInap;
use Illuminate\Support\Carbon;

/**
 * Pengiriman data rawat jalan ke SATUSEHAT (FHIR R4):
 *   Location (poli) → Patient & Practitioner (IHS lewat NIK) → Encounter (in-progress)
 *   → Condition (ICD-10) → Observation (tanda vital, LOINC) → Encounter finished + diagnosis.
 * Id resource yang sudah terkirim disimpan, sehingga kirim ulang hanya melanjutkan langkah yang belum.
 */
class SatuSehatService
{
    public const NIK = 'https://fhir.kemkes.go.id/id/nik';

    public const NIK_IBU = 'https://fhir.kemkes.go.id/id/nik-ibu';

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

    public function __construct(private SatuSehatClient $client) {}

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
    public function ihsPasien(Pasien $pasien, ?int $kunjunganId = null, ?string &$nama = null): string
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
        $nama = $res->entries()[0]['name'][0]['text'] ?? null;
        $pasien->update(['ihs_number' => $id]);

        return $id;
    }

    /**
     * Cari pasien di SATUSEHAT (Master Patient Index): per NIK, per NIK ibu (bayi), atau per nama + tanggal lahir + jenis kelamin.
     * Tidak menyimpan apa pun; hasilnya dipilih petugas.
     *
     * @param  'nik'|'nik_ibu'|'nama'  $mode
     * @param  array{nik?: ?string, nik_ibu?: ?string, nama?: ?string, tanggal_lahir?: ?string, jenis_kelamin?: ?string}  $k
     * @return list<array{ihs: string, nama: ?string, lahir: ?string}>
     *
     * @throws SatuSehatException
     */
    public function cariPasien(string $mode, array $k): array
    {
        if ($mode === 'nama') {
            $nama = trim((string) ($k['nama'] ?? ''));
            if (mb_strlen(preg_replace('/[^\pL]/u', '', $nama)) < 3) {
                throw new SatuSehatException('Nama minimal 3 huruf untuk mencari IHS ID.');
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($k['tanggal_lahir'] ?? '')) || ! in_array($k['jenis_kelamin'] ?? null, ['L', 'P'], true)) {
                throw new SatuSehatException('Isi tanggal lahir dan jenis kelamin dulu untuk mencari berdasarkan nama.');
            }
            $path = 'Patient?name='.rawurlencode($nama).'&birthdate='.$k['tanggal_lahir'].'&gender='.($k['jenis_kelamin'] === 'L' ? 'male' : 'female');
        } else {
            $nik = (string) ($k[$mode === 'nik_ibu' ? 'nik_ibu' : 'nik'] ?? '');
            if (! preg_match('/^\d{16}$/', $nik)) {
                throw new SatuSehatException(($mode === 'nik_ibu' ? 'NIK ibu' : 'NIK').' harus 16 digit.');
            }
            $path = 'Patient?identifier='.($mode === 'nik_ibu' ? self::NIK_IBU : self::NIK).'|'.$nik;
        }

        $res = $this->client->get($path);
        if (! $res->ok()) {
            throw new SatuSehatException('Cari pasien gagal: '.$res->error());
        }

        return collect($res->entries())->filter(fn ($r) => ! empty($r['id']))->map(fn ($r) => [
            'ihs' => (string) $r['id'], 'nama' => $r['name'][0]['text'] ?? null, 'lahir' => $r['birthDate'] ?? null,
        ])->values()->all();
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
        $k->loadMissing(['pasien', 'dokter', 'poli', 'pemeriksaan', 'diagnosas.icd10', 'tindakans.tindakan', 'resep.items.obat', 'imunisasis.vaksin', 'skrining', 'triase', 'persalinan', 'mcu']);
        // Kunjungan poli yang ditutup karena pasien dirawat inap sebelum pemeriksaan difinalisasi tetap dikirim (keputusan PT-5 opsi b):
        // hanya kunjungan, skrining loket, dan permintaan rawat inap; data klinis yang belum pernah diisi dokter tidak dikarang.
        // Encounter-nya dibiarkan in-progress karena server SATUSEHAT menolak Encounter finished tanpa Encounter.diagnosis
        // ("Element not found: Encounter.diagnosis"); Encounter diselesaikan setelah rekam medis final dan punya diagnosa.
        $tanpaRekamMedis = ! $k->pemeriksaan?->isFinal() && $k->status === 'selesai' && $this->dirawatInap($k);
        if (! $tanpaRekamMedis && ! $k->pemeriksaan?->isFinal()) {
            throw new SatuSehatException('Rekam medis kunjungan ini belum difinalisasi.');
        }
        if (! $tanpaRekamMedis && $k->diagnosas->isEmpty()) {
            throw new SatuSehatException('Kunjungan belum memiliki diagnosa.');
        }
        if ($tanpaRekamMedis && $k->diagnosas->isEmpty()) {
            // Diagnosa masuk berkode ICD-10 dari admisi menjadi diagnosa kunjungan (hanya di memori, tidak disimpan sebagai diagnosa dokter).
            $masuk = RawatInap::where('kunjungan_id', $k->id)->whereNotNull('icd10_masuk_id')->latest('id')->first()?->icd10Masuk;
            if ($masuk) {
                $dx = new KunjunganDiagnosa(['icd10_id' => $masuk->id, 'jenis' => 'primer']);
                $dx->setRelation('icd10', $masuk);
                $dx->setAttribute('peran_fhir', 'AD'); // Admission diagnosis (Standar Terminologi SATUSEHAT v12.0, 3.18 Encounter.diagnosis.use)
                $k->setRelation('diagnosas', collect([$dx]));
            }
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
                    'code' => ['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $kode, 'display' => $d->icd10->namaResmi()]]],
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

            // 3c. Keluhan utama (Playbook RJ bab 3): dikirim sebelum Encounter diselesaikan, karena Encounter.diagnosis memuatnya dengan peran CC
            $this->kirimKeluhanUtama($k, $ids, $ref['subject'], $enc, $mulai, $selesai);

            // 4. Encounter finished + diagnosis (dikirim ulang bila keputusan akhir IGD atau keluhan utamanya berubah)
            $disposisi = $k->poli?->igd ? $k->triase?->disposisi : ($this->dirawatInap($k) ? 'rawat_inap' : null);
            if (($ids['disposisi'] ?? null) !== $disposisi || ($ids['finished_cc'] ?? null) !== ($ids['keluhan'] ?? null)) {
                unset($ids['finished']);
            }
            if (empty($ids['finished']) && ! ($tanpaRekamMedis && $k->diagnosas->isEmpty())) {
                $body = ['id' => $ids['encounter']] + $this->encounter($k, $ref, 'finished', $tiba, $mulai, $selesai);
                $body['diagnosis'] = $k->diagnosas->sortBy(fn ($d) => $d->jenis === 'primer' ? 0 : 1)->values()->map(fn ($d, $i) => [
                    'condition' => ['reference' => 'Condition/'.$ids['condition'][$d->icd10->kode], 'display' => $d->icd10->namaResmi()],
                    'use' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role'] + ($d->getAttribute('peran_fhir') === 'AD'
                        ? ['code' => 'AD', 'display' => 'Admission diagnosis'] : ['code' => 'DD', 'display' => 'Discharge diagnosis'])]],
                    'rank' => $i + 1,
                ])->all();
                if (! empty($ids['keluhan'])) {
                    $body['diagnosis'][] = [
                        'condition' => ['reference' => 'Condition/'.$ids['keluhan'], 'display' => config('snomed_keluhan')[$k->pemeriksaan->keluhan_snomed][0] ?? 'Keluhan utama'],
                        'use' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role', 'code' => 'CC', 'display' => 'Chief Complaint']]],
                    ];
                }
                $res = $this->client->put('Encounter/'.$ids['encounter'], $body, $k->id);
                if (! $res->ok()) {
                    throw new SatuSehatException('Encounter selesai: '.$res->error());
                }
                $ids['finished'] = true;
                $ids['finished_cc'] = $ids['keluhan'] ?? null;
                if ($disposisi) {
                    $ids['disposisi'] = $disposisi;
                }
            }

            // 4b. Kondisi saat meninggalkan RS (Playbook RJ bab 26): Condition SNOMED CT
            $this->kirimKondisiPulang($k, $ids, $ref['subject'], $enc, $selesai);

            // 5. Procedure per tindakan (ICD-9-CM)
            $lewati = [];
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
                    'reasonCode' => $k->diagnosas->map(fn ($d) => ['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $d->icd10->kode, 'display' => $d->icd10->namaResmi()]]])->values()->all(),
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
                            'reasonCode' => [['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $k->diagnosas->first()->icd10->kode, 'display' => $k->diagnosas->first()->icd10->namaResmi()]]]],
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
            if (filled($k->pemeriksaan?->plan) && empty($ids['careplan'])) {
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

            // 8. Keluhan utama dikirim sebelum Encounter diselesaikan (langkah 3c, kirimKeluhanUtama), supaya Encounter.diagnosis bisa memuatnya.

            // 9. Alergi berkode, sekali per pasien (id disimpan di baris alerginya)
            foreach ($k->pasien->alergis()->whereNull('ss_id')->get() as $al) {
                $res = $this->client->post('AllergyIntolerance', [
                    'resourceType' => 'AllergyIntolerance',
                    'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/allergy/'.$this->org(), 'use' => 'official', 'value' => $al->uuid]],
                    'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical', 'code' => 'active', 'display' => 'Active']]],
                    'category' => [$al->kategori],
                    'code' => ['coding' => [['system' => $al->sistem === 'kfa' ? self::KFA : 'http://snomed.info/sct', 'code' => $al->kode, 'display' => $al->nama]]],
                    'patient' => $ref['subject'],
                    'encounter' => $enc,
                    'recordedDate' => $selesai->toIso8601String(),
                    'recorder' => ['reference' => "Practitioner/$practitioner"],
                ], $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("Alergi {$al->nama}: ".$res->error());
                }
                $al->update(['ss_id' => $res->id()]);
                $ids['alergi'][$al->id] = $res->id();
                $this->simpan($k, $ids);
            }

            // 10. Rencana tindak lanjut (kontrol / rujukan keluar)
            $dokter = ['reference' => "Practitioner/$practitioner", 'display' => $k->dokter->nama];
            array_push($lewati, ...$this->kirimTindakLanjut($k, $ids, $ref['subject'], $enc, $dokter, $location, $selesai));

            // 11. Riwayat penyakit pribadi, keluarga, dan pengobatan (berkode) dari asesmen awal
            $this->kirimRiwayat($k, $ids, $ref['subject'], $enc, $dokter, $selesai);
            $this->kirimPsikologis($k, $ids, $ref['subject'], $enc, $dokter, $selesai);
            $this->kirimAnamnesisGigi($k, $ids, $ref['subject'], $enc, $dokter, $selesai);
            $this->kirimFisik($k, $ids, $ref['subject'], $enc, $dokter, $selesai);
            $this->kirimKesadaran($k, $ids, $ref['subject'], $enc, $dokter, $selesai);
            $this->kirimEdukasi($k, $ids, $ref['subject'], $enc, $dokter, $selesai);

            // 12. Hasil laboratorium yang sudah divalidasi
            array_push($lewati, ...(new SatuSehatLab($this->client))->kirim($k, [
                'subject' => $ref['subject'], 'encounter' => $enc, 'practitioner' => ['reference' => "Practitioner/$practitioner"],
            ]));

            // 13. Persalinan (data ibu)
            array_push($lewati, ...(new SatuSehatPersalinan($this->client))->kirim($k, $ids, ['subject' => $ref['subject'], 'encounter' => $enc, 'dokter' => $dokter],
                fn (array $baru) => $this->simpan($k, $baru)));

            // 14. Isian khusus MCU
            (new SatuSehatMcu($this->client))->kirim($k, $ids, ['subject' => $ref['subject'], 'encounter' => $enc, 'dokter' => $dokter],
                fn (array $baru) => $this->simpan($k, $baru));

            // 14b. Odontogram (Playbook Gigi bab 5)
            (new SatuSehatOdontogram($this->client))->kirim($k, $ids, ['subject' => $ref['subject'], 'encounter' => $enc, 'dokter' => $dokter],
                fn (array $baru) => $this->simpan($k, $baru));

            // 15. Triase IGD
            if ($k->poli?->igd) {
                (new SatuSehatIgd($this->client))->kirim($k, $ids, ['subject' => $ref['subject'], 'encounter' => $enc, 'dokter' => $dokter, 'org' => $this->org()],
                    fn (array $baru) => $this->simpan($k, $baru));
            }

            // 16. Resume medis rawat jalan / IGD (Playbook RJ bab 29, IGD bab 29): paling akhir karena merujuk data di atas
            if (! $tanpaRekamMedis && ! empty($ids['finished']) && ! $k->mcu()->exists()) {
                $this->kirimResume($k, $ids, $ref['subject'], $enc, $dokter, $selesai);
            }
        } catch (SatuSehatException $e) {
            $k->update(['ss_status' => 'gagal', 'ss_resources' => $ids ?: null, 'ss_error' => mb_substr($e->getMessage(), 0, 500), 'ss_synced_at' => now()]);
            throw $e;
        }

        if ($tanpaRekamMedis) {
            $lewati[] = $k->diagnosas->isEmpty()
                ? 'rekam medis poli dan penyelesaian Encounter (pasien dirawat inap sebelum pemeriksaan difinalisasi, belum ada diagnosa)'
                : 'rekam medis poli (pasien dirawat inap sebelum pemeriksaan difinalisasi; diagnosa dari admisi)';
        }
        $k->update([
            'ss_status' => $lewati ? 'sebagian' : 'terkirim', 'ss_encounter_id' => $ids['encounter'], 'ss_resources' => $ids,
            'ss_error' => $lewati ? mb_substr('Belum terkirim: '.implode('; ', $lewati).'.', 0, 500) : null, 'ss_synced_at' => now(),
        ]);

        return $k;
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
        $triase = $k->poli?->igd && $k->triase?->triase_at ? $k->triase->triase_at->copy()->max($tiba)->min($mulai) : null;
        $history = [
            ['status' => 'arrived', 'period' => ['start' => $tiba->toIso8601String(), 'end' => ($triase ?? $mulai)->toIso8601String()]],
            ...($triase ? [['status' => 'triaged', 'period' => ['start' => $triase->toIso8601String(), 'end' => $mulai->toIso8601String()]]] : []),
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
        ] + ($k->mcu ? ['serviceType' => ['coding' => [['system' => 'http://terminology.kemkes.go.id', 'code' => 'TK000322', 'display' => 'Medical Check Up Service']]]] : [])
        + ($status === 'finished' ? ($k->poli?->igd ? $this->caraKeluarIgd($k) : ($this->dirawatInap($k) ? [] : $this->caraKeluar($k))) : []) + $ref;
    }

    /**
     * Keluhan utama (Playbook Resume Medis RJ bab 3, butir 1): Condition kategori chief-complaint (terminology.kemkes.go.id) dengan kode SNOMED CT.
     * Encounter finished lalu memuatnya di Encounter.diagnosis dengan peran CC.
     *
     * @param  array<string, mixed>  $ids
     * @param  array<string, mixed>  $subject
     * @param  array<string, mixed>  $enc
     */
    private function kirimKeluhanUtama(Kunjungan $k, array &$ids, array $subject, array $enc, Carbon $mulai, Carbon $selesai): void
    {
        $keluhan = $k->pemeriksaan?->keluhan_snomed;
        if (! $keluhan || ! isset(config('snomed_keluhan')[$keluhan]) || ! empty($ids['keluhan'])) {
            return;
        }
        $res = $this->client->post('Condition', [
            'resourceType' => 'Condition',
            'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical', 'code' => 'active', 'display' => 'Active']]],
            'category' => [['coding' => [['system' => 'http://terminology.kemkes.go.id', 'code' => 'chief-complaint', 'display' => 'Chief Complaint']]]],
            'code' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => (string) $keluhan, 'display' => config('snomed_keluhan')[$keluhan][0]]]]
                + (filled($k->keluhan) ? ['text' => $k->keluhan] : []),
            'subject' => $subject,
            'encounter' => $enc,
            'onsetDateTime' => $mulai->toIso8601String(),
            'recordedDate' => $selesai->toIso8601String(),
        ], $k->id);
        if (! $res->ok() || ! $res->id()) {
            throw new SatuSehatException('Keluhan utama: '.$res->error());
        }
        $ids['keluhan'] = $res->id();
        $this->simpan($k, $ids);
    }

    /**
     * Kondisi saat meninggalkan RS (Playbook Resume Medis RJ bab 26, Tabel 32): Stabil, Tidak stabil, atau Perbaikan sebagai Condition
     * kategori problem-list-item dengan kode SNOMED CT (config/satusehat_kondisi_pulang.php).
     *
     * @param  array<string, mixed>  $ids
     * @param  array<string, mixed>  $subject
     * @param  array<string, mixed>  $enc
     */
    private function kirimKondisiPulang(Kunjungan $k, array &$ids, array $subject, array $enc, Carbon $selesai): void
    {
        $kondisi = $k->pemeriksaan?->kondisi_pulang;
        if (! $kondisi || ! isset(config('satusehat_kondisi_pulang')[$kondisi]) || ! empty($ids['kondisi_pulang'])) {
            return;
        }
        [, $kode, $nama] = config('satusehat_kondisi_pulang')[$kondisi];
        $res = $this->client->post('Condition', [
            'resourceType' => 'Condition',
            'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical', 'code' => 'active', 'display' => 'Active']]],
            'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/condition-category', 'code' => 'problem-list-item', 'display' => 'Problem List Item']]]],
            'code' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => $kode, 'display' => $nama]]],
            'subject' => $subject,
            'encounter' => $enc,
            'recordedDate' => $selesai->toIso8601String(),
        ], $k->id);
        if (! $res->ok() || ! $res->id()) {
            throw new SatuSehatException('Kondisi saat pulang: '.$res->error());
        }
        $ids['kondisi_pulang'] = $res->id();
        $this->simpan($k, $ids);
    }

    /** Playbook bab 3 (anamnesis) & contoh Postman resmi "03. Anamnesis". */
    private function kirimRiwayat(Kunjungan $k, array &$ids, array $subject, array $enc, array $dokter, Carbon $waktu): void
    {
        $kode = $k->asesmenAwal()->first()?->data['kode'] ?? [];
        $snomed = fn (array $r) => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => $r['kode'], 'display' => $r['nama']]]];
        $pada = $waktu->toIso8601String();
        $kirim = [];

        foreach ($kode['rpd'] ?? [] as $r) {
            $kirim["rpd-{$r['kode']}"] = ['Condition', [
                'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical', 'code' => $r['status'], 'display' => ucfirst($r['status'])]]],
                'category' => [['coding' => [['system' => 'http://terminology.kemkes.go.id', 'code' => 'previous-condition', 'display' => 'Previous Condition']]]],
                'code' => $snomed($r),
                'subject' => $subject,
                'encounter' => $enc,
                'recordedDate' => $pada,
                'recorder' => $dokter,
            ]];
        }
        foreach ($kode['rpk'] ?? [] as $r) {
            $kirim["rpk-{$r['kode']}"] = ['FamilyMemberHistory', [
                'status' => 'completed',
                'patient' => $subject,
                'date' => $pada,
                'relationship' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-RoleCode', 'code' => 'FAMMEMB', 'display' => 'family member']]],
                'condition' => [['code' => $snomed($r)]],
            ]];
        }
        foreach ($kode['obat_rutin'] ?? [] as $r) {
            $kirim["obat-{$r['kode']}"] = ['MedicationStatement', [
                'status' => 'active',
                'category' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/medication-statement-category', 'code' => 'community', 'display' => 'Community']]],
                'medicationCodeableConcept' => ['coding' => [['system' => 'http://sys-ids.kemkes.go.id/kfa', 'code' => $r['kode'], 'display' => $r['nama']]]],
                'subject' => $subject,
                'context' => ['reference' => $enc['reference']],
                'effectiveDateTime' => $pada,
                'dateAsserted' => $pada,
                'informationSource' => $subject,
            ]];
        }

        foreach ($kirim as $kunci => [$resource, $body]) {
            if (! empty($ids['riwayat'][$kunci])) {
                continue;
            }
            $res = $this->client->post($resource, ['resourceType' => $resource] + $body, $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("Riwayat $resource: ".$res->error());
            }
            $ids['riwayat'][$kunci] = $res->id();
            $this->simpan($k, $ids);
        }
    }

    /**
     * Status psikologis dari asesmen awal (Playbook rawat jalan, bab Status Psikologis): Observation LOINC 8693-4, satu per
     * pilihan. Pilihan tanpa kode resmi ("Kecenderungan bunuh diri", "Tenang" data lama) hanya disimpan di aplikasi.
     */
    private function kirimPsikologis(Kunjungan $k, array &$ids, array $subject, array $enc, array $dokter, Carbon $waktu): void
    {
        $data = $k->asesmenAwal()->first()?->data['psikososial'] ?? [];
        $pada = $waktu->toIso8601String();
        foreach ((array) ($data['psikologis'] ?? []) as $pilihan) {
            $kode = config("satusehat_psikologis.$pilihan");
            if (! $kode || ! empty($ids['psikologis'][$kode[0]])) {
                continue;
            }
            $nilai = ['coding' => [['system' => 'http://snomed.info/sct', 'code' => $kode[0], 'display' => $kode[1]]]];
            if ($pilihan === 'Lain-lain' && ($teks = trim((string) ($data['psikologis_ket'] ?? ''))) !== '') {
                $nilai['text'] = $teks;
            }
            $res = $this->client->post('Observation', [
                'resourceType' => 'Observation',
                'status' => 'final',
                'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'survey', 'display' => 'Survey']]]],
                'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => '8693-4', 'display' => 'Mental Status']]],
                'subject' => $subject,
                'encounter' => $enc,
                'performer' => [$dokter],
                'effectiveDateTime' => $pada,
                'issued' => $pada,
                'valueCodeableConcept' => $nilai,
            ], $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("Status psikologis $pilihan: ".$res->error());
            }
            $ids['psikologis'][$kode[0]] = $res->id();
            $this->simpan($k, $ids);
        }
    }

    /**
     * Resume medis rawat jalan (Playbook Resume Medis RJ bab 29, Tabel 35, tipe LOINC 88645-7) dan IGD (Playbook IGD bab 29,
     * Tabel 34, tipe 97663-9): satu Composition yang merujuk data kunjungan ini pada bagian yang sesuai (config/satusehat_resume.php).
     * Bagian tanpa data tidak dikirim.
     * Obat dari resep dimasukkan ke "Obat Pulang" karena Playbook mendaftarkannya sebagai peresepan dan pengeluaran obat.
     * Kunjungan yang resepnya diserahkan setelah ini diperbarui (PUT) bila isi bagiannya berubah.
     *
     * @param  array<string, mixed>  $ids
     * @param  array<string, mixed>  $subject
     * @param  array<string, mixed>  $enc
     * @param  array<string, mixed>  $dokter
     */
    private function kirimResume(Kunjungan $k, array &$ids, array $subject, array $enc, array $dokter, Carbon $waktu): void
    {
        $cfg = config('satusehat_resume.'.($k->poli?->igd ? 'igd' : 'rawat_jalan'));
        $tr = $ids['triase'] ?? [];
        $rujuk = fn (string $tipe, iterable $daftar) => collect($daftar)->filter()->values()->map(fn ($id) => ['reference' => $tipe.'/'.$id])->all();

        $status = collect($k->asesmenAwal()->first()?->data['kode']['rpd'] ?? [])->mapWithKeys(fn ($r) => ['rpd-'.$r['kode'] => $r['status']]);
        $dahulu = $sekarang = $keluarga = $obatRutin = [];
        foreach ($ids['riwayat'] ?? [] as $kunci => $id) {
            if (str_starts_with($kunci, 'rpd-')) {
                ($status[$kunci] ?? null) === 'inactive' ? $dahulu[] = $id : (($status[$kunci] ?? null) === 'active' ? $sekarang[] = $id : null);
            } elseif (str_starts_with($kunci, 'rpk-')) {
                $keluarga[] = $id;
            } elseif (str_starts_with($kunci, 'obat-')) {
                $obatRutin[] = $id;
            }
        }
        $lab = [];
        foreach ($k->orderPenunjangs as $order) {
            foreach ((array) $order->ss_resources as $kunci => $id) {
                if (str_ends_with((string) $kunci, '.diagnostic_report')) {
                    $lab[] = $id;
                }
            }
        }

        $isi = [
            'keluhan_utama' => $rujuk('Condition', [$ids['keluhan'] ?? null]),
            'riwayat_alergi' => $rujuk('AllergyIntolerance', $ids['alergi'] ?? []),
            'riwayat_dahulu' => $rujuk('Condition', $dahulu),
            'riwayat_sekarang' => $rujuk('Condition', $sekarang),
            'riwayat_keluarga' => $rujuk('FamilyMemberHistory', $keluarga),
            'riwayat_pengobatan' => $rujuk('MedicationStatement', $obatRutin),
            'asesmen_igd' => $rujuk('Observation', array_map(fn ($x) => $tr[$x] ?? null, ['transportasi', 'surat_rujukan', 'ctas', 'warna_triase', 'abcde', 'risiko_jatuh', 'skala_nyeri', 'nyeri'])),
            'skrining' => [...$rujuk('Observation', array_map(fn ($x) => $ids['skrining'][$x] ?? null, ['risiko_jatuh', 'skala_nyeri', 'nyeri'])),
                ...$rujuk('QuestionnaireResponse', [$ids['skrining']['batuk'] ?? null])],
            'tanda_vital' => $rujuk('Observation', [...array_values($ids['observation'] ?? []), $ids['kesadaran'] ?? null,
                ...array_values(array_filter($tr, fn ($v, $x) => str_starts_with((string) $x, 'vital_'), ARRAY_FILTER_USE_BOTH))]),
            'head_to_toe' => $rujuk('Observation', $ids['fisik'] ?? []),
            'fungsional' => $rujuk('Observation', $ids['psikologis'] ?? []),
            'perencanaan' => $rujuk('CarePlan', [$ids['careplan'] ?? null]),
            'laboratorium' => $rujuk('DiagnosticReport', $lab),
            'diagnosis_akhir' => $rujuk('Condition', $ids['condition'] ?? []),
            'tindakan' => $rujuk('Procedure', [...array_values($ids['procedure'] ?? []), $tr['prosedur'] ?? null]),
            'obat_saat_kunjungan' => [],
            'obat_pulang' => [...$rujuk('MedicationRequest', $ids['medication_request'] ?? []), ...$rujuk('MedicationDispense', $ids['medication_dispense'] ?? [])],
            'edukasi' => $rujuk('Procedure', $ids['edukasi'] ?? []),
            'kondisi_pulang' => $rujuk('Condition', [$ids['kondisi_pulang'] ?? null]),
            'tindak_lanjut' => $rujuk('ServiceRequest', [$ids['tindak_lanjut'] ?? null]),
        ];

        $kode = fn (array $c) => ['coding' => [['system' => $c[0], 'code' => $c[1], 'display' => $c[2]]]];
        $teks = collect([
            filled($k->keluhan) ? 'Keluhan utama: '.$k->keluhan.'.' : null,
            $k->diagnosas->isNotEmpty() ? 'Diagnosis: '.$k->diagnosas->map(fn ($d) => $d->icd10->kode.' '.$d->icd10->namaResmi())->implode('; ').'.' : null,
            $k->pemeriksaan?->kondisi_pulang && config('satusehat_kondisi_pulang.'.$k->pemeriksaan->kondisi_pulang)
                ? 'Kondisi saat pulang: '.config('satusehat_kondisi_pulang.'.$k->pemeriksaan->kondisi_pulang)[0].'.' : null,
        ])->filter()->implode(' ');

        $bagian = [];
        foreach ($cfg['bagian'] as $kunci => $b) {
            $anak = [];
            foreach ($b[2] ?? [] as $kk => $a) {
                if ($isi[$kk]) {
                    $anak[] = ['title' => $a[0], 'code' => $kode($a[1]), 'entry' => $isi[$kk]];
                }
            }
            if ($b[2] ?? null) {
                if ($anak) {
                    $bagian[] = ['title' => $b[0], 'code' => $kode($b[1]), 'section' => $anak];
                }
            } elseif ($kunci === 'perjalanan') {
                if ($teks !== '') {
                    $bagian[] = ['title' => $b[0], 'code' => $kode($b[1]), 'text' => ['status' => 'generated', 'div' => '<div xmlns="http://www.w3.org/1999/xhtml">'.e($teks).'</div>']];
                }
            } elseif (! empty($isi[$kunci])) {
                $bagian[] = ['title' => $b[0], 'code' => $kode($b[1]), 'entry' => $isi[$kunci]];
            }
        }
        if (! $bagian) {
            return;
        }

        $hash = sha1(json_encode($bagian));
        if (($ids['resume']['hash'] ?? null) === $hash) {
            return;
        }
        $dokumen = [
            'resourceType' => 'Composition',
            'identifier' => ['system' => 'http://sys-ids.kemkes.go.id/composition/'.$this->org(), 'value' => $k->no_registrasi.'-RESUME'],
            'status' => 'final',
            'type' => $kode($cfg['type']),
            'category' => [$kode($cfg['category'])],
            'subject' => $subject,
            'encounter' => $enc,
            'date' => $waktu->toIso8601String(),
            'author' => [$dokter],
            'title' => $cfg['judul'],
            'custodian' => ['reference' => 'Organization/'.$this->org()],
            'section' => $bagian,
        ];
        $id = $ids['resume']['id'] ?? null;
        $res = $id
            ? $this->client->put('Composition/'.$id, ['id' => $id] + $dokumen, $k->id)
            : $this->client->post('Composition', $dokumen, $k->id);
        if (! $res->ok() || ! ($id ?? $res->id())) {
            throw new SatuSehatException('Resume medis: '.$res->error());
        }
        $ids['resume'] = ['id' => $id ?? $res->id(), 'hash' => $hash];
        $this->simpan($k, $ids);
    }

    /**
     * Anamnesis kunjungan poli gigi (Playbook Gigi bab 3 Pengiriman Data Anamnesis, Tabel 3 butir 1 dan 2): golongan darah (LOINC 883-9)
     * dan rhesus (LOINC 10331-7) dari data pasien (config/satusehat_gigi.php). Yang kosong atau tidak dikenal: tidak dikirim.
     *
     * @param  array<string, mixed>  $ids
     * @param  array<string, mixed>  $subject
     * @param  array<string, mixed>  $enc
     * @param  array<string, mixed>  $dokter
     */
    private function kirimAnamnesisGigi(Kunjungan $k, array &$ids, array $subject, array $enc, array $dokter, Carbon $waktu): void
    {
        if (! $k->poli?->odontogram) {
            return;
        }
        $pada = $waktu->toIso8601String();
        $golongan = config('satusehat_gigi.golongan_darah');
        $rhesus = config('satusehat_gigi.rhesus');
        $daftar = [
            'golongan_darah' => [$golongan['kode'], $golongan['nilai'][strtoupper(trim((string) $k->pasien->golongan_darah))] ?? null, 'Golongan darah'],
            'rhesus' => [$rhesus['kode'], $rhesus['nilai'][(string) $k->pasien->rhesus] ?? null, 'Rhesus'],
        ];
        foreach ($daftar as $kunci => [$kode, $nilai, $nama]) {
            if (! $nilai || ! empty($ids['gigi'][$kunci])) {
                continue;
            }
            $res = $this->client->post('Observation', [
                'resourceType' => 'Observation',
                'status' => 'final',
                'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'survey', 'display' => 'Survey']]]],
                'code' => ['coding' => [['system' => $kode[0], 'code' => $kode[1], 'display' => $kode[2]]]],
                'subject' => $subject,
                'encounter' => $enc,
                'performer' => [$dokter],
                'effectiveDateTime' => $pada,
                'issued' => $pada,
                'valueCodeableConcept' => ['coding' => [['system' => 'http://loinc.org', 'code' => $nilai[0], 'display' => $nilai[1]]]],
            ], $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("$nama: ".$res->error());
            }
            $ids['gigi'][$kunci] = $res->id();
            $this->simpan($k, $ids);
        }
    }

    /**
     * Pemeriksaan fisik Head to Toe dari asesmen awal (Playbook rawat jalan, bab Pemeriksaan Fisik): satu Observation naratif per
     * bagian tubuh yang punya kode resmi (config/satusehat_fisik.php). Kulit dan data lama "ekstremitas" hanya disimpan di aplikasi.
     */
    /**
     * Tingkat kesadaran (Playbook rawat jalan): Observation LOINC 67775-7 dengan nilai SNOMED dari config/satusehat_kesadaran.php.
     * Nilai lama (Compos mentis, Apatis, Somnolen, Sopor, Koma) tidak punya padanan pasti di daftar resmi, jadi tidak dikirim.
     */
    private function kirimKesadaran(Kunjungan $k, array &$ids, array $subject, array $enc, array $dokter, Carbon $waktu): void
    {
        $pilihan = $k->asesmenAwal()->first()?->data['fisik']['kesadaran'] ?? null;
        $kode = $pilihan ? config('satusehat_kesadaran.'.$pilihan) : null;
        if (! $kode || ! empty($ids['kesadaran'])) {
            return;
        }
        $pada = $waktu->toIso8601String();
        $res = $this->client->post('Observation', [
            'resourceType' => 'Observation',
            'status' => 'final',
            'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'exam', 'display' => 'Exam']]]],
            'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => '67775-7', 'display' => 'Level of responsiveness']]],
            'subject' => $subject,
            'encounter' => $enc,
            'performer' => [$dokter],
            'effectiveDateTime' => $pada,
            'issued' => $pada,
            'valueCodeableConcept' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => $kode[0], 'display' => $kode[1]]]],
        ], $k->id);
        if (! $res->ok() || ! $res->id()) {
            throw new SatuSehatException('Tingkat kesadaran: '.$res->error());
        }
        $ids['kesadaran'] = $res->id();
        $this->simpan($k, $ids);
    }

    private function kirimFisik(Kunjungan $k, array &$ids, array $subject, array $enc, array $dokter, Carbon $waktu): void
    {
        $data = $k->asesmenAwal()->first()?->data['fisik'] ?? [];
        $pada = $waktu->toIso8601String();
        foreach (config('satusehat_fisik') as $isian => [$loinc, $nama]) {
            $hasil = $data[$isian] ?? null;
            if ($hasil === null || ! empty($ids['fisik'][$isian])) {
                continue;
            }
            $ket = trim((string) ($data[$isian.'_ket'] ?? ''));
            $res = $this->client->post('Observation', [
                'resourceType' => 'Observation',
                'status' => 'final',
                'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'exam', 'display' => 'Exam']]]],
                'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => $loinc, 'display' => $nama]]],
                'subject' => $subject,
                'encounter' => $enc,
                'performer' => [$dokter],
                'effectiveDateTime' => $pada,
                'issued' => $pada,
                'valueString' => $hasil === 'Tidak normal' && $ket !== '' ? "Tidak normal: $ket" : $hasil,
            ], $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("Pemeriksaan fisik $isian: ".$res->error());
            }
            $ids['fisik'][$isian] = $res->id();
            $this->simpan($k, $ids);
        }
    }

    /**
     * Edukasi yang sudah diberikan (Playbook rawat jalan, bab 21): Procedure kategori Education dengan kode KPTL 10913 + kode SNOMED
     * per topik (config/satusehat_edukasi.php). Hanya bila "Edukasi sudah diberikan" dijawab ya; topik tanpa kode resmi tidak dikirim.
     */
    private function kirimEdukasi(Kunjungan $k, array &$ids, array $subject, array $enc, array $dokter, Carbon $waktu): void
    {
        $edukasi = $k->asesmenAwal()->first()?->data['edukasi'] ?? [];
        if (($edukasi['diberikan'] ?? null) !== 'ya') {
            return;
        }
        $pada = $waktu->toIso8601String();
        foreach ((array) ($edukasi['kebutuhan'] ?? []) as $topik) {
            $kode = config("satusehat_edukasi.$topik");
            if (! $kode || ! empty($ids['edukasi'][$kode[0]])) {
                continue;
            }
            $res = $this->client->post('Procedure', [
                'resourceType' => 'Procedure',
                'status' => 'completed',
                'category' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => '409073007', 'display' => 'Education']]],
                'code' => ['coding' => [
                    ['system' => 'http://terminology.kemkes.go.id/CodeSystem/kptl', 'code' => '10913', 'display' => 'Edukasi Kesehatan Individu'],
                    ['system' => $kode[2] ?? 'http://snomed.info/sct', 'code' => $kode[0], 'display' => $kode[1]],
                ]],
                'subject' => $subject,
                'encounter' => $enc,
                'performedDateTime' => $pada,
                'performer' => [['actor' => $dokter]],
            ], $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("Edukasi $topik: ".$res->error());
            }
            $ids['edukasi'][$kode[0]] = $res->id();
            $this->simpan($k, $ids);
        }
    }

    /** Cara keluar rawat jalan (Playbook bab 26–27): dirujuk, atau pulang atas persetujuan dokter. */
    private function caraKeluar(Kunjungan $k): array
    {
        [$kode, $nama] = $k->pemeriksaan->tindak_lanjut === 'rujuk' ? ['other-hcf', 'Other healthcare facility'] : ['home', 'Home'];

        return ['hospitalization' => ['dischargeDisposition' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition', 'code' => $kode, 'display' => $nama]]]]];
    }

    /** Kunjungan poli yang pasiennya lalu diadmisi ("Rawat inapkan pasien"). */
    private function dirawatInap(Kunjungan $k): bool
    {
        return RawatInap::where('kunjungan_id', $k->id)->exists();
    }

    /** Playbook IGD bab 26–27. Rawat inap tidak punya kode cara keluar. */
    private function caraKeluarIgd(Kunjungan $k): array
    {
        $t = $k->triase;
        if ($t?->level === 0) {
            return ['reasonCode' => [['coding' => [['system' => 'http://snomed.info/sct', 'code' => '63238001', 'display' => 'Dead on arrival at hospital']]]]];
        }
        $hl7 = 'http://terminology.hl7.org/CodeSystem/discharge-disposition';
        $kemkes = 'http://terminology.kemkes.go.id/CodeSystem/discharge-disposition';
        $baris = match ($t?->disposisi) {
            'pulang' => [$hl7, 'home', 'Home'],
            'aps' => [$hl7, 'aadvice', 'Left against advice'],
            'rujuk' => [$hl7, 'other-hcf', 'Other healthcare facility'],
            // Playbook IGD v6.1 bab 26 (Tabel 32): Luka-luka (SNOMED 416462003) dan False emergency (TK000323)
            'luka' => ['http://snomed.info/sct', '416462003', 'Wound'],
            'false_emerg' => ['http://terminology.kemkes.go.id', 'TK000323', 'False emergency'], // Playbook menulis alamat dengan garis miring di ujung; sandbox menolaknya (Invalid coding system), bentuk tanpa garis miring diterima
            'meninggal' => $t->tiba_at->diffInHours($t->disposisi_at ?? now()) < 48
                ? [$kemkes, 'exp-lt48h', 'Meninggal < 48 jam'] : [$kemkes, 'exp-gt48h', 'Meninggal > 48 jam'],
            default => null,
        };

        return $baris ? ['hospitalization' => ['dischargeDisposition' => ['coding' => [['system' => $baris[0], 'code' => $baris[1], 'display' => $baris[2]]]]]] : [];
    }

    /**
     * Rencana tindak lanjut (Playbook bab 24–25, contoh Postman resmi "18. Rencana Tindak Lanjut"):
     * kontrol, atau rujukan keluar; rujukan rawat inap disertai Surat Perintah Rawat Inap.
     *
     * @return list<string> yang dilewati
     */
    private function kirimTindakLanjut(Kunjungan $k, array &$ids, array $subject, array $enc, array $dokter, string $location, Carbon $waktu): array
    {
        // IGD memakai keputusan akhir (disposisi), bukan tindak lanjut di layar pemeriksaan
        $rencana = $k->poli?->igd
            ? ['rawat_inap' => 'rawat_inap', 'rujuk' => 'rujuk'][$k->triase?->disposisi ?? ''] ?? null
            : ($this->dirawatInap($k) ? 'rawat_inap' : $k->pemeriksaan->tindak_lanjut);
        if (! in_array($rencana, ['kontrol', 'rujuk', 'rawat_inap'], true)) {
            return [];
        }
        $rujukan = $rencana === 'rujuk' ? $k->rujukan()->first() : null;
        if ($rencana === 'rujuk' && ! $rujukan?->tujuan_perawatan) {
            return ['rencana rujukan (belum dipilih rawat jalan / rawat inap)'];
        }

        $snomed = fn (string $code, string $display) => [['system' => 'http://snomed.info/sct', 'code' => $code, 'display' => $display]];
        $dasar = [
            'resourceType' => 'ServiceRequest',
            'status' => 'active',
            'subject' => $subject,
            'encounter' => $enc,
            'authoredOn' => $waktu->toIso8601String(),
            'requester' => $dokter,
            'performer' => [$dokter],
        ] + ($k->diagnosas->isEmpty() ? [] : ['reasonCode' => $k->diagnosas->sortBy(fn ($d) => $d->jenis === 'primer' ? 0 : 1)->values()
            ->map(fn ($d) => ['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $d->icd10->kode, 'display' => $d->icd10->namaResmi()]]])->all()]);
        $tanggal = ($rujukan ? $rujukan->tgl_est_rujuk : $k->pemeriksaan?->tanggal_kontrol)?->copy()->startOfDay()->toIso8601String();
        $inap = $rencana === 'rawat_inap' || $rujukan?->tujuan_perawatan === 'rawat_inap';
        [$kode, $nama] = match (true) {
            $inap => ['737481003', 'Inpatient care management'],
            $rujukan === null => ['185389009', 'Follow-up visit'],
            default => ['737492002', 'Outpatient care management'],
        };

        $kirim = ['tindak_lanjut' => [
            'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/servicerequest/'.$this->org(), 'value' => $k->no_registrasi.'-TL']],
            'intent' => 'original-order',
            'category' => [['coding' => $snomed('3457005', 'Patient referral')]],
            'code' => ['coding' => $snomed($kode, $nama)],
        ] + ($tanggal ? ['occurrenceDateTime' => $tanggal] : [])
          + ($rujukan
                // Tujuan diketik bebas: dikirim sebagai teks (bab 25, "Lain-lain")
                ? ['locationCode' => [['text' => implode(' · ', array_filter([$rujukan->nm_ppk, $rujukan->tujuanLabel()]))]]]
                : ['locationReference' => [['reference' => "Location/$location", 'display' => $k->poli->nama]]])];
        if ($inap) {
            $kategori = fn (string $code, string $display) => ['coding' => [['system' => 'http://terminology.kemkes.go.id', 'code' => $code, 'display' => $display]]];
            $kirim['spri'] = [
                'intent' => 'order',
                'category' => [$kategori('inpatient-admission', 'Admisi Rawat Inap')],
                'code' => $kategori('spri', 'Surat Perintah Rawat Inap'),
            ] + ($tanggal ? ['occurrencePeriod' => ['start' => $tanggal]] : []);
        }

        foreach ($kirim as $kunci => $body) {
            if (! empty($ids[$kunci])) {
                continue;
            }
            $res = $this->client->post('ServiceRequest', $dasar + $body, $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("Rencana tindak lanjut ($kunci): ".$res->error());
            }
            $ids[$kunci] = $res->id();
            $this->simpan($k, $ids);
        }

        return [];
    }

    /** @return array{0:Carbon,1:Carbon,2:Carbon} waktu tiba, mulai diperiksa, selesai */
    private function waktu(Kunjungan $k): array
    {
        $tiba = $k->created_at->copy();
        $mulai = ($k->dipanggil_at ?? $tiba)->copy()->max($tiba);
        $selesai = ($k->selesai_periksa_at ?? $k->pemeriksaan?->final_at ?? $mulai)->copy()->max($mulai);

        return [$tiba, $mulai, $selesai];
    }

    /** Tanda vital yang terisi. */
    private function vital(Kunjungan $k): array
    {
        $pm = $k->pemeriksaan;
        if (! $pm) {
            return [];
        }

        return collect([
            'sistol' => $pm->sistol, 'diastol' => $pm->diastol, 'nadi' => $pm->nadi, 'respirasi' => $pm->respirasi,
            'suhu' => $pm->suhu, 'spo2' => $pm->spo2, 'berat_badan' => $pm->berat_badan, 'tinggi_badan' => $pm->tinggi_badan,
        ])->filter(fn ($v) => $v !== null && $v !== '' && (float) $v > 0)->map(fn ($v) => $v + 0)->all();
    }
}
