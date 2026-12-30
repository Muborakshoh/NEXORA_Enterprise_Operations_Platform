<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analytics_exports', function (Blueprint $table) {
            // Path on the private disk; never sent to clients.
            $table->string('file_path')->nullable();
            $table->text('error')->nullable();
            $table->index(['status', 'expires_at']);
        });
        Schema::table('analytics_report_executions', function (Blueprint $table) {
            $table->string('file_path')->nullable();
        });
        Schema::table('analytics_reports', function (Blueprint $table) {
            $table->timestamp('next_run_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('analytics_reports', fn (Blueprint $table) => $table->dropColumn('next_run_at'));
        Schema::table('analytics_report_executions', fn (Blueprint $table) => $table->dropColumn('file_path'));
        Schema::table('analytics_exports', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn(['file_path', 'error']);
        });
    }
};
