<?php

namespace App\Models;

use Database\Factories\DentistWorkingScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DentistWorkingSchedule extends Model
{
    /** @use HasFactory<DentistWorkingScheduleFactory> */
    use HasFactory;

    protected $fillable = ['dentist_id', 'weekday', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    public function dentist(): BelongsTo
    {
        return $this->belongsTo(Dentist::class);
    }
}
