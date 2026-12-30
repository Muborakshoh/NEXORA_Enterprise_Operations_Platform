<?php

namespace App\Console\Commands;

use App\Services\Analytics\ExportService;
use App\Services\Analytics\ReportService;
use Illuminate\Console\Command;

class ExpireExports extends Command
{
    protected $signature = 'analytics:expire-files';

    protected $description = 'Deletes export files after their expiry and old report files';

    public function handle(ExportService $exports, ReportService $reports): int
    {
        $this->info('Deleted: '.($exports->expire() + $reports->expire()));

        return self::SUCCESS;
    }
}
