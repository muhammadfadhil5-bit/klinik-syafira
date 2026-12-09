<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class Icd10 extends Model
{
    use HasGlobalId;

    protected $table = 'icd10s';
    protected $fillable = ['kode', 'nama', 'non_spesialis'];
    protected $casts = ['non_spesialis' => 'boolean'];
}
