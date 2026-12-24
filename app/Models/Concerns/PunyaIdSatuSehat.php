<?php

namespace App\Models\Concerns;

use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Database\Eloquent\Builder;

/**
 * ID dari SATUSEHAT (IHS / Location) dicatat bersama mode asalnya (kolom ss_mode). Saat mode produksi,
 * ID dari uji coba atau yang tidak tercatat asalnya dianggap belum ada.
 */
trait PunyaIdSatuSehat
{
    public static function bootPunyaIdSatuSehat(): void
    {
        static::saving(function ($model) {
            $kolom = $model->kolomIdSatuSehat();
            if ($model->isDirty($kolom) && ! $model->isDirty('ss_mode')) {
                $model->ss_mode = $model->{$kolom} ? app(SatuSehatClient::class)->mode() : null;
            }
        });
    }

    abstract public function kolomIdSatuSehat(): string;

    public function idSatuSehat(): ?string
    {
        if (app(SatuSehatClient::class)->mode() === 'prod' && $this->ss_mode !== 'prod') {
            return null;
        }

        return $this->{$this->kolomIdSatuSehat()} ?: null;
    }

    public function simpanIdSatuSehat(string $id): void
    {
        $this->forceFill([$this->kolomIdSatuSehat() => $id, 'ss_mode' => app(SatuSehatClient::class)->mode()])->save();
    }

    public function scopeBelumPunyaIdSatuSehat(Builder $query): void
    {
        $kolom = $this->kolomIdSatuSehat();
        $query->where(function (Builder $q) use ($kolom) {
            $q->whereNull($kolom);
            if (app(SatuSehatClient::class)->mode() === 'prod') {
                $q->orWhereNull('ss_mode')->orWhere('ss_mode', '!=', 'prod');
            }
        });
    }
}
