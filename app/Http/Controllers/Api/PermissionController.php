<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StorePermissionRequest;
use App\Http\Resources\Api\PermissionResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    private const ESSENTIAL_ADMIN_PERMISSIONS = [
        'manage clinic',
        'manage roles',
        'manage permissions',
        'manage users',
        'manage appointments',
        'manage restrictions',
    ];

    public function index(): AnonymousResourceCollection
    {
        return PermissionResource::collection(Permission::query()->where('guard_name', 'api')->orderBy('name')->paginate());
    }

    public function store(StorePermissionRequest $request): PermissionResource
    {
        return new PermissionResource(Permission::query()->create([
            'name' => $request->validated('name'),
            'guard_name' => 'api',
        ]));
    }

    public function destroy(Permission $permission): Response
    {
        abort_unless(auth('api')->user()->hasRole('Administrator'), 403);
        abort_if(in_array($permission->name, self::ESSENTIAL_ADMIN_PERMISSIONS, true), 409);
        $permission->delete();

        return response()->noContent();
    }
}
