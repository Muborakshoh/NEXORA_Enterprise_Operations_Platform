<?php

namespace App\Console\Commands;

use App\Models\AIAnomalyDetector;
use App\Services\Ai\AnomalyService;
use Illuminate\Console\Command;
use Throwable;

class DetectAnomalies extends Command
{
    protected $signature = 'anomalies:detect';

    protected $description = 'Runs every enabled anomaly detector';

    public function handle(AnomalyService $anomalies): int
    {
        $found = 0;
        foreach (AIAnomalyDetector::where('enabled', true)->cursor() as $detector) {
            try {
                $found += $anomalies->run($detector)['anomalies_found'];
            } catch (Throwable $e) {
                // One broken detector, for example with a source that no longer exists, must not stop the rest.
                $this->warn("Detector {$detector->id}: {$e->getMessage()}");
            }
        }
        $this->info("New anomalies: {$found}");

        return self::SUCCESS;
    }
}
