<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class RmeAddendum extends Model
{
    use HasGlobalId;

    protected $table = 'rme_addendums';
    protected $fillable = ['pemeriksaan_id', 'user_id', 'isi', 'alasan'];

    public function pemeriksaan() { return $this->belongsTo(Pemeriksaan::class); }
    public function user() { return $this->belongsTo(User::class); }
}
