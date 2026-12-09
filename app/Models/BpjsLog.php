<?php

namespace App\Models;

use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class BpjsLog extends Model
{
    use MilikOutlet;

    public const UPDATED_AT = null;

    protected $fillable = ['outlet_id', 'mode', 'method', 'endpoint', 'request', 'http_status', 'meta_code', 'message', 'response', 'duration_ms', 'kunjungan_id', 'user_id'];
    protected $casts = ['request' => 'array'];

    public function kunjungan() { return $this->belongsTo(Kunjungan::class); }
    public function user() { return $this->belongsTo(User::class); }

    public function sukses(): bool
    {
        return in_array($this->meta_code, [200, 201], true) && ($this->http_status ?? 500) < 400;
    }
}
