<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Service;
use App\Services\Infrastructure\AlertService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ServiceController extends ResourceController
{
    protected string $model = Service::class;
    protected string $key = 'services';
    protected array $search = ['name', 'server.name'];
    protected array $filters = ['status', 'type', 'server_id'];
    protected array $with = ['server:id,name,hostname'];

    public function __construct(private readonly AlertService $alerts) {}

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'server_id' => ['required', 'uuid', $this->own($request, 'servers')],
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:web,database,cache,queue,storage,monitoring,custom',
            'status' => 'sometimes|required|string|in:running,stopped,error,unknown',
            'port' => 'nullable|integer|between:1,65535',
            'version' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:2000',
            'health_check_url' => 'nullable|url:http,https|max:255',
        ];
    }

    protected function create(Request $request, array $data): Model
    {
        // Nobody has checked it yet.
        return $this->change($request, new Service, $this->owned($request, $data) + ['status' => 'unknown']);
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
