<?php

namespace Tests\Concerns;

use App\Models\User;
use Tymon\JWTAuth\JWTGuard;

trait AuthenticatesApiUsers
{
    protected function actingAsApi(User $user): static
    {
        /** @var JWTGuard $guard */
        $guard = auth('api');

        return $this->withToken($guard->login($user));
    }
}
