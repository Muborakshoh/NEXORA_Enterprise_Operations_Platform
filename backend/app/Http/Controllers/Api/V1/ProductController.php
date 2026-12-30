<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Product;
use App\Services\Inventory\StockService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends ResourceController
{
    protected string $model = Product::class;
    protected string $key = 'products';
    protected array $search = ['name', 'sku', 'barcode'];
    protected array $filters = ['category_id'];
    protected array $flags = ['is_active'];
    protected array $with = ['category:id,name', 'createdBy:id,name,email'];

    public function __construct(private readonly StockService $stock) {}

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            // Printed on labels and in documents, so it stays.
            'sku' => $item ? 'prohibited' : [
                'required', 'string', 'max:100',
                Rule::unique('products', 'sku')->where('organization_id', $request->user()->organization_id),
            ],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'category_id' => ['nullable', 'uuid', $this->own($request, 'product_categories', softDeletes: false)],
            'unit' => 'sometimes|required|string|max:50',
            'cost_price' => 'required|decimal:0,2|min:0|max:999999999999.99',
            'selling_price' => 'required|decimal:0,2|min:0|max:999999999999.99',
            'barcode' => 'nullable|string|max:100',
            'images' => 'nullable|array',
            'is_active' => 'sometimes|required|boolean',
            'metadata' => 'nullable|array',
        ];
    }

    protected function filter($query, Request $request): void
    {
        $query->withSum('stock as stock_quantity', 'quantity');
    }

    protected function present(Model $item): Model
    {
        return parent::present($item)->load('stock.warehouse:id,name')->loadSum('stock as stock_quantity', 'quantity');
    }

    protected function remove(Request $request, Model $item): void
    {
        $this->stock->deleteProduct($item);
    }
}
