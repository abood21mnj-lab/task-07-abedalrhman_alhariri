<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DentistResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user->name,
            'appointment_duration_minutes' => $this->appointment_duration_minutes,
            'specialties' => SpecialtyResource::collection($this->whenLoaded('specialties')),
            'schedules' => $this->whenLoaded('schedules'),
        ];
    }
}
