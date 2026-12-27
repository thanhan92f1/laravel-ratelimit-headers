<?php

namespace LaravelRateLimitHeaders\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A user that never touches the database: tests only need an identifier.
 */
class User extends Authenticatable
{
    protected $guarded = [];

    public static function withId(int $id): self
    {
        $user = new self(['id' => $id]);
        $user->exists = true;

        return $user;
    }
}
