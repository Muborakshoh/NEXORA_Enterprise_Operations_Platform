<?php

namespace Tests\Feature;

use App\Models\InfrastructureAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InfrastructureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->user = $this->createUser());
    }

    private function server(array $attributes = []): string
    {
        return $this->postJson('/api/v1/servers', $attributes + [
            'name' => 'web-1', 'hostname' => 'web-1', 'ip_address' => '192.0.2.1', 'os' => 'Debian', 'os_version' => '12',
            'provider' => 'hetzner', 'specs' => ['cpu_cores' => 2, 'ram_gb' => 4, 'disk_gb' => 40],
        ])->assertCreated()->json('data.id');
    }

    public function test_a_status_opens_and_closes_an_alert(): void
    {
        $id = $this->server();
        $this->assertSame(0, InfrastructureAlert::count());

        $this->putJson("/api/v1/servers/$id", ['status' => 'offline'])->assertOk();
        $this->putJson("/api/v1/servers/$id", ['name' => 'web-01', 'status' => 'offline'])->assertOk();
        $alert = $this->getJson('/api/v1/infrastructure-alerts')->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.alerts.0.severity', 'critical')->assertJsonPath('data.alerts.0.resource_id', $id)->json('data.alerts.0.id');

        $this->postJson("/api/v1/infrastructure-alerts/$alert/acknowledge")->assertOk()->assertJsonPath('data.acknowledged_by', $this->user->id);
        $this->postJson("/api/v1/infrastructure-alerts/$alert/acknowledge")->assertConflict();

        $this->putJson("/api/v1/servers/$id", ['status' => 'online'])->assertOk();
        $this->assertSame('resolved', InfrastructureAlert::sole()->status);
        $this->postJson("/api/v1/infrastructure-alerts/$alert/resolve")->assertConflict();
    }

    public function test_services_belong_to_a_server_and_go_with_it(): void
    {
        $server = $this->server();
        $service = $this->postJson('/api/v1/services', ['server_id' => $server, 'name' => 'nginx', 'type' => 'web', 'port' => 443])
            ->assertCreated()->assertJsonPath('data.status', 'unknown')->json('data.id');
        $this->putJson("/api/v1/services/$service", ['status' => 'error'])->assertOk();
        $this->getJson("/api/v1/servers/$server")->assertJsonPath('data.services_count', 1)->assertJsonPath('data.services.0.name', 'nginx');

        $this->deleteJson("/api/v1/servers/$server")->assertOk();
        $this->getJson("/api/v1/services/$service")->assertNotFound();
        $this->getJson('/api/v1/infrastructure-alerts?status=active')->assertJsonPath('data.total', 0);
    }

    public function test_wrong_values_are_rejected(): void
    {
        $this->postJson('/api/v1/servers', ['ip_address' => '999.1.1.1', 'specs' => []])
            ->assertJsonValidationErrors(['name', 'ip_address', 'specs']);
        $id = $this->server();
        $this->putJson("/api/v1/servers/$id", ['specs' => ['cpu_cores' => 4]])->assertJsonValidationErrors(['specs.ram_gb', 'specs.disk_gb']);
        $this->postJson('/api/v1/services', ['server_id' => $id, 'name' => 'x', 'type' => 'web', 'port' => 70000, 'health_check_url' => 'file:///etc/passwd'])
            ->assertJsonValidationErrors(['port', 'health_check_url']);
        Sanctum::actingAs($this->createUser());
        $this->postJson('/api/v1/services', ['server_id' => $id, 'name' => 'x', 'type' => 'web'])->assertJsonValidationErrors('server_id');
    }
}
