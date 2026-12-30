<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class SupplierController extends ResourceController
{
    protected string $model = Supplier::class;
    protected string $key = 'suppliers';
    protected array $search = ['name', 'contact_name', 'email'];
    protected array $flags = ['is_active'];
    protected array $order = ['name', 'asc'];

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'name' => 'required|string|max:255',
            'contact_name' => 'nullable|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|array',
            'address.*' => 'nullable|string|max:255',
            // Shown as a link, so no javascript: addresses.
            'website' => 'nullable|url:http,https|max:255',
            'tax_id' => 'nullable|string|max:100',
            'payment_terms' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
            'is_active' => 'sometimes|required|boolean',
        ];
    }
}
