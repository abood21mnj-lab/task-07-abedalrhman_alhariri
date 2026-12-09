<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreMedicalRecordRequest;
use App\Http\Requests\Api\UpdateMedicalRecordRequest;
use App\Http\Resources\Api\MedicalRecordResource;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use Illuminate\Support\Facades\Gate;

class MedicalRecordController extends Controller
{
    public function show(MedicalRecord $medicalRecord): MedicalRecordResource
    {
        Gate::authorize('view', $medicalRecord);

        return new MedicalRecordResource($medicalRecord);
    }

    public function store(StoreMedicalRecordRequest $request): MedicalRecordResource
    {
        $appointment = Appointment::query()->findOrFail($request->integer('appointment_id'));
        Gate::authorize('create', [MedicalRecord::class, $appointment]);
        $dentist = $request->user()->dentist;
        abort_if($dentist === null, 403);

        $record = MedicalRecord::query()->create([
            ...$request->safe()->only(['appointment_id', 'diagnosis', 'prescriptions']),
            'dentist_id' => $dentist->id,
        ]);

        return new MedicalRecordResource($record);
    }

    public function update(UpdateMedicalRecordRequest $request, MedicalRecord $medicalRecord): MedicalRecordResource
    {
        Gate::authorize('update', $medicalRecord);
        $medicalRecord->update($request->validated());

        return new MedicalRecordResource($medicalRecord);
    }
}
