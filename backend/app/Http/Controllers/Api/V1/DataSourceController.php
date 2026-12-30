<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Services\Analytics\DataSourceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DataSourceController extends Controller
{
    use ParsesFilters;

    public function __construct(private readonly DataSourceRegistry $registry)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $sources = array_map(fn (string $id) => $this->registry->describe($id), $this->registry->idsFor($request->user()));

        return $this->ok(['data_sources' => array_values($sources), 'total' => count($sources)]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        abort_unless(in_array($id, $this->registry->idsFor($request->user()), true), 404);

        return $this->ok($this->registry->describe($id));
    }

    public function schema(Request $request, string $id): JsonResponse
    {
        abort_unless(in_array($id, $this->registry->idsFor($request->user()), true), 404);

        return $this->ok($this->registry->describe($id)['schema']);
    }
}
