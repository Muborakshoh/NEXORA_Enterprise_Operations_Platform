<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SecurityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The only place that changes stock quantities: each change is a movement. */
class StockService
{
    /** Movement type => direction. An adjustment carries its own sign. */
    public const TYPES = [
        'purchase' => 1,
        'return' => 1,
        'sale' => -1,
        'damage' => -1,
        'loss' => -1,
        'adjustment' => 1,
    ];

    /** @param array{product_id: string, warehouse_id: string, type: string, quantity: mixed, notes?: ?string} $data */
    public function move(User $actor, array $data): StockMovement
    {
        return DB::transaction(function () use ($actor, $data) {
            $movement = $this->apply(
                $this->lockStock($actor, $data['product_id'], $data['warehouse_id']),
                $actor,
                $data['type'],
                (string) $data['quantity'],
                self::TYPES[$data['type']],
                $data['notes'] ?? null,
            );
            $this->audit($actor, $movement);

            return $movement;
        });
    }

    /** @return list<StockMovement> the outgoing and the incoming movement */
    public function transfer(User $actor, array $data): array
    {
        return DB::transaction(function () use ($actor, $data) {
            // Always the same order, so that two opposite transfers cannot block each other.
            $warehouses = [$data['from_warehouse_id'], $data['to_warehouse_id']];
            sort($warehouses);
            $stock = [];
            foreach ($warehouses as $id) {
                $stock[$id] = $this->lockStock($actor, $data['product_id'], $id);
            }

            $transfer = ['reference_type' => 'transfer', 'reference_id' => (string) Str::uuid()];
            $quantity = (string) $data['quantity'];
            $notes = $data['notes'] ?? null;

            $out = $this->apply($stock[$data['from_warehouse_id']], $actor, 'transfer_out', $quantity, -1, $notes, $transfer);
            $in = $this->apply($stock[$data['to_warehouse_id']], $actor, 'transfer_in', $quantity, 1, $notes, $transfer);
            $this->audit($actor, $out);
            $this->audit($actor, $in);

            return [$out, $in];
        });
    }

    public function deleteProduct(Product $product): void
    {
        DB::transaction(function () use ($product) {
            $rows = Stock::where('product_id', $product->id)->lockForUpdate()->get();
            abort_if($this->holdsGoods($rows), 409, 'The product is still in stock.');
            $product->delete();
        });
    }

    public function deleteWarehouse(Warehouse $warehouse): void
    {
        DB::transaction(function () use ($warehouse) {
            $rows = Stock::where('warehouse_id', $warehouse->id)->lockForUpdate()->get();
            abort_if($this->holdsGoods($rows), 409, 'The warehouse still holds stock.');
            $warehouse->delete();
        });
    }

    private function holdsGoods($rows): bool
    {
        return $rows->contains(fn (Stock $row) => bccomp((string) $row->quantity, '0', 2) !== 0);
    }

    private function lockStock(User $actor, string $productId, string $warehouseId): Stock
    {
        // Keeps the product and the warehouse from being deleted meanwhile.
        $product = Product::where('organization_id', $actor->organization_id)->sharedLock()->findOrFail($productId);
        $warehouse = Warehouse::where('organization_id', $actor->organization_id)->sharedLock()->findOrFail($warehouseId);

        if (! $warehouse->is_active) {
            throw ValidationException::withMessages(['warehouse_id' => ["The warehouse {$warehouse->name} is inactive."]]);
        }

        Stock::createOrFirst(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['organization_id' => $actor->organization_id],
        );

        return Stock::where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->lockForUpdate()->firstOrFail();
    }

    private function apply(Stock $stock, User $actor, string $type, string $quantity, int $direction, ?string $notes, array $reference = []): StockMovement
    {
        $change = bcmul($quantity, (string) $direction, 2);
        $new = bcadd((string) $stock->quantity, $change, 2);
        $available = bcsub($new, (string) $stock->reserved_quantity, 2);

        if (bccomp($available, '0', 2) < 0) {
            throw ValidationException::withMessages([
                'quantity' => ["Not enough stock: {$stock->available_quantity} available."],
            ]);
        }

        $stock->update([
            'quantity' => $new,
            'available_quantity' => $available,
        ] + ($type === 'purchase' ? ['last_restocked_at' => now()] : []));

        return StockMovement::create($reference + [
            'organization_id' => $actor->organization_id,
            'product_id' => $stock->product_id,
            'warehouse_id' => $stock->warehouse_id,
            'type' => $type,
            'quantity' => $quantity,
            'notes' => $notes,
            'performed_by' => $actor->id,
        ]);
    }

    private function audit(User $actor, StockMovement $movement): void
    {
        SecurityLogger::audit($actor, 'create', 'stock_movement', $movement->id, $movement->type, request(), [
            'product_id' => $movement->product_id,
            'warehouse_id' => $movement->warehouse_id,
            'quantity' => (string) $movement->quantity,
        ]);
    }
}
