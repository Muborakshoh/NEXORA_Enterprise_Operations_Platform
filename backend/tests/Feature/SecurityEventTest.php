<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityEventTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $name): User
    {
        $organization = Organization::create(['name' => $name, 'slug' => Str::slug($name)]);

        return User::create([
            'name' => 'User ' . $name,
            'email' => Str::lower($name) . '@example.test',
            'password' => 'Password123',
            'organization_id' => $organization->id,
        ]);
    }

    private function event(User $user, string $severity): void
    {
        SecurityEvent::create([
            'organization_id' => $user->organization_id,
            'type' => 'login_failed',
            'severity' => $severity,
            'title' => "Event {$severity}",
            'description' => 'Fixture',
            'source' => 'authentication',
            'ip_address' => '127.0.0.1',
        ]);
    }

    public function test_severity_filter_accepts_comma_separated_and_array_values(): void
    {
        $user = $this->tenant('Alpha');
        $other = $this->tenant('Bravo');
        foreach (['critical', 'high', 'low'] as $severity) {
            $this->event($user, $severity);
        }
        $this->event($other, 'critical');

        Sanctum::actingAs($user);

        foreach (['severity=critical,high', 'severity[]=critical&severity[]=high'] as $query) {
            $severities = collect($this->getJson("/api/v1/security/events?{$query}")->assertOk()->json('data.data'))
                ->pluck('severity')->sort()->values()->all();
            $this->assertSame(['critical', 'high'], $severities);
        }
    }
}
