<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class FailedJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_job_is_stored(): void
    {
        $uuid = (string) Str::uuid();

        $this->app['queue.failer']->log(
            'rabbitmq',
            'default',
            json_encode(['uuid' => $uuid]),
            new RuntimeException('boom'),
        );

        $this->assertDatabaseHas('failed_jobs', ['uuid' => $uuid, 'queue' => 'default']);
    }
}
