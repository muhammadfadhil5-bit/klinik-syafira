<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu sesi terapi dalam program fisioterapi (satu kunjungan unit fisioterapi). */
class FisioSesi extends Model
{
    use HasGlobalId;

    protected $fillable = ['fisio_program_id', 'kunjungan_id', 'sesi_ke', 'waktu', 'vas_sebelum', 'vas_sesudah', 'catatan', 'fisioterapis_id'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(FisioProgram::class, 'fisio_program_id');
    }

    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function fisioterapis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fisioterapis_id');
    }
}
