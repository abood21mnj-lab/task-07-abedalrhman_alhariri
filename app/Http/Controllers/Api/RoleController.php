<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreRoleRequest;
use App\Http\Requests\Api\SyncRolePermissionsRequest;
use App\Http\Requests\Api\SyncUserRolesRequest;
use App\Http\Resources\Api\RoleResource;
use App\Http\Resources\Api\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    private const ESSENTIAL_ADMIN_PERMISSIONS = [
        'manage clinic',
        'manage roles',
        'manage permissions',
        'manage users',
        'manage appointments',
        'manage restrictions',
    ];

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => RoleResource::collection(Role::query()->where('guard_name', 'api')->with('permissions')->get()),
        ]);
    }

    public function store(StoreRoleRequest $request): RoleResource
    {
        $role = Role::query()->create(['name' => $request->validated('name'), 'guard_name' => 'api']);
        if ($request->filled('permissions')) {
            $role->syncPermissions(Permission::query()->whereIn('name', $request->validated('permissions'))->get());
        }

        return new RoleResource($role->load('permissions'));
    }

    public function assignPermissions(SyncRolePermissionsRequest $request, Role $role): RoleResource
    {
        abort_unless($role->guard_name === 'api', 404);
        $validated = $request->validated();
        if ($role->name === 'Administrator') {
            abort_if(
                array_diff(self::ESSENTIAL_ADMIN_PERMISSIONS, $validated['permissions']) !== [],
                409,
                'Essential administrator permissions cannot be removed.',
            );
        }
        $role->syncPermissions($validated['permissions']);

        return new RoleResource($role->load('permissions'));
    }

    public function grantPermission(Request $request, Role $role, Permission $permission): RoleResource
    {
        abort_unless($request->user()->hasRole('Administrator'), 403);
        abort_unless($role->guard_name === 'api' && $permission->guard_name === 'api', 404);
        $role->givePermissionTo($permission);

        return new RoleResource($role->load('permissions'));
    }

    public function revokePermission(Request $request, Role $role, Permission $permission): RoleResource
    {
        abort_unless($request->user()->hasRole('Administrator'), 403);
        abort_unless($role->guard_name === 'api' && $permission->guard_name === 'api', 404);
        if ($role->name === 'Administrator'
            && in_array($permission->name, self::ESSENTIAL_ADMIN_PERMISSIONS, true)) {
            abort(409, 'Essential administrator permissions cannot be removed.');
        }
        $role->revokePermissionTo($permission);

        return new RoleResource($role->load('permissions'));
    }

    public function assignUserRoles(SyncUserRolesRequest $request, User $user): JsonResponse
    {
        $validated = $request->validated();

        if ($user->is_main_admin && ! in_array('Administrator', $validated['roles'], true)) {
            abort(409, 'The main administrator must retain the Administrator role.');
        }

        $user->syncRoles($validated['roles']);

        return response()->json(['data' => new UserResource($user->load(['patient', 'dentist']))]);
    }

    public function removeUserRole(Request $request, User $user, Role $role): JsonResponse
    {
        abort_unless($request->user()->hasRole('Administrator'), 403);
        abort_unless($role->guard_name === 'api', 404);
        abort_if($user->is_main_admin && $role->name === 'Administrator', 409, 'The main administrator role cannot be removed.');
        $user->removeRole($role);

        return response()->json(['data' => new UserResource($user->load(['patient', 'dentist']))]);
    }

    public function destroy(Role $role): JsonResponse
    {
        abort_unless(auth('api')->user()->hasRole('Administrator'), 403);
        abort_unless($role->guard_name === 'api', 404);
        abort_if(in_array($role->name, ['Administrator', 'Receptionist', 'Dentist', 'Patient'], true), 409);
        $role->delete();

        return response()->json(['message' => 'Role deleted.']);
    }
}
