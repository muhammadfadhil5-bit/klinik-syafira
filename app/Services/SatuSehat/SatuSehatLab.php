<?php

namespace App\Services\SatuSehat;

use App\Models\Kunjungan;
use App\Models\OrderPenunjang;
use App\Models\OrderPenunjangItem;
use Carbon\Carbon;

/**
 * Hasil laboratorium: ServiceRequest → Specimen → Observation → DiagnosticReport.
 * Pemeriksaan berkode panel (tindakans.loinc) dikirim sebagai satu permintaan; tanpa itu satu permintaan per parameter.
 * ID disimpan di order_penunjangs.ss_resources sehingga kirim ulang tidak membuat data dobel.
 */
class SatuSehatLab
{
    /** Jenis sampel (lampiran Rujukan Spesimen SATUSEHAT). Serum diambil sebagai darah. */
    public const SPESIMEN = ['darah' => ['119297000', 'Blood specimen'], 'urine' => ['122575003', 'Urine specimen']];

    /** Satuan aplikasi → kode UCUM. */
    private const UCUM = ['10³/µL' => '10*3/uL', '10⁶/µL' => '10*6/uL', '/LPB' => '/[HPF]'];

    public function __construct(private SatuSehatClient $client) {}

    /**
     * @param  array<string, mixed>  $ref  subject, encounter, practitioner
     * @return list<string> pemeriksaan yang dilewati
     */
    public function kirim(Kunjungan $k, array $ref): array
    {
        $lewati = [];
        $orders = OrderPenunjang::where('kunjungan_id', $k->id)->jenis('lab')->where('status', 'selesai')->with('items.tindakan.parameters')->get();
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $t = $item->tindakan;
                $hasil = collect($item->hasil['parameter'] ?? [])->keyBy('id');
                $berkode = $t->parameters->filter(fn ($p) => $p->loinc && filled($hasil[$p->id]['nilai'] ?? null));
                if (! isset(self::SPESIMEN[$t->spesimen]) || $berkode->isEmpty()) {
                    $lewati[] = "lab {$t->nama} (kode LOINC / jenis sampel belum diisi)";

                    continue;
                }
                if ($berkode->count() < $t->parameters->count()) {
                    $lewati[] = "sebagian parameter lab {$t->nama} (tanpa kode LOINC)";
                }
                $grup = $t->loinc
                    ? [(string) $item->id => [$t->loinc, $t->nama, $berkode]]
                    : $berkode->mapWithKeys(fn ($p) => ["{$item->id}-{$p->id}" => [$p->loinc, $p->nama, collect([$p])]])->all();
                foreach ($grup as $kunci => [$loinc, $nama, $parameter]) {
                    $this->grup($k, $order, $item, (string) $kunci, $loinc, $nama, $parameter, $hasil, $ref);
                }
            }
        }

        return $lewati;
    }

    private function grup(Kunjungan $k, OrderPenunjang $order, OrderPenunjangItem $item, string $kunci, string $loinc, string $nama, $parameter, $hasil, array $ref): void
    {
        $org = $this->client->orgId();
        $pengenal = fn (string $jenis, string $nilai) => [['system' => "http://sys-ids.kemkes.go.id/$jenis/$org", 'value' => $nilai]];
        $no = "{$order->no_order}-{$kunci}";
        $kode = ['coding' => [['system' => 'http://loinc.org', 'code' => $loinc, 'display' => $nama]]];
        $organisasi = ['reference' => "Organization/$org"];
        $ambil = Carbon::parse($order->diproses_at ?? $order->created_at)->toIso8601String();
        $terbit = Carbon::parse($order->selesai_at)->toIso8601String();

        $sr = $this->sekali($k, $order, "$kunci.service_request", 'ServiceRequest', [
            'identifier' => $pengenal('servicerequest', $no),
            'status' => 'completed',
            'intent' => 'original-order',
            'category' => [['coding' => [['system' => 'http://snomed.info/sct', 'code' => '108252007', 'display' => 'Laboratory procedure']]]],
            'code' => $kode,
            'subject' => $ref['subject'],
            'encounter' => $ref['encounter'],
            'authoredOn' => $order->created_at->toIso8601String(),
            'requester' => $ref['practitioner'],
            'performer' => [$organisasi],
        ]);
        [$sampel, $sampelNama] = self::SPESIMEN[$item->tindakan->spesimen];
        $sp = $this->sekali($k, $order, "$kunci.specimen", 'Specimen', [
            'identifier' => $pengenal('specimen', $no),
            'status' => 'available',
            'type' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => $sampel, 'display' => $sampelNama]]],
            'subject' => $ref['subject'],
            'request' => [['reference' => "ServiceRequest/$sr"]],
            'collection' => ['collectedDateTime' => $ambil],
            'receivedTime' => $ambil,
        ]);

        $observasi = [];
        foreach ($parameter as $p) {
            $h = $hasil[$p->id];
            $body = [
                'identifier' => $pengenal('observation', "$no-{$p->id}"),
                'status' => 'final',
                'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'laboratory', 'display' => 'Laboratory']]]],
                'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => $p->loinc, 'display' => $p->nama]]],
                'subject' => $ref['subject'],
                'encounter' => $ref['encounter'],
                'effectiveDateTime' => $ambil,
                'issued' => $terbit,
                'performer' => [$ref['practitioner']],
                'specimen' => ['reference' => "Specimen/$sp"],
                'basedOn' => [['reference' => "ServiceRequest/$sr"]],
            ] + $this->nilai((string) $h['nilai'], $p->satuan);
            $batas = array_filter(['low' => $p->rujukan_min, 'high' => $p->rujukan_max], fn ($v) => $v !== null);
            if ($batas) {
                $body['referenceRange'] = [array_map(fn ($v) => $this->kuantitas($v, $p->satuan), $batas)];
            } elseif ($p->rujukan_teks) {
                $body['referenceRange'] = [['text' => $p->rujukan_teks]];
            }
            if (! empty($h['flag'])) {
                $body['interpretation'] = [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-ObservationInterpretation', 'code' => $h['flag'], 'display' => $h['flag'] === 'H' ? 'High' : 'Low']]]];
            }
            $observasi[] = ['reference' => 'Observation/'.$this->sekali($k, $order, "$kunci.observation_{$p->id}", 'Observation', $body)];
        }

        $this->sekali($k, $order, "$kunci.diagnostic_report", 'DiagnosticReport', [
            'identifier' => [['system' => "http://sys-ids.kemkes.go.id/diagnostic/$org/lab", 'value' => $no]],
            'status' => 'final',
            'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v2-0074', 'code' => 'LAB', 'display' => 'Laboratory']]]],
            'code' => $kode,
            'subject' => $ref['subject'],
            'encounter' => $ref['encounter'],
            'effectiveDateTime' => $ambil,
            'issued' => $terbit,
            'performer' => [$organisasi],
            'result' => $observasi,
            'specimen' => [['reference' => "Specimen/$sp"]],
            'basedOn' => [['reference' => "ServiceRequest/$sr"]],
        ]);
    }

    /** Kirim satu resource bila belum pernah, simpan id-nya di order. */
    private function sekali(Kunjungan $k, OrderPenunjang $order, string $kunci, string $resource, array $body): string
    {
        $ids = $order->ss_resources ?? [];
        if (! empty($ids[$kunci])) {
            return $ids[$kunci];
        }
        $res = $this->client->post($resource, ['resourceType' => $resource] + $body, $k->id);
        if (! $res->ok() || ! $res->id()) {
            throw new SatuSehatException("Lab {$order->no_order} $resource: ".$res->error());
        }
        $order->update(['ss_resources' => $ids + [$kunci => $res->id()]]);

        return $res->id();
    }

    private function nilai(string $nilai, ?string $satuan): array
    {
        $angka = str_replace(',', '.', trim($nilai));

        return is_numeric($angka) ? ['valueQuantity' => $this->kuantitas((float) $angka, $satuan)] : ['valueString' => $nilai];
    }

    private function kuantitas(float $nilai, ?string $satuan): array
    {
        return ['value' => $nilai] + ($satuan ? ['unit' => $satuan, 'system' => 'http://unitsofmeasure.org', 'code' => self::UCUM[$satuan] ?? $satuan] : []);
    }
}
