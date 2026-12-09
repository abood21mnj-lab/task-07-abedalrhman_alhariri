<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SetUserActiveRequest;
use App\Http\Requests\Api\UpdateUserRequest;
use App\Http\Resources\Api\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        abort_unless(auth('api')->user()->hasRole('Administrator'), 403);

        return response()->json(['data' => UserResource::collection(User::query()->with(['roles', 'patient', 'dentist'])->paginate())]);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        abort_unless($request->user()->is($user) || $request->user()->hasRole('Administrator'), 403);

        $validated = $request->safe()->only(['name', 'email', 'password']);
        $user->update($validated);

        return new UserResource($user->load(['patient', 'dentist']));
    }

    public function setActive(SetUserActiveRequest $request, User $user): JsonResponse
    {
        $validated = $request->validated();
        abort_if($user->is_main_admin && ! $validated['is_active'], 409, 'The main administrator cannot be deactivated.');
        $user->is_active = $validated['is_active'];
        $user->save();

        return response()->json(['data' => new UserResource($user)]);
    }

    public function destroy(User $user): Response
    {
        abort_unless(auth('api')->user()->hasRole('Administrator'), 403);
        abort_if($user->is_main_admin, 409, 'The main administrator cannot be deleted.');
        abort_if(
            $user->patient?->appointments()->exists() || $user->dentist?->appointments()->exists(),
            409,
            'Users linked to appointments cannot be deleted.',
        );
        $user->delete();

        return response()->noContent();
    }
}
