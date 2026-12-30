<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WarehouseController extends ResourceController
{
    protected string $model = Warehouse::class;
    protected string $key = 'warehouses';
    protected array $search = ['name', 'code'];
    protected array $flags = ['is_active'];
    protected array $with = ['manager:id,name,email'];
    protected array $order = ['name', 'asc'];

    public function __construct(private readonly StockService $stock) {}

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'name' => 'required|string|max:255',
            'code' => [
                'required', 'string', 'max:50',
                Rule::unique('warehouses', 'code')->where('organization_id', $request->user()->organization_id)->ignore($item),
            ],
            'address' => 'nullable|array',
            'address.*' => 'nullable|string|max:255',
            'manager_id' => ['nullable', 'uuid', $this->colleague($request)],
            'is_active' => 'sometimes|required|boolean',
        ];
    }

    protected function remove(Request $request, Model $item): void
    {
        $this->stock->deleteWarehouse($item);
    }
}
