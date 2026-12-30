<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Also adds the provider column, which the API accepted but could not store. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assistants', function (Blueprint $table) {
            $table->text('api_key')->nullable()->change();
            $table->string('provider')->nullable();
        });

        $this->convertKeys(Crypt::encryptString(...));
    }

    public function down(): void
    {
        $this->convertKeys(Crypt::decryptString(...));

        Schema::table('ai_assistants', function (Blueprint $table) {
            $table->string('api_key')->nullable()->change();
            $table->dropColumn('provider');
        });
    }

    private function convertKeys(callable $convert): void
    {
        DB::table('ai_assistants')->whereNotNull('api_key')->select('id', 'api_key')
            ->lazyById(100, 'id')
            ->each(fn ($row) => DB::table('ai_assistants')->where('id', $row->id)->update(['api_key' => $convert($row->api_key)]));
    }
};
