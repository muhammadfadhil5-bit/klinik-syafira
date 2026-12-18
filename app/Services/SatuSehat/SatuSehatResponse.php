<?php

namespace App\Services\SatuSehat;

class SatuSehatResponse
{
    public function __construct(public int $http, public ?array $data, public string $raw) {}

    public function ok(): bool
    {
        return $this->http >= 200 && $this->http < 300 && ($this->data['success'] ?? true) !== false;
    }

    public function id(): ?string
    {
        return $this->data['id'] ?? null;
    }

    /** Pesan galat dari OperationOutcome FHIR. */
    public function error(): string
    {
        $issues = collect($this->data['issue'] ?? [])->map(fn ($i) => $i['details']['text'] ?? $i['diagnostics'] ?? $i['code'] ?? null)->filter();
        if ($issues->isNotEmpty()) {
            return $issues->join('; ');
        }
        // Format API SSRME: {message}, {data: "wrong organization"}, atau {fault: {faultstring}}
        $pesan = $this->data['message'] ?? (is_string($this->data['data'] ?? null) ? $this->data['data'] : null) ?? $this->data['fault']['faultstring'] ?? null;

        return $pesan !== null ? trim((string) $pesan) : 'HTTP '.$this->http;
    }

    /** Daftar resource dari Bundle searchset. */
    public function entries(): array
    {
        return collect($this->data['entry'] ?? [])->pluck('resource')->filter()->values()->all();
    }
}
