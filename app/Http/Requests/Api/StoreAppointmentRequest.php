<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['Patient', 'Receptionist', 'Administrator']) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'patient_id' => [
                Rule::requiredIf(fn (): bool => $this->user()?->hasAnyRole(['Receptionist', 'Administrator']) ?? false),
                Rule::prohibitedIf(fn (): bool => $this->user()?->hasRole('Patient') ?? false),
                'nullable',
                'integer',
                'exists:patients,id',
            ],
            'dentist_id' => ['required', 'integer', 'exists:dentists,id'],
            'specialty_id' => ['required', 'integer', 'exists:specialties,id'],
            'starts_at' => ['required', 'date'],
        ];
    }
}
