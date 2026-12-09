<?php

namespace App\Services\Bpjs;

final class PcareResponse
{
    public function __construct(
        public readonly int $http,
        public readonly int $code,
        public readonly ?string $message,
        public readonly mixed $data,
        public readonly string $raw,
    ) {}

    public function ok(): bool
    {
        return $this->http < 400 && in_array($this->code, [200, 201], true);
    }

    /** Pesan galat yang ramah dibaca, menggabungkan metaData.message dan daftar {field, message}. */
    public function error(): string
    {
        $detail = collect(is_array($this->data) ? (array_is_list($this->data) ? $this->data : [$this->data]) : [])
            ->filter(fn ($e) => is_array($e) && isset($e['message']))
            ->map(fn ($e) => isset($e['field']) && $e['field'] !== '' ? "{$e['field']}: {$e['message']}" : $e['message'])
            ->join('; ');

        $msg = trim(($this->message ?: "HTTP {$this->http}").($detail ? " — $detail" : ''));
        return "[{$this->code}] $msg";
    }

    /** Ambil nilai {field: $field, message: nilai} dari respons tulis PCare (objek atau daftar). */
    public function field(string $field): ?string
    {
        $items = is_array($this->data) ? (array_is_list($this->data) ? $this->data : [$this->data]) : [];
        foreach ($items as $i) {
            if (is_array($i) && ($i['field'] ?? null) === $field) return (string) $i['message'];
        }
        return null;
    }
}
