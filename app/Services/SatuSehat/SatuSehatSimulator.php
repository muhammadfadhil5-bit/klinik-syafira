<?php

namespace App\Services\SatuSehat;

use Illuminate\Support\Str;

/**
 * Tiruan server SATUSEHAT untuk mode simulasi & pengujian.
 * Aturan uji: NIK pasien/praktisi berakhiran "0000" = tidak terdaftar di SATUSEHAT.
 * Validasi minimal mengikuti aturan referensi resource FHIR yang dipakai klinik.
 */
class SatuSehatSimulator
{
    public function __construct(private array $cfg) {}

    public function __invoke(string $method, string $url, array $headers, ?string $body, bool $form): array
    {
        if (str_contains($url, '/accesstoken')) {
            parse_str((string) $body, $f);
            if (($f['client_id'] ?? '') !== $this->cfg['client_id'] || ($f['client_secret'] ?? '') !== $this->cfg['client_secret']) {
                return [401, json_encode(['error' => 'invalid_client', 'error_description' => 'Client ID atau secret salah'])];
            }

            return [200, json_encode(['access_token' => 'sim-'.Str::random(32), 'token_type' => 'BearerToken', 'expires_in' => '3599', 'organization_name' => 'Klinik (simulasi)'])];
        }

        if (! str_starts_with($headers['Authorization'] ?? '', 'Bearer sim-')) {
            return [401, $this->outcome('Token tidak valid', 'login')];
        }

        if (str_contains($url, '/ssrme/')) {
            return $this->ssrme(Str::afterLast(Str::before($url, '?'), '/'), $body ? (array) json_decode($body, true) : []);
        }
        if (str_contains($url, '/kfa-v2/')) {
            return $this->kfa($url);
        }

        $path = Str::after($url, '/fhir-r4/v1/');
        $resource = Str::before(Str::before($path, '?'), '/');
        $data = $body ? json_decode($body, true) : null;

        if ($method === 'GET' && in_array($resource, ['Patient', 'Practitioner'], true)) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            $nik = Str::afterLast($q['identifier'] ?? '', '|');
            if (! preg_match('/^\d{16}$/', $nik) || str_ends_with($nik, '0000')) {
                return [200, json_encode(['resourceType' => 'Bundle', 'type' => 'searchset', 'total' => 0, 'entry' => []])];
            }
            $id = ($resource === 'Patient' ? 'P' : 'N').str_pad((string) (crc32($resource.$nik) % 100000000000), 11, '0', STR_PAD_LEFT);
            if ($resource === 'Practitioner' && str_ends_with($nik, '55')) {
                // Seperti sandbox: sebagian nakes ber-id UUID (36 karakter), bukan IHS Number pendek
                $id = substr(Str::uuid()->toString(), 0, 35).'a';
            }

            return [200, json_encode(['resourceType' => 'Bundle', 'type' => 'searchset', 'total' => 1, 'entry' => [[
                'resource' => ['resourceType' => $resource, 'id' => $id, 'identifier' => [['system' => 'https://fhir.kemkes.go.id/id/nik', 'value' => $nik]]],
            ]]])];
        }

        if (in_array($method, ['POST', 'PUT'], true)) {
            if (($data['resourceType'] ?? null) !== $resource) {
                return [400, $this->outcome("resourceType harus $resource")];
            }
            if ($err = $this->validasi($resource, $data)) {
                return [400, $this->outcome($err)];
            }
            $id = $method === 'PUT' ? Str::afterLast($path, '/') : (string) Str::uuid();

            return [$method === 'POST' ? 201 : 200, json_encode(['id' => $id, 'meta' => ['versionId' => (string) Str::uuid(), 'lastUpdated' => now()->toIso8601String()]] + $data)];
        }

        return [404, $this->outcome("Endpoint $method $resource tidak tersedia di simulator", 'not-found')];
    }

    /**
     * Tiruan SSRME (Juknis v2.0). Aturan uji: Patient ID berakhiran "9" = belum menyetujui (SHLink 403 CONSENT_REQUIRED)
     * kecuali akses darurat; Practitioner ID berakhiran "0" = tidak terdaftar di organisasi.
     *
     * @param  array<string, mixed>  $d
     * @return array{0:int,1:string}
     */
    private function ssrme(string $endpoint, array $d): array
    {
        $rid = 'sim-'.Str::random(10);
        foreach (['patient_id', 'patient_name', 'practitioner_id', 'practitioner_name', 'organization_id', 'organization_name'] as $k) {
            if (blank($d[$k] ?? null)) {
                return [400, json_encode(['success' => false, 'code' => 400, 'message' => "$k wajib diisi", 'request_id' => $rid])];
            }
        }
        if ($d['organization_id'] !== $this->cfg['org_id']) {
            return [400, json_encode(['success' => false, 'code' => 400, 'data' => 'wrong organization'])];
        }
        if (str_ends_with($d['practitioner_id'], '0')) {
            return [400, json_encode(['success' => false, 'code' => 400, 'message' => "practitioner dengan ID {$d['practitioner_id']} tidak terdaftar sebagai organization dengan ID {$d['organization_id']}", 'request_id' => $rid])];
        }
        $darurat = ($d['type_medical_summary'] ?? null) === 'EMERGENCY';
        $id = (string) Str::uuid();

        return match ($endpoint) {
            'chl' => [200, json_encode(['success' => true, 'code' => 200, 'message' => 'consent verification link created', 'data' => [
                'shlinkId' => $id, 'verificationUrl' => 'https://satusehat.kemkes.go.id/simulasi/consent/'.$id, 'expiredAt' => now()->addMinutes(30)->toIso8601String(),
            ], 'request_id' => $rid])],
            'shl' => ! $darurat && str_ends_with($d['patient_id'], '9')
                ? [403, json_encode(['success' => false, 'code' => 403, 'message' => 'consent required', 'data' => ['code' => 'CONSENT_REQUIRED'], 'request_id' => $rid])]
                : [200, json_encode(['success' => true, 'code' => 200, 'message' => 'national medical record created', 'data' => [
                    'consentId' => $id, 'expiredAt' => now()->addMinutes(15)->toIso8601String(), 'partial' => false,
                    'shlinkUrl' => 'https://satusehat.kemkes.go.id/simulasi/rekammedis/'.$id, 'warnings' => [],
                ], 'request_id' => $rid])],
            default => [404, json_encode(['success' => false, 'code' => 404, 'message' => 'endpoint tidak dikenal'])],
        };
    }

    /** Tiruan pencarian KFA: beberapa produk dengan zat aktif asli (kode KFA dari sandbox). */
    private function kfa(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $katalog = [
            ['93024281', 'Amoxicillin Trihydrate 125 mg/5 mL Sirup Kering', '91000237', 'Amoxicillin'],
            ['93011417', 'Phenoxymethyl Penicillin Potassium 500 mg Tablet', '91000490', 'Phenoxymethylpenicillin'],
            ['93027113', 'Procaine Benzylpenicillin 3.000.000 IU Serbuk Injeksi', '91000510', 'Penicillin G Procaine'],
            ['93012656', 'Sulfasalazine 500 mg Tablet Salut Enterik', '91001354', 'SULFASALAZINE'],
        ];
        $kata = mb_strtolower((string) ($q['keyword'] ?? ''));
        $data = collect($katalog)->filter(fn ($p) => $kata === '' || str_contains(mb_strtolower($p[1].' '.$p[3]), $kata))->values()
            ->map(fn ($p) => ['kfa_code' => $p[0], 'name' => $p[1], 'active' => true, 'active_ingredients' => [['kfa_code' => $p[2], 'zat_aktif' => $p[3], 'active' => true]]]);

        return [200, json_encode(['total' => $data->count(), 'page' => 1, 'size' => $data->count(), 'items' => ['data' => $data->all()]])];
    }

    private function validasi(string $resource, array $d): ?string
    {
        $org = 'Organization/'.$this->cfg['org_id'];

        return match ($resource) {
            'Location' => match (true) {
                ($d['managingOrganization']['reference'] ?? '') !== $org => 'managingOrganization harus '.$org,
                empty($d['name']) => 'name wajib',
                ($d['physicalType']['coding'][0]['code'] ?? '') === 'bd' && ! str_starts_with($d['partOf']['reference'] ?? '', 'Location/') => 'Location bed wajib partOf Location ruang',
                default => null,
            },
            'Encounter' => match (true) {
                ! str_starts_with($d['subject']['reference'] ?? '', 'Patient/') => 'subject Patient wajib',
                ! str_starts_with($d['participant'][0]['individual']['reference'] ?? '', 'Practitioner/') => 'participant Practitioner wajib',
                ! str_starts_with($d['location'][0]['location']['reference'] ?? '', 'Location/') => 'location wajib',
                ($d['serviceProvider']['reference'] ?? '') !== $org => 'serviceProvider tidak sesuai organisasi',
                empty($d['period']['start']) => 'period.start wajib',
                ($d['status'] ?? '') === 'finished' && empty($d['diagnosis']) => 'Encounter finished wajib memiliki diagnosis',
                ($d['class']['code'] ?? '') === 'IMP' && empty($d['hospitalization']['admitSource']) => 'Encounter rawat inap wajib hospitalization.admitSource',
                ($d['class']['code'] ?? '') === 'IMP' && ($d['status'] ?? '') === 'finished' && empty($d['hospitalization']['dischargeDisposition']) => 'Encounter rawat inap selesai wajib dischargeDisposition',
                ($d['class']['code'] ?? '') === 'IMP' && collect($d['location'] ?? [])->contains(fn ($l) => empty($l['period']['start'])) => 'location.period.start wajib untuk rawat inap',
                default => null,
            },
            'Condition' => ! str_starts_with($d['encounter']['reference'] ?? '', 'Encounter/') ? 'encounter wajib'
                : (($d['code']['coding'][0]['system'] ?? '') !== 'http://hl7.org/fhir/sid/icd-10' ? 'code harus ICD-10' : null),
            'Observation' => match (true) {
                ! str_starts_with($d['encounter']['reference'] ?? '', 'Encounter/') => 'encounter wajib',
                ! in_array($d['code']['coding'][0]['system'] ?? '', ['http://loinc.org', 'http://snomed.info/sct', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term'], true) => 'code harus LOINC / SNOMED-CT / clinical-term Kemenkes',
                empty($d['category'][0]['coding'][0]['code']) => 'category wajib',
                ! isset($d['valueQuantity']['value']) && ! isset($d['valueInteger']) && ! isset($d['valueBoolean']) && ! isset($d['valueCodeableConcept']) && ! isset($d['valueString']) => 'value[x] wajib',
                in_array($d['category'][0]['coding'][0]['code'] ?? '', ['laboratory', 'imaging'], true) && (empty($d['issued']) || empty($d['performer'])) => 'Element not found: Observation.issued / performer',
                isset($d['valueQuantity']['code']) && ! preg_match('/^[A-Za-z0-9\[\]\*\/\.%\^-]+$/', $d['valueQuantity']['code']) => "Code not found: '{$d['valueQuantity']['code']}' in system: http://unitsofmeasure.org",
                default => null,
            },
            'QuestionnaireResponse' => match (true) {
                ! str_starts_with($d['questionnaire'] ?? '', 'https://fhir.kemkes.go.id/Questionnaire/') => 'questionnaire wajib merujuk Questionnaire Kemenkes',
                ! str_starts_with($d['encounter']['reference'] ?? '', 'Encounter/') => 'encounter wajib',
                ! str_starts_with($d['subject']['reference'] ?? '', 'Patient/') => 'subject wajib',
                empty($d['item']) => 'item wajib',
                default => null,
            },
            'Procedure' => ! str_starts_with($d['encounter']['reference'] ?? '', 'Encounter/') ? 'encounter wajib'
                : (($d['code']['coding'][0]['system'] ?? '') !== 'http://hl7.org/fhir/sid/icd-9-cm' ? 'code harus ICD-9-CM'
                : (! preg_match('/^\d{2}(\.\d{1,2})?$/', $d['code']['coding'][0]['code'] ?? '') ? 'kode ICD-9-CM tidak valid' : null)),
            'Medication' => ($d['code']['coding'][0]['system'] ?? '') !== 'http://sys-ids.kemkes.go.id/kfa' ? 'code harus KFA'
                : (! preg_match('/^9\d{7}$/', $d['code']['coding'][0]['code'] ?? '') ? 'kode KFA tidak dikenal' : null),
            'MedicationRequest' => ! str_starts_with($d['medicationReference']['reference'] ?? '', 'Medication/') ? 'medicationReference wajib'
                : (! str_starts_with($d['encounter']['reference'] ?? '', 'Encounter/') ? 'encounter wajib'
                : (! str_starts_with($d['requester']['reference'] ?? '', 'Practitioner/') ? 'requester wajib' : null)),
            'Immunization' => match (true) {
                ! str_starts_with($d['patient']['reference'] ?? '', 'Patient/') => 'patient wajib',
                ! str_starts_with($d['encounter']['reference'] ?? '', 'Encounter/') => 'encounter wajib',
                ($d['vaccineCode']['coding'][0]['system'] ?? '') !== 'http://sys-ids.kemkes.go.id/kfa' => 'vaccineCode harus KFA',
                ! preg_match('/^9\d{7}$/', $d['vaccineCode']['coding'][0]['code'] ?? '') => 'kode KFA vaksin tidak dikenal',
                empty($d['lotNumber']) => 'lotNumber (nomor batch) wajib',
                empty($d['protocolApplied'][0]['doseNumberPositiveInt']) => 'protocolApplied.doseNumberPositiveInt wajib',
                empty($d['occurrenceDateTime']) => 'occurrenceDateTime wajib',
                default => null,
            },
            'CarePlan' => empty($d['title']) ? 'title wajib' : null,
            // Aturan berikut mengikuti penolakan nyata sandbox SATUSEHAT (uji 17-12-2026)
            'AllergyIntolerance' => match (true) {
                empty($d['code']['coding'][0]['code']) => 'Element not found: AllergyIntolerance.code',
                ! in_array($d['code']['coding'][0]['system'] ?? '', ['http://sys-ids.kemkes.go.id/kfa', 'http://snomed.info/sct'], true) => 'code harus KFA / SNOMED',
                ! str_starts_with($d['patient']['reference'] ?? '', 'Patient/') => 'patient wajib',
                default => null,
            },
            'ServiceRequest' => match (true) {
                ($d['code']['coding'][0]['system'] ?? '') !== 'http://loinc.org' => 'code harus LOINC',
                ! str_starts_with($d['requester']['reference'] ?? '', 'Practitioner/') => 'requester wajib',
                ! str_starts_with($d['encounter']['reference'] ?? '', 'Encounter/') => 'encounter wajib',
                default => null,
            },
            'Specimen' => ! str_starts_with($d['request'][0]['reference'] ?? '', 'ServiceRequest/') ? 'request ServiceRequest wajib' : null,
            'DiagnosticReport' => match (true) {
                ! str_starts_with($d['basedOn'][0]['reference'] ?? '', 'ServiceRequest/') => 'Reference is mandatory : DiagnosticReport.basedOn',
                empty($d['result']) => 'result wajib',
                default => null,
            },
            'MedicationDispense' => ! str_starts_with($d['authorizingPrescription'][0]['reference'] ?? '', 'MedicationRequest/') ? 'authorizingPrescription wajib'
                : (! str_starts_with($d['context']['reference'] ?? '', 'Encounter/') ? 'context Encounter wajib' : null),
            'Composition' => match (true) {
                ! str_starts_with($d['subject']['reference'] ?? '', 'Patient/') => 'subject wajib',
                ! str_starts_with($d['encounter']['reference'] ?? '', 'Encounter/') => 'encounter wajib',
                ! str_starts_with($d['author'][0]['reference'] ?? '', 'Practitioner/') => 'author wajib',
                ($d['type']['coding'][0]['system'] ?? '') !== 'http://loinc.org' => 'type harus LOINC',
                empty($d['section']) => 'section wajib',
                default => null,
            },
            default => null,
        };
    }

    private function outcome(string $text, string $code = 'invalid'): string
    {
        return json_encode(['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'error', 'code' => $code, 'details' => ['text' => $text]]]]);
    }
}
