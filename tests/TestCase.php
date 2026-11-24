<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;
    protected function signInAsAdmin(?User $user = null): User
    {
        $user = $user ?? User::factory()->admin()->create();
        $this->actingAs($user);
        return $user;
    }

    protected function signInAsTeacher(?User $user = null): User
    {
        $user = $user ?? User::factory()->teacher()->create();
        $this->actingAs($user);
        return $user;
    }

    protected function signInAsStudent(?User $user = null): User
    {
        $user = $user ?? User::factory()->student()->create();
        $this->actingAs($user);
        return $user;
    }
}

abstract class Pest extends TestCase
{
}
