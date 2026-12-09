<?php

namespace App\Models;

use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory;

    protected $fillable = ['user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function restrictions(): HasMany
    {
        return $this->hasMany(PatientBookingRestriction::class);
    }

    public function activeRestriction(): ?PatientBookingRestriction
    {
        return $this->restrictions()
            ->whereNull('lifted_at')
            ->where('ends_at', '>', now())
            ->latest('ends_at')
            ->first();
    }
}
