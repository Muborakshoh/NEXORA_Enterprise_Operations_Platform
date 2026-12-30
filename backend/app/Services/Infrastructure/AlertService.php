<?php

namespace App\Services\Infrastructure;

use App\Models\InfrastructureAlert;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Opens an alert when a server or a service is reported down, and closes it when it is back. */
class AlertService
{
    /** Status => severity of the alert it opens; any other status closes it. */
    private const PROBLEMS = [
        'server' => ['offline' => 'critical', 'warning' => 'warning'],
        'service' => ['error' => 'critical', 'stopped' => 'warning'],
    ];

    public function statusChanged(Server|Service $resource): void
    {
        $type = $resource instanceof Server ? 'server' : 'service';
        $severity = self::PROBLEMS[$type][$resource->status] ?? null;

        $this->close($type, $resource->id);

        if ($severity !== null) {
            InfrastructureAlert::create([
                'organization_id' => $resource->organization_id,
                'type' => $type === 'server' ? 'health_check_failed' : 'service_down',
                'severity' => $severity,
                'title' => ucfirst($type)." {$resource->name} is {$resource->status}",
                'description' => "The status was changed to {$resource->status}.",
                'resource_type' => $type,
                'resource_id' => $resource->id,
                'resource_name' => $resource->name,
            ]);
        }
    }

    public function acknowledge(User $actor, InfrastructureAlert $alert): InfrastructureAlert
    {
        abort_if($alert->status !== 'active', 409, 'Only an active alert can be acknowledged.');
        $alert->update([
            'status' => 'acknowledged',
            'acknowledged' => true,
            'acknowledged_by' => $actor->id,
            'acknowledged_at' => now(),
        ]);

        return $alert;
    }

    public function resolve(InfrastructureAlert $alert): InfrastructureAlert
    {
        abort_if($alert->status === 'resolved', 409, 'The alert is already resolved.');
        $alert->update(['status' => 'resolved', 'resolved_at' => now()]);

        return $alert;
    }

    /** Saves the record and, if its status changed, opens or closes the alert with it. */
    public function save(Server|Service $resource): void
    {
        DB::transaction(function () use ($resource) {
            $changed = $resource->isDirty('status') || ! $resource->exists;
            $resource->save();
            if ($changed) {
                $this->statusChanged($resource);
            }
        });
    }

    /** A server takes its services with it. */
    public function delete(Server|Service $resource): void
    {
        DB::transaction(function () use ($resource) {
            if ($resource instanceof Server) {
                $resource->services()->get()->each($this->delete(...));
            }
            $this->close($resource instanceof Server ? 'server' : 'service', $resource->id);
            $resource->delete();
        });
    }

    private function close(string $type, string $id): void
    {
        InfrastructureAlert::where('resource_type', $type)
            ->where('resource_id', $id)
            ->where('status', '!=', 'resolved')
            ->update(['status' => 'resolved', 'resolved_at' => now()]);
    }
}
