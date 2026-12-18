<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function actingAsKader(array $attributes = []): User
    {
        $kader = User::factory()->make(array_merge([
            'role' => 'kader',
            'is_active' => true,
        ], $attributes));

        Sanctum::actingAs($kader, ['kader']);

        return $kader;
    }
}
