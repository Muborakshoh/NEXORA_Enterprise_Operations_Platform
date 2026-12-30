<?php

namespace Tests\Feature;

use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private string $product;
    private string $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->user = $this->createUser());
        $this->product = $this->product();
        $this->warehouse = $this->warehouse();
    }

    private function product(string $sku = 'SKU-1'): string
    {
        return $this->postJson('/api/v1/products', ['sku' => $sku, 'name' => 'Bolt', 'cost_price' => 1, 'selling_price' => 2])
            ->assertCreated()->json('data.id');
    }

    private function warehouse(string $code = 'MAIN', array $attributes = []): string
    {
        return $this->postJson('/api/v1/warehouses', $attributes + ['name' => "Warehouse $code", 'code' => $code])->assertCreated()->json('data.id');
    }

    private function move(string $type, mixed $quantity, array $attributes = [])
    {
        return $this->postJson('/api/v1/stock-movements', $attributes + [
            'product_id' => $this->product, 'warehouse_id' => $this->warehouse, 'type' => $type, 'quantity' => $quantity,
        ]);
    }

    private function quantity(?string $warehouse = null): ?string
    {
        return Stock::where('product_id', $this->product)->where('warehouse_id', $warehouse ?? $this->warehouse)->value('quantity');
    }

    public function test_movements_change_the_stock(): void
    {
        $this->move('purchase', 10.5)->assertCreated()->assertJsonPath('data.product.name', 'Bolt');
        $this->move('sale', 3)->assertCreated();
        $this->move('return', 1)->assertCreated();
        $this->move('damage', 0.5)->assertCreated();
        $this->move('loss', 1)->assertCreated();
        $this->move('adjustment', -2, ['notes' => 'Counted'])->assertCreated();

        $this->assertSame('5.00', $this->quantity());
        $this->getJson('/api/v1/stock')->assertJsonPath('data.total', 1)->assertJsonPath('data.stock.0.available_quantity', '5.00');
        $this->getJson("/api/v1/products/{$this->product}")->assertJsonPath('data.stock_quantity', '5.00');
        $this->getJson('/api/v1/stock-movements?type=sale,loss')->assertJsonPath('data.total', 2);
    }

    public function test_stock_never_becomes_negative(): void
    {
        $this->move('purchase', 2);
        $this->move('sale', 2.01)->assertJsonValidationErrors('quantity');
        $this->move('adjustment', -3, ['notes' => 'x'])->assertJsonValidationErrors('quantity');

        $this->assertSame('2.00', $this->quantity());
        $this->assertSame(1, StockMovement::count());
    }

    public function test_wrong_movements_are_rejected(): void
    {
        $this->move('sale', -1)->assertJsonValidationErrors('quantity');
        $this->move('purchase', 0)->assertJsonValidationErrors('quantity');
        $this->move('adjustment', 0, ['notes' => 'x'])->assertJsonValidationErrors('quantity');
        $this->move('adjustment', 1)->assertJsonValidationErrors('notes');
        // Only a transfer makes these, always as a pair.
        $this->move('transfer_in', 1)->assertJsonValidationErrors('type');
        $this->move('purchase', 1, ['warehouse_id' => $this->warehouse('OFF', ['is_active' => false])])->assertJsonValidationErrors('warehouse_id');
    }

    public function test_a_transfer_moves_goods_or_nothing(): void
    {
        $to = $this->warehouse('SECOND');
        $this->move('purchase', 5);
        $transfer = fn ($quantity, $target) => $this->postJson('/api/v1/stock-transfers', [
            'product_id' => $this->product, 'from_warehouse_id' => $this->warehouse, 'to_warehouse_id' => $target, 'quantity' => $quantity,
        ]);

        $transfer(6, $to)->assertJsonValidationErrors('quantity');
        $transfer(1, $this->warehouse)->assertJsonValidationErrors('to_warehouse_id');
        $this->assertSame('5.00', $this->quantity());

        $movements = $transfer(2, $to)->assertCreated()->json('data.movements');
        $this->assertSame(['transfer_out', 'transfer_in'], array_column($movements, 'type'));
        $this->assertSame($movements[0]['reference_id'], $movements[1]['reference_id']);
        $this->assertSame(['3.00', '2.00'], [$this->quantity(), $this->quantity($to)]);
    }

    public function test_low_stock_is_found(): void
    {
        $this->move('purchase', 5);
        $id = Stock::sole()->id;
        $this->getJson('/api/v1/stock?low=true')->assertJsonPath('data.total', 0);

        $this->putJson("/api/v1/stock/$id", ['reorder_point' => 5, 'quantity' => 1000])->assertOk();
        $this->getJson('/api/v1/stock?low=true')->assertJsonPath('data.total', 1);
        $this->assertSame('5.00', $this->quantity());
    }

    public function test_goods_in_stock_protect_the_product_and_the_warehouse(): void
    {
        $this->move('purchase', 1);
        $this->deleteJson("/api/v1/products/{$this->product}")->assertConflict();
        $this->deleteJson("/api/v1/warehouses/{$this->warehouse}")->assertConflict();

        $this->move('sale', 1);
        $this->deleteJson("/api/v1/products/{$this->product}")->assertOk();
        $this->deleteJson("/api/v1/warehouses/{$this->warehouse}")->assertOk();
        $this->move('purchase', 1)->assertJsonValidationErrors(['product_id', 'warehouse_id']);
        // The history stays readable.
        $this->getJson('/api/v1/stock-movements')->assertJsonPath('data.movements.0.product.name', 'Bolt');
    }

    public function test_goods_do_not_cross_organizations(): void
    {
        Sanctum::actingAs($this->createUser());
        $this->move('purchase', 1)->assertJsonValidationErrors(['product_id', 'warehouse_id']);
        // Codes are unique per organization only.
        $this->warehouse('MAIN');
        $this->postJson('/api/v1/warehouses', ['name' => 'X', 'code' => 'MAIN'])->assertJsonValidationErrors('code');
    }

    public function test_a_supplier_has_a_safe_website(): void
    {
        $supplier = ['name' => 'S', 'email' => 's@example.test'];
        $this->postJson('/api/v1/suppliers', $supplier + ['website' => 'javascript:alert(1)'])->assertJsonValidationErrors('website');
        $this->postJson('/api/v1/suppliers', $supplier + ['website' => 'https://example.test'])->assertCreated();
    }

    public function test_a_category_in_use_is_not_deleted(): void
    {
        $category = $this->postJson('/api/v1/product-categories', ['name' => 'Metal'])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/products/{$this->product}", ['category_id' => $category])->assertJsonPath('data.category.name', 'Metal');
        $this->putJson("/api/v1/products/{$this->product}", ['sku' => 'NEW'])->assertJsonValidationErrors('sku');

        $this->deleteJson("/api/v1/product-categories/$category")->assertConflict();
        $this->putJson("/api/v1/products/{$this->product}", ['category_id' => null])->assertOk();
        $this->deleteJson("/api/v1/product-categories/$category")->assertOk();
    }
}
