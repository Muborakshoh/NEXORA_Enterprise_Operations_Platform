<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Stock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Quantities are read-only here: they change through movements. */
class StockController extends ResourceController
{
    protected string $model = Stock::class;
    protected string $key = 'stock';
    protected array $search = ['product.name', 'product.sku', 'warehouse.name'];
    protected array $filters = ['product_id', 'warehouse_id'];
    protected array $with = ['product:id,name,sku,unit', 'warehouse:id,name,code'];
    protected array $order = ['updated_at', 'desc'];

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'reorder_point' => 'required|decimal:0,2|min:0|max:9999999999999.99',
            'max_stock_level' => 'required|decimal:0,2|min:0|max:9999999999999.99',
        ];
    }

    protected function filter($query, Request $request): void
    {
        $query->whereHas('product')->whereHas('warehouse');
        if ($this->flag($request, 'low') === true) {
            $query->low();
        }
    }
}
