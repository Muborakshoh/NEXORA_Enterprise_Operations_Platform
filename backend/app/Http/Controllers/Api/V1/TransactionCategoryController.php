<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\TransactionCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TransactionCategoryController extends ResourceController
{
    protected string $model = TransactionCategory::class;
    protected string $key = 'categories';
    protected array $filters = ['type'];
    protected array $order = ['name', 'asc'];

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('transaction_categories', 'name')->where('organization_id', $request->user()->organization_id)->ignore($item),
            ],
            // Existing transactions were checked against it.
            'type' => $item ? 'prohibited' : 'required|string|in:income,expense',
            'color' => 'nullable|string|regex:/^#[0-9a-fA-F]{6}$/',
        ];
    }

    protected function remove(Request $request, Model $item): void
    {
        // The database would silently take the category away from them.
        abort_if($item->transactions()->exists(), 409, 'The category is in use.');
        abort_if($item->children()->exists(), 409, 'The category has subcategories.');
        $item->delete();
    }
}
