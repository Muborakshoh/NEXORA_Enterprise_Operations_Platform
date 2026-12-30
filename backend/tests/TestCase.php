<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Boots the app and refuses to run against anything but the dedicated test database. */
    public function createApplication(): Application
    {
        $app = require __DIR__ . '/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        if (config('database.connections.pgsql.database') !== 'nexora_test') {
            throw new RuntimeException('Refusing to run tests: the database must be nexora_test.');
        }

        return $app;
    }

    protected function createOrganization(string $name = 'Acme'): Organization
    {
        return Organization::create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(8))]);
    }

    protected function createUser(?Organization $organization = null, ?Role $role = Role::Owner, array $attributes = []): User
    {
        $organization ??= $this->createOrganization();

        $user = User::create($attributes + [
            'name' => 'User of '.$organization->name,
            'email' => Str::lower(Str::random(12)).'@example.test',
            'password' => 'Password123',
            'organization_id' => $organization->id,
        ]);

        if ($role) {
            Membership::create(['organization_id' => $organization->id, 'user_id' => $user->id, 'role' => $role]);
        }

        return $user;
    }
}
