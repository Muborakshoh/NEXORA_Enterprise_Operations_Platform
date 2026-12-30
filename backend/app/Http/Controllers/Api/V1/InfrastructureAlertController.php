<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\InfrastructureAlert;
use App\Services\Infrastructure\AlertService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Alerts are opened by AlertService; people only acknowledge and resolve them. */
class InfrastructureAlertController extends ResourceController
{
    protected string $model = InfrastructureAlert::class;
    protected string $key = 'alerts';
    protected array $search = ['title', 'resource_name'];
    protected array $filters = ['status', 'severity', 'resource_type'];

    public function __construct(private readonly AlertService $alerts) {}

    public function acknowledge(Request $request, string $id): JsonResponse
    {
        return $this->ok($this->alerts->acknowledge($request->user(), $this->find($request, $id)));
    }

    public function resolve(Request $request, string $id): JsonResponse
    {
        return $this->ok($this->alerts->resolve($this->find($request, $id)));
    }

    protected function rules(Request $request, ?Model $item): array
    {
        return [];
    }
}
