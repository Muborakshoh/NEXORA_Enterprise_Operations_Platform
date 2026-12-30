<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Server;
use App\Services\Infrastructure\AlertService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ServerController extends ResourceController
{
    protected string $model = Server::class;
    protected string $key = 'servers';
    protected array $search = ['name', 'hostname', 'ip_address'];
    protected array $filters = ['status', 'provider'];

    public function __construct(private readonly AlertService $alerts) {}

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'name' => 'required|string|max:255',
            'hostname' => 'required|string|max:255',
            'ip_address' => 'required|ip',
            'os' => 'required|string|max:100',
            'os_version' => 'required|string|max:100',
            'status' => 'sometimes|required|string|in:online,offline,warning,maintenance',
            'provider' => 'required|string|in:aws,gcp,azure,digitalocean,hetzner,on_premise,other',
            'region' => 'nullable|string|max:100',
            'specs' => 'required|array',
            'specs.cpu_cores' => 'required_with:specs|integer|min:1',
            'specs.ram_gb' => 'required_with:specs|numeric|min:0.5',
            'specs.disk_gb' => 'required_with:specs|numeric|min:1',
            'specs.cpu_model' => 'nullable|string|max:255',
            'tags' => 'nullable|array',
            'metadata' => 'nullable|array',
        ];
    }

    protected function filter($query, Request $request): void
    {
        $query->withCount('services');
    }

    protected function present(Model $item): Model
    {
        return $item->load('services')->loadCount('services');
    }

    protected function create(Request $request, array $data): Model
    {
        return $this->change($request, new Server, $this->owned($request, $data) + ['status' => 'online']);
    }

    protected function change(Request $request, Model $item, array $data): Model
    {
        $this->alerts->save($item->fill($data));

        return $item;
    }

    protected function remove(Request $request, Model $item): void
    {
        $this->alerts->delete($item);
    }
}
