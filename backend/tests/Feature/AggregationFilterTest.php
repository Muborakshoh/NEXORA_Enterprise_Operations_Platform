<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What every filter, time range and calculation really selects from PostgreSQL. */
class AggregationFilterTest extends TestCase
{
    use RefreshDatabase;

    private string $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 12:00:00');
        Sanctum::actingAs($user = $this->createUser());
        $this->account = Account::create([
            'organization_id' => $user->organization_id, 'name' => 'A', 'type' => 'bank', 'currency' => 'USD', 'created_by' => $user->id,
        ])->id;
        foreach ([['income', 10, 'Tea 100%', '2026-06-15'], ['income', 20, 'Coffee', '2026-06-14'], ['expense', 40, 'tea', '2026-05-01'], ['expense', 80, 'Rent', '2025-01-01']] as [$type, $amount, $text, $date]) {
            Transaction::create([
                'organization_id' => $user->organization_id, 'account_id' => $this->account, 'type' => $type, 'amount' => $amount,
                'currency' => 'USD', 'description' => $text, 'date' => $date, 'status' => 'completed', 'created_by' => $user->id,
            ]);
        }
    }

    private function run_(array $spec, array $body = [])
    {
        $id = $this->postJson('/api/v1/analytics/aggregations', $spec + [
            'name' => 'A', 'data_source' => 'transactions', 'metric' => 'amount', 'aggregation_type' => 'sum',
        ])->assertCreated()->json('data.id');

        return $this->postJson("/api/v1/analytics/aggregations/$id/execute", $body);
    }

    private function total($response): float
    {
        return (float) array_sum(array_column($response->assertOk()->json('data.data'), 'value'));
    }

    public static function filters(): array
    {
        return [
            'eq' => ['type', 'eq', 'income', 30],
            'neq' => ['type', 'neq', 'income', 120],
            'gt' => ['amount', 'gt', 20, 120],
            'gte' => ['amount', 'gte', 20, 140],
            'lt' => ['amount', 'lt', '20', 10],
            'lte' => ['amount', 'lte', 20, 30],
            'in' => ['amount', 'in', [10, 80], 90],
            'not in' => ['amount', 'not_in', [10, 80], 60],
            'between' => ['amount', 'between', [20, 40], 60],
            'dates' => ['date', 'between', ['2026-05-01', '2026-06-14'], 60],
        ];
    }

    #[DataProvider('filters')]
    public function test_a_filter_selects(string $field, string $operator, mixed $value, int $expected): void
    {
        $filter = compact('field', 'operator', 'value');
        $this->assertEquals($expected, $this->total($this->run_(['filters' => [$filter]])));
    }

    public function test_contains_ignores_case_and_takes_wildcards_as_text(): void
    {
        $contains = fn (string $value) => $this->total($this->run_(['filters' => [['field' => 'description', 'operator' => 'contains', 'value' => $value]]]));
        $this->assertEquals(50, $contains('TEA'));
        $this->assertEquals(10, $contains('100%'));
        $this->assertEquals(0, $contains('_ea'));
    }

    public static function ranges(): array
    {
        $relative = fn (int $amount, string $unit) => ['type' => 'relative', 'relative' => compact('amount', 'unit')];
        $absolute = fn (string $start, string $end) => ['type' => 'absolute', 'absolute' => compact('start', 'end')];

        return [
            'two days' => [$relative(2, 'days'), 30],
            'two months' => [$relative(2, 'months'), 70],
            'years' => [$relative(3, 'years'), 150],
            'the last day counts' => [$absolute('2026-05-01', '2026-06-14'), 60],
            'one day' => [$absolute('2026-06-14', '2026-06-14'), 20],
        ];
    }

    #[DataProvider('ranges')]
    public function test_a_time_range_selects(array $range, int $expected): void
    {
        $this->assertEquals($expected, $this->total($this->run_([], ['timeRange' => $range])));
    }

    public function test_wrong_time_ranges_are_rejected(): void
    {
        foreach ([
            ['type' => 'forever'],
            ['type' => 'relative', 'relative' => ['amount' => 1, 'unit' => 'days; drop table users']],
            ['type' => 'absolute', 'absolute' => ['start' => '2026-06-02', 'end' => '2026-06-01']],
            ['type' => 'absolute', 'absolute' => ['start' => 'soon', 'end' => 'later']],
        ] as $range) {
            $this->run_([], ['timeRange' => $range])->assertStatus(422);
        }
    }

    public static function calculations(): array
    {
        return ['sum' => ['sum', 150], 'avg' => ['avg', 37.5], 'min' => ['min', 10], 'max' => ['max', 80], 'count' => ['count', 4]];
    }

    #[DataProvider('calculations')]
    public function test_a_calculation(string $type, float $expected): void
    {
        $this->assertEquals($expected, $this->total($this->run_(['aggregation_type' => $type])));
    }
}
