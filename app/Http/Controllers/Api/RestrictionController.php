<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientBookingRestriction;
use App\Services\AppointmentLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestrictionController extends Controller
{
    public function lift(
        Request $request,
        Patient $patient,
        PatientBookingRestriction $restriction,
        AppointmentLifecycleService $lifecycle
    ): JsonResponse {
        abort_unless($restriction->patient_id === $patient->id, 404);
        $lifecycle->liftRestriction($restriction, $request->user());

        return response()->json(['message' => 'The active booking restriction was removed.']);
    }
}
