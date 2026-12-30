<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Jobs\GenerateExport;
use App\Models\Account;
use App\Models\AnalyticsExport;
use App\Models\AnalyticsReport;
use App\Models\AnalyticsReportExecution;
use App\Models\Customer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Analytics\ExportService;
use App\Services\Analytics\ReportService;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Tests\TestCase;

/** Exports and reports, from the request to the bytes of the file. */
class GeneratedFilesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Sanctum::actingAs($this->user = $this->createUser());
        $this->customer($this->user, '=HYPERLINK("https://evil.test")');
        $this->customer($this->createUser(), 'Stranger');
    }

    private function customer(User $user, string $name): void
    {
        Customer::create(['organization_id' => $user->organization_id, 'name' => $name, 'email' => 'a@example.test', 'created_by' => $user->id]);
    }

    private function export(array $attributes = [])
    {
        return $this->postJson('/api/v1/analytics/exports', $attributes + [
            'name' => 'Мои клиенты', 'type' => 'data', 'format' => 'csv', 'data_source' => 'customers', 'columns' => ['name', 'status'],
        ]);
    }

    private function content(string $uri): string
    {
        return $this->get('/api/v1'.$uri, ['Accept' => 'application/json'])->assertOk()->streamedContent();
    }

    /** @return array<string, array{string, callable(string): void}> */
    public static function formats(): array
    {
        $formula = '=HYPERLINK("https://evil.test")';

        return [
            'csv' => ['csv', fn (string $c) => self::assertSame("name,status\n\"'=HYPERLINK(\"\"https://evil.test\"\")\",prospect\n", $c)],
            'json' => ['json', fn (string $c) => self::assertSame([['name' => $formula, 'status' => 'prospect']], json_decode($c, true))],
            'xml' => ['xml', fn (string $c) => self::assertSame($formula, (string) simplexml_load_string($c)->row[0]->name)],
            'pdf' => ['pdf', fn (string $c) => self::assertStringStartsWith('%PDF-', $c)],
            'excel' => ['excel', function (string $c) use ($formula) {
                file_put_contents($path = tempnam(sys_get_temp_dir(), 'x'), $c);
                $cell = IOFactory::load($path)->getActiveSheet()->getCell('A2');
                unlink($path);
                self::assertSame([$formula, 's'], [$cell->getValue(), $cell->getDataType()]);
            }],
        ];
    }

    #[DataProvider('formats')]
    public function test_an_export_contains_the_rows_of_the_organization(string $format, callable $check): void
    {
        $export = $this->export(['format' => $format])->assertCreated()->assertJsonPath('data.status', 'completed')
            ->assertJsonMissingPath('data.file_path')->json('data');

        $content = $this->content($export['download_url']);
        $this->assertSame(strlen($content), $export['file_size']);
        $check($content);
    }

    public function test_only_known_sources_columns_and_filters_are_exported(): void
    {
        $this->export(['data_source' => 'users'])->assertJsonValidationErrors('data_source');
        $this->export(['columns' => ['organization_id']])->assertJsonValidationErrors('columns');
        $this->export(['filters' => [['field' => 'nope', 'value' => 1]]])->assertJsonValidationErrors('filters');
        $this->assertDatabaseCount('analytics_exports', 0);

        $url = $this->export(['format' => 'json', 'filters' => [['field' => 'status', 'value' => 'churned']]])->json('data.download_url');
        $this->assertSame('[]', $this->content($url));
    }

    public function test_a_file_from_the_audit_log_is_hidden_from_members(): void
    {
        $id = $this->export(['data_source' => 'audit_logs', 'columns' => null])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->createUser($this->user->organization, Role::Member));
        $this->export(['data_source' => 'audit_logs'])->assertJsonValidationErrors('data_source');
        $this->getJson("/api/v1/analytics/exports/$id/download")->assertNotFound();
        $this->getJson('/api/v1/analytics/exports')->assertJsonPath('data.total', 0);
    }

    public function test_an_expired_export_is_removed(): void
    {
        $export = $this->export()->json('data');
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->travel(8)->days();
        $this->artisan('analytics:expire-files')->assertSuccessful();

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->getJson("/api/v1/analytics/exports/{$export['id']}")->assertJsonPath('data.status', 'expired');
        $this->getJson("/api/v1/analytics/exports/{$export['id']}/download")->assertConflict();
    }

    public function test_deleting_removes_the_file(): void
    {
        $this->deleteJson('/api/v1/analytics/exports/'.$this->export()->json('data.id'))->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_without_a_queue_the_export_fails_visibly(): void
    {
        $this->app->bind(Dispatcher::class, fn () => throw new RuntimeException('amqp://user:secret@rabbitmq refused'));

        $this->export()->assertCreated()->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'The job queue is not available. Please try again later.');
    }

    private function report(array $attributes = [])
    {
        $account = Account::create([
            'organization_id' => $this->user->organization_id, 'name' => 'A', 'type' => 'bank', 'currency' => 'USD', 'created_by' => $this->user->id,
        ]);
        foreach ([['income', 10.10], ['income', 20.20], ['expense', 5]] as [$type, $amount]) {
            Transaction::create([
                'organization_id' => $this->user->organization_id, 'account_id' => $account->id, 'type' => $type, 'amount' => $amount,
                'currency' => 'USD', 'description' => 'T', 'date' => '2026-01-15', 'status' => 'completed', 'created_by' => $this->user->id,
            ]);
        }

        return $this->postJson('/api/v1/analytics/reports', $attributes + [
            'name' => 'Money', 'type' => 'on_demand', 'data_source' => 'transactions',
            'query' => ['metrics' => ['amount'], 'dimensions' => ['type'], 'time_granularity' => 'month'],
        ]);
    }

    public function test_a_report_adds_up_the_data(): void
    {
        $id = $this->report()->assertCreated()->json('data.id');
        $execution = $this->postJson("/api/v1/analytics/reports/$id/execute", ['format' => 'csv'])
            ->assertCreated()->assertJsonPath('data.status', 'completed')->json('data');

        $this->assertSame(
            "metric,aggregation,period,type,currency,value,records\n"
            ."amount,sum,2026-01-01T00:00,income,USD,30.30,2\n"
            ."amount,sum,2026-01-01T00:00,expense,USD,5.00,1\n",
            $this->content($execution['result_url']),
        );
        $this->getJson('/api/v1/analytics/reports')->assertJsonPath('data.reports.0.executions.0.id', $execution['id']);

        $this->deleteJson("/api/v1/analytics/reports/$id")->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_report_that_could_not_run_is_not_saved(): void
    {
        $this->report(['query' => ['metrics' => ['secret']]])->assertJsonValidationErrors('metric');
        $this->report(['query' => ['metrics' => [], 'dimensions' => ['id']]])->assertJsonValidationErrors('dimensions');
        $this->report(['recipients' => ['a@example.test']])->assertJsonValidationErrors('recipients');
    }

    public function test_a_due_report_runs_once_in_every_format(): void
    {
        $this->travelTo('2026-03-01 06:00:00');
        $id = $this->report(['type' => 'scheduled', 'format' => ['csv', 'pdf'], 'schedule' => [
            'frequency' => 'daily', 'time' => '09:00', 'timezone' => 'Asia/Tashkent', 'enabled' => true,
        ]])->assertCreated()->assertJsonPath('data.next_run_at', '2026-03-02T04:00:00.000000Z')->json('data.id');

        $this->artisan('analytics:run-due');
        $this->assertSame(0, AnalyticsReportExecution::count());

        $this->travelTo('2026-03-04 04:00:30');
        $this->artisan('analytics:run-due');
        $this->artisan('analytics:run-due');
        $this->assertSame(['completed', 'completed'], AnalyticsReportExecution::pluck('status')->all());
        $this->assertSame('2026-03-05 04:00:00', AnalyticsReport::findOrFail($id)->next_run_at->toDateTimeString());

        $this->postJson("/api/v1/analytics/reports/$id/toggle-schedule", ['enabled' => false])->assertJsonPath('data.next_run_at', null);
    }

    /** @return array<string, array{array, string}> */
    public static function schedules(): array
    {
        return [
            'weekly' => [['frequency' => 'weekly', 'day_of_week' => 0, 'time' => '10:00'], '2026-02-01 10:00:00'],
            'later today' => [['frequency' => 'daily', 'time' => '12:30'], '2026-01-31 12:30:00'],
            'short month' => [['frequency' => 'monthly', 'day_of_month' => 31, 'time' => '01:00'], '2026-02-28 01:00:00'],
            'quarterly' => [['frequency' => 'quarterly', 'time' => '00:00'], '2026-04-01 00:00:00'],
            'yearly' => [['frequency' => 'yearly', 'day_of_month' => 5], '2027-01-05 08:00:00'],
            'daylight saving' => [['frequency' => 'monthly', 'day_of_month' => 1, 'time' => '09:00', 'timezone' => 'America/New_York'], '2026-02-01 14:00:00'],
        ];
    }

    #[DataProvider('schedules')]
    public function test_the_next_run(array $schedule, string $expected): void
    {
        $this->travelTo('2026-01-31 12:00:00');
        $next = app(ReportService::class)->nextRun($schedule + ['enabled' => true, 'timezone' => 'UTC']);

        $this->assertSame($expected, $next->toDateTimeString());
    }

    public function test_the_author_must_still_have_access(): void
    {
        $report = AnalyticsReport::create([
            'organization_id' => $this->user->organization_id, 'name' => 'R', 'type' => 'custom', 'data_source' => 'audit_logs', 'query' => [],
            'created_by' => $this->createUser($this->user->organization, Role::Member)->id,
        ]);

        $this->postJson("/api/v1/analytics/reports/{$report->id}/execute", ['format' => 'csv'])
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'The author no longer has access to this data source.');
        $this->assertSame(0, AnalyticsExport::count());
    }

    public function test_a_stopped_or_broken_job_says_so_without_details(): void
    {
        $export = AnalyticsExport::findOrFail($this->export()->json('data.id'));
        $export->update(['status' => 'processing']);
        (new GenerateExport($export->id))->failed(null);
        $this->assertSame(['failed', 'The file could not be generated in time.'], [$export->fresh()->status, $export->fresh()->error]);

        $export->update(['status' => 'pending', 'error' => null]);
        $this->mock(ExportService::class)->shouldReceive('generate')->andThrow(new RuntimeException('password=secret'));
        app()->call([new GenerateExport($export->id), 'handle']);
        $this->assertSame(['failed', 'The file could not be generated.'], [$export->fresh()->status, $export->fresh()->error]);
    }
}
