<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SetUserActiveRequest;
use App\Http\Requests\Api\StoreUserRequest;
use App\Http\Requests\Api\UpdateUserRequest;
use App\Http\Resources\Api\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        $user = auth('api')->user();
        abort_unless($user->hasRole('Administrator') && $user->can('manage users'), 403);

        return response()->json(['data' => UserResource::collection(User::query()->with(['roles', 'patient', 'dentist'])->paginate())]);
    }

    public function show(User $user): UserResource
    {
        $administrator = auth('api')->user();
        abort_unless($administrator->hasRole('Administrator') && $administrator->can('manage users'), 403);

        return new UserResource($user->load(['patient', 'dentist']));
    }

    public function store(StoreUserRequest $request): UserResource
    {
        $user = User::query()->create([
            ...$request->safe()->only(['name', 'email']),
            'password' => Hash::make($request->validated('password')),
        ]);

        return new UserResource($user->load(['patient', 'dentist']));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $isAdministratorWithUserPermission = $request->user()->hasRole('Administrator')
            && $request->user()->can('manage users');
        abort_unless($request->user()->is($user) || $isAdministratorWithUserPermission, 403);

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
        $administrator = auth('api')->user();
        abort_unless($administrator->hasRole('Administrator') && $administrator->can('manage users'), 403);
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
