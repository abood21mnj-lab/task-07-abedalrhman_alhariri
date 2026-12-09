<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreDentistRequest;
use App\Http\Resources\Api\DentistResource;
use App\Models\Dentist;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class DentistController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return DentistResource::collection(
            Dentist::query()->with(['user', 'specialties', 'schedules'])->orderBy('id')->paginate()
        );
    }

    public function store(StoreDentistRequest $request): DentistResource
    {
        $dentist = DB::transaction(function () use ($request): Dentist {
            $user = User::query()->findOrFail($request->integer('user_id'));
            abort_unless($user->hasRole('Dentist'), 422, 'The selected user must have the Dentist role.');
            $dentist = Dentist::query()->create($request->safe()->only(['user_id', 'appointment_duration_minutes']));
            $dentist->specialties()->sync($request->validated('specialty_ids'));

            return $dentist;
        });

        return new DentistResource($dentist->load(['user', 'specialties', 'schedules']));
    }

    public function show(Dentist $dentist): DentistResource
    {
        return new DentistResource($dentist->load(['user', 'specialties', 'schedules']));
    }

    public function update(StoreDentistRequest $request, Dentist $dentist): DentistResource
    {
        $dentist = DB::transaction(function () use ($request, $dentist): Dentist {
            $lockedDentist = Dentist::query()->lockForUpdate()->findOrFail($dentist->getKey());
            $duration = $request->integer('appointment_duration_minutes');
            if ($duration !== $lockedDentist->appointment_duration_minutes && $lockedDentist->appointments()
                ->where('starts_at', '>', now())
                ->whereNotIn('status', ['cancelled'])
                ->exists()) {
                abort(409, 'Appointment duration cannot change while future appointments exist.');
            }

            $lockedDentist->update($request->safe()->only(['user_id', 'appointment_duration_minutes']));
            $lockedDentist->specialties()->sync($request->validated('specialty_ids'));

            return $lockedDentist;
        }, attempts: 3);

        return new DentistResource($dentist->load(['user', 'specialties', 'schedules']));
    }

    public function destroy(Dentist $dentist): Response
    {
        abort_unless(auth('api')->user()->can('manage clinic'), 403);
        abort_if($dentist->appointments()->exists(), 409, 'Dentists with appointments cannot be deleted.');
        $dentist->delete();

        return response()->noContent();
    }
}
