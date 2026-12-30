<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\StockMovement;
use App\Services\Inventory\StockService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The history of stock: only added to. A mistake is corrected by another movement. */
class StockMovementController extends ResourceController
{
    protected string $model = StockMovement::class;
    protected string $key = 'movements';
    protected array $search = ['notes', 'product.name', 'product.sku'];
    protected array $filters = ['type', 'product_id', 'warehouse_id'];
    protected array $with = ['product:id,name,sku,unit', 'warehouse:id,name,code', 'performedByUser:id,name'];

    public function __construct(private readonly StockService $stock) {}

    public function transfer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'uuid', $this->own($request, 'products')],
            'from_warehouse_id' => ['required', 'uuid', $this->own($request, 'warehouses')],
            'to_warehouse_id' => ['required', 'uuid', 'different:from_warehouse_id', $this->own($request, 'warehouses')],
            'quantity' => 'required|decimal:0,2|gt:0|max:999999999',
            'notes' => 'nullable|string|max:2000',
        ]);

        $movements = array_map($this->present(...), $this->stock->transfer($request->user(), $data));

        return $this->ok(['movements' => $movements], 201);
    }

    protected function rules(Request $request, ?Model $item): array
    {
        $adjustment = $request->input('type') === 'adjustment';

        return [
            'product_id' => ['required', 'uuid', $this->own($request, 'products')],
            'warehouse_id' => ['required', 'uuid', $this->own($request, 'warehouses')],
            'type' => ['required', 'string', Rule::in(array_keys(StockService::TYPES))],
            // An adjustment may take away: -3.
            'quantity' => ['required', 'decimal:0,2', 'max:999999999', ...($adjustment ? ['min:-999999999', 'not_in:0'] : ['gt:0'])],
            'notes' => [$adjustment ? 'required' : 'nullable', 'string', 'max:2000'],
        ];
    }

    protected function filter($query, Request $request): void
    {
        $this->applyDates($query, $request);
    }

    protected function create(Request $request, array $data): Model
    {
        return $this->stock->move($request->user(), $data);
    }
}
