<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    use ParsesFilters;

    public function index(Request $request): JsonResponse
    {
        $query = Product::where('organization_id', $request->user()->organization_id)
            ->with(['category', 'createdBy:id,name,email']);

        $this->applyFlag($query, $request, 'is_active');

        $this->applySearch($query, $request, ['name', 'sku']);

        $products = $query->orderBy('created_at', 'desc')
            ->paginate(min(max((int) $request->get('per_page', 20), 1), 100));

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->where('organization_id', $request->user()->organization_id)],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => ['nullable', 'uuid', Rule::exists('product_categories', 'id')->where('organization_id', $request->user()->organization_id)],
            'unit' => 'sometimes|string|max:50',
            'cost_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'barcode' => 'nullable|string|max:100',
            'images' => 'nullable|array',
            'is_active' => 'sometimes|boolean',
            'metadata' => 'nullable|array',
        ]);

        $validated['organization_id'] = $request->user()->organization_id;
        $validated['created_by'] = $request->user()->id;

        $product = Product::create($validated)->refresh();

        return response()->json([
            'success' => true,
            'data' => $product->load(['category', 'createdBy:id,name,email']),
        ], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $product = Product::where('organization_id', $request->user()->organization_id)
            ->with(['category', 'createdBy:id,name,email', 'stock'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $product,
        ]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $product = Product::where('organization_id', $request->user()->organization_id)
            ->findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'category_id' => ['nullable', 'uuid', Rule::exists('product_categories', 'id')->where('organization_id', $request->user()->organization_id)],
            'unit' => 'sometimes|string|max:50',
            'cost_price' => 'sometimes|numeric|min:0',
            'selling_price' => 'sometimes|numeric|min:0',
            'barcode' => 'nullable|string|max:100',
            'images' => 'nullable|array',
            'is_active' => 'sometimes|boolean',
            'metadata' => 'nullable|array',
        ]);

        $product->update($validated);

        return response()->json([
            'success' => true,
            'data' => $product->load(['category', 'createdBy:id,name,email']),
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $product = Product::where('organization_id', $request->user()->organization_id)
            ->findOrFail($id);

        $product->delete();

        return response()->json([
            'success' => true,
            'data' => ['message' => 'Product deleted successfully'],
        ]);
    }
}
