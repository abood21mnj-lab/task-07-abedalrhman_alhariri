<?php

namespace App\Http\Controllers\Api;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreAppointmentRequest;
use App\Http\Requests\Api\UpdateAppointmentStatusRequest;
use App\Http\Resources\Api\AppointmentResource;
use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Specialty;
use App\Services\AppointmentLifecycleService;
use App\Services\BookingService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class AppointmentController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $user = auth('api')->user();
        $query = Appointment::query()->with(['patient', 'dentist.user', 'specialty'])->latest('starts_at');

        if ($user->hasRole('Patient')) {
            $query->where('patient_id', $user->patient?->id ?? 0);
        } elseif ($user->hasRole('Dentist')) {
            $query->where('dentist_id', $user->dentist?->id ?? 0);
        } elseif (! $user->hasAnyRole(['Administrator', 'Receptionist'])) {
            abort(403);
        }

        return AppointmentResource::collection($query->paginate());
    }

    public function store(StoreAppointmentRequest $request, BookingService $bookings): AppointmentResource
    {
        $actor = $request->user();
        $patient = $actor->hasRole('Patient')
            ? $actor->patient
            : Patient::query()->findOrFail($request->integer('patient_id'));

        abort_if($patient === null, 422, 'Patient profile is required.');

        $appointment = $bookings->book(
            $actor,
            $patient,
            Dentist::query()->findOrFail($request->integer('dentist_id')),
            Specialty::query()->findOrFail($request->integer('specialty_id')),
            Carbon::parse($request->validated('starts_at')),
        );

        return new AppointmentResource($appointment);
    }

    public function show(Appointment $appointment): AppointmentResource
    {
        Gate::authorize('view', $appointment);

        return new AppointmentResource($appointment->load(['patient', 'dentist.user', 'specialty']));
    }

    public function transition(
        UpdateAppointmentStatusRequest $request,
        Appointment $appointment,
        AppointmentLifecycleService $lifecycle
    ): AppointmentResource {
        $target = AppointmentStatus::from($request->validated('status'));

        return new AppointmentResource($lifecycle->transition($request->user(), $appointment, $target));
    }

    public function destroy(Appointment $appointment, AppointmentLifecycleService $lifecycle): Response
    {
        $lifecycle->transition(auth('api')->user(), $appointment, AppointmentStatus::Cancelled);

        return response()->noContent();
    }
}
