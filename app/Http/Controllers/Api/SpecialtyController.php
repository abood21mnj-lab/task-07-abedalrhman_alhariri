<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreSpecialtyRequest;
use App\Http\Resources\Api\SpecialtyResource;
use App\Models\Specialty;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SpecialtyController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return SpecialtyResource::collection(Specialty::query()->where('is_active', true)->orderBy('name')->paginate());
    }

    public function store(StoreSpecialtyRequest $request): SpecialtyResource
    {
        return new SpecialtyResource(Specialty::query()->create($request->validated()));
    }

    public function show(Specialty $specialty): SpecialtyResource
    {
        return new SpecialtyResource($specialty);
    }

    public function update(StoreSpecialtyRequest $request, Specialty $specialty): SpecialtyResource
    {
        $specialty->update($request->safe()->only(['name', 'description', 'is_active']));

        return new SpecialtyResource($specialty);
    }

    public function destroy(Specialty $specialty): Response
    {
        abort_unless(auth('api')->user()->can('manage clinic'), 403);
        abort_if($specialty->appointments()->exists(), 409, 'Specialties with appointments cannot be deleted.');
        $specialty->delete();

        return response()->noContent();
    }
}
