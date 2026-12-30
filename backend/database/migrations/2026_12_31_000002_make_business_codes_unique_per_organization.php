<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A global constraint lets one organization block, and detect, another one's codes. */
return new class extends Migration
{
    private const COLUMNS = ['products' => 'sku', 'warehouses' => 'code', 'invoices' => 'invoice_number'];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => $column) {
            Schema::table($name, function (Blueprint $table) use ($column) {
                $table->dropUnique([$column]);
                $table->unique(['organization_id', $column]);
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => $column) {
            Schema::table($name, function (Blueprint $table) use ($column) {
                $table->dropUnique(['organization_id', $column]);
                $table->unique($column);
            });
        }
    }
};
