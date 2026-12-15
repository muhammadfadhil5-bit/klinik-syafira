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

        if (str_contains($url, '/kfa-v2/')) {
            return [200, json_encode(['items' => ['data' => [['active_ingredients' => [['kfa_code' => '91000237', 'zat_aktif' => 'Amoxicillin']]]]]])];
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
                : (in_array($d['category'][0]['coding'][0]['code'] ?? '', ['problem-list-item', 'previous-condition', 'chief-complaint'], true)
                    ? (($d['code']['coding'][0]['system'] ?? '') !== 'http://snomed.info/sct' ? 'code harus SNOMED-CT' : null)
                    : (($d['code']['coding'][0]['system'] ?? '') !== 'http://hl7.org/fhir/sid/icd-10' ? 'code harus ICD-10' : null)),
            'Observation' => match (true) {
                ! str_starts_with($d['encounter']['reference'] ?? '', 'Encounter/') => 'encounter wajib',
                ! in_array($d['code']['coding'][0]['system'] ?? '', ['http://loinc.org', 'http://snomed.info/sct', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'http://terminology.kemkes.go.id'], true) => 'code harus LOINC / SNOMED-CT / clinical-term Kemenkes',
                empty($d['category'][0]['coding'][0]['code']) => 'category wajib',
                ! isset($d['valueQuantity']['value']) && ! isset($d['valueRatio']['numerator']['value']) && ! isset($d['valueInteger']) && ! isset($d['valueString']) && ! isset($d['valueBoolean']) && ! isset($d['valueCodeableConcept']) && empty($d['component']) && ! isset($d['valueDateTime']) => 'value[x] wajib',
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
                : (in_array($d['code']['coding'][0]['code'] ?? '', ['225390008'], true) || ($d['category']['coding'][0]['code'] ?? '') === '409073007' ? null
                : (($d['code']['coding'][0]['system'] ?? '') !== 'http://hl7.org/fhir/sid/icd-9-cm' ? 'code harus ICD-9-CM'
                : (! preg_match('/^\d{2}(\.\d{1,2})?$/', $d['code']['coding'][0]['code'] ?? '') ? 'kode ICD-9-CM tidak valid' : null))),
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
            'AllergyIntolerance' => match (true) {
                ! str_starts_with($d['patient']['reference'] ?? '', 'Patient/') => 'patient wajib',
                ! in_array($d['code']['coding'][0]['system'] ?? '', ['http://snomed.info/sct', 'http://sys-ids.kemkes.go.id/kfa'], true) => 'code harus SNOMED-CT / KFA',
                empty($d['category'][0]) => 'category wajib',
                default => null,
            },
            'CarePlan' => empty($d['title']) ? 'title wajib' : null,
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
