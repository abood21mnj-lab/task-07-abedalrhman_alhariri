<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreScheduleRequest;
use App\Models\Dentist;
use App\Models\DentistWorkingSchedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ScheduleController extends Controller
{
    public function index(Dentist $dentist): JsonResponse
    {
        return response()->json(['data' => $dentist->schedules()->orderBy('weekday')->orderBy('starts_at')->get()]);
    }

    public function store(StoreScheduleRequest $request, Dentist $dentist): JsonResponse
    {
        return $this->save($request, $dentist, new DentistWorkingSchedule);
    }

    public function update(StoreScheduleRequest $request, Dentist $dentist, DentistWorkingSchedule $schedule): JsonResponse
    {
        abort_unless($schedule->dentist_id === $dentist->id, 404);

        return $this->save($request, $dentist, $schedule);
    }

    private function save(
        StoreScheduleRequest $request,
        Dentist $dentist,
        DentistWorkingSchedule $schedule
    ): JsonResponse {
        $schedule = DB::transaction(function () use ($request, $dentist, $schedule): DentistWorkingSchedule {
            $lockedDentist = Dentist::query()->lockForUpdate()->findOrFail($dentist->getKey());
            $start = $request->validated('starts_at').':00';
            $end = $request->validated('ends_at').':00';
            $overlap = $lockedDentist->schedules()
                ->whereKeyNot($schedule->exists ? $schedule->id : 0)
                ->where('weekday', $request->integer('weekday'))
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->exists();
            abort_if($overlap, 422, 'Working intervals cannot overlap.');

            $schedule->fill($request->validated());
            $schedule->dentist()->associate($lockedDentist);
            $proposedSchedules = $lockedDentist->schedules()
                ->whereKeyNot($schedule->exists ? $schedule->id : 0)
                ->get();
            $proposedSchedules->push($schedule);
            $this->ensureNoFutureBookingConflicts($lockedDentist, $proposedSchedules);
            $schedule->save();

            return $schedule;
        }, attempts: 3);

        return response()->json(['data' => $schedule], $schedule->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Dentist $dentist, DentistWorkingSchedule $schedule): Response
    {
        abort_unless($schedule->dentist_id === $dentist->id, 404);
        DB::transaction(function () use ($dentist, $schedule): void {
            $lockedDentist = Dentist::query()->lockForUpdate()->findOrFail($dentist->getKey());
            $remaining = $lockedDentist->schedules()->whereKeyNot($schedule->id)->get();
            $this->ensureNoFutureBookingConflicts($lockedDentist, $remaining);
            $schedule->delete();
        }, attempts: 3);

        return response()->noContent();
    }

    private function ensureNoFutureBookingConflicts(Dentist $dentist, Collection $schedules): void
    {
        $appointments = $dentist->appointments()
            ->where('starts_at', '>', now())
            ->whereNotIn('status', ['cancelled'])
            ->get();

        foreach ($appointments as $appointment) {
            $localStart = Carbon::parse($appointment->starts_at)->timezone(config('app.clinic_timezone', 'UTC'));
            $localEnd = Carbon::parse($appointment->ends_at)->timezone(config('app.clinic_timezone', 'UTC'));
            $covered = $schedules->contains(fn (DentistWorkingSchedule $interval): bool => $interval->weekday === $localStart->dayOfWeek
                && $interval->starts_at <= $localStart->format('H:i:s')
                && $interval->ends_at >= $localEnd->format('H:i:s')
            );

            abort_unless($covered, 409, 'The schedule interval cannot be removed while future appointments depend on it.');
        }
    }
}
