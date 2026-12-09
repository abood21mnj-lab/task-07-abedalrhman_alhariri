<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AvailabilityRequest;
use App\Models\Dentist;
use App\Models\Specialty;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
    public function show(AvailabilityRequest $request, Dentist $dentist, BookingService $bookings): JsonResponse
    {
        $validated = $request->validated();
        $specialty = Specialty::query()->findOrFail($validated['specialty_id']);

        return response()->json([
            'data' => $bookings->availableSlots($dentist, $validated['date'], $specialty),
        ]);
    }
}
