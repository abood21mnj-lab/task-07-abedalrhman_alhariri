<?php

namespace Tests\Concerns;

use App\Models\User;

trait AuthenticatesApiUsers
{
    protected function actingAsApi(User $user): static
    {
        return $this->withToken((string) auth('api')->login($user));
    }
}
