<?php

namespace App\Models;

use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class SatuSehatLog extends Model
{
    use MilikOutlet;

    public const UPDATED_AT = null;
    protected $table = 'satusehat_logs';
    protected $fillable = ['outlet_id', 'mode', 'method', 'endpoint', 'request', 'http_status', 'message', 'response', 'duration_ms', 'kunjungan_id', 'rawat_inap_id', 'user_id'];

    public function rawatInap() { return $this->belongsTo(RawatInap::class); }

    public function kunjungan() { return $this->belongsTo(Kunjungan::class); }

    public function sukses(): bool { return $this->http_status !== null && $this->http_status < 300; }
}
