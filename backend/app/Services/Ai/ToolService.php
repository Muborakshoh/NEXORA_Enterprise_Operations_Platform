<?php

namespace App\Services\Ai;

use App\Models\AITool;
use App\Models\AIToolExecution;
use App\Models\User;
use App\Services\Analytics\AggregationEngine;
use App\Services\Analytics\DataSourceRegistry;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** Runs the tools that the platform can really run: queries over the organization's data. */
class ToolService
{
    private const ARGUMENTS = ['data_source', 'metric', 'aggregation_type', 'dimensions', 'filters', 'time_range', 'time_granularity'];

    public function __construct(
        private readonly AggregationEngine $engine,
        private readonly DataSourceRegistry $registry,
    ) {}

    public function execute(User $user, AITool $tool, array $arguments): AIToolExecution
    {
        abort_unless($tool->enabled, 409, 'This tool is switched off.');
        abort_if($tool->category !== 'data_query', 501, 'Tools of this kind cannot be run: only data queries are supported.');

        $arguments = Arr::only($arguments, self::ARGUMENTS);
        if (! in_array($arguments['data_source'] ?? null, $this->registry->idsFor($user), true)) {
            throw ValidationException::withMessages(['data_source' => ['Choose a data source that you have access to.']]);
        }

        $startedAt = hrtime(true);
        $result = $this->engine->run($user->organization_id, $arguments);

        return AIToolExecution::create([
            'tool_id' => $tool->id,
            'tool_name' => $tool->name,
            'arguments' => $arguments,
            'result' => $result,
            'execution_time_ms' => intdiv(hrtime(true) - $startedAt, 1_000_000),
            'created_at' => now(),
        ]);
    }
}
