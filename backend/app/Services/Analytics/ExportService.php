<?php

namespace App\Services\Analytics;

use App\Jobs\GenerateExport;
use App\Models\AnalyticsExport;
use App\Models\User;

class ExportService
{
    use DispatchesFileJobs;

    private const KEEP_DAYS = 7;

    public function __construct(
        private readonly AggregationEngine $engine,
        private readonly DataSourceRegistry $registry,
        private readonly TableWriter $writer,
    ) {}

    public function start(User $actor, array $data): AnalyticsExport
    {
        $this->engine->planRows($data['data_source'], $data['columns'] ?? null, $data['filters'] ?? null);

        $export = AnalyticsExport::create($data + [
            'organization_id' => $actor->organization_id,
            'created_by' => $actor->id,
            'status' => 'pending',
        ]);
        $this->queue(new GenerateExport($export->id), $export);

        return $export->refresh();
    }

    /** Runs on a worker. */
    public function generate(AnalyticsExport $export): void
    {
        $this->assertReadable($export->created_by, $export->organization_id, $export->data_source);

        $table = $this->engine->rows(
            $export->organization_id,
            $export->data_source,
            $export->columns,
            $export->filters,
            TableWriter::MAX_ROWS[$export->format],
        );
        $file = $this->writer->write($export->format, "exports/{$export->organization_id}", $export->name, $table['columns'], $table['rows']);

        $export->update($file + [
            'status' => 'completed',
            'completed_at' => now(),
            'expires_at' => now()->addDays(self::KEEP_DAYS),
            'download_url' => "/analytics/exports/{$export->id}/download",
        ]);
    }

    public function delete(AnalyticsExport $export): void
    {
        $export->delete();
        $this->writer->delete($export->file_path);
    }

    /** Exports are copies of data, so they are not kept for long. */
    public function expire(): int
    {
        $expired = AnalyticsExport::where('status', 'completed')->where('expires_at', '<=', now())->get();
        foreach ($expired as $export) {
            $this->writer->delete($export->file_path);
            $export->update(['status' => 'expired', 'file_path' => null, 'download_url' => null]);
        }

        return $expired->count();
    }
}
