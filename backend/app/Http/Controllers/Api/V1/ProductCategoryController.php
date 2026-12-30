<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductCategoryController extends ResourceController
{
    protected string $model = ProductCategory::class;
    protected string $key = 'categories';
    protected array $order = ['name', 'asc'];

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('product_categories', 'name')->where('organization_id', $request->user()->organization_id)->ignore($item),
            ],
            'description' => 'nullable|string|max:2000',
        ];
    }

    protected function remove(Request $request, Model $item): void
    {
        // The database would silently take the category away from them.
        abort_if($item->products()->exists(), 409, 'The category is in use.');
        abort_if($item->children()->exists(), 409, 'The category has subcategories.');
        $item->delete();
    }
}
