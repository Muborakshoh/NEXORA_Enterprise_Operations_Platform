<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

trait ParsesFilters
{
    /** Принимает ?key=a,b или ?key[]=a&key[]=b и возвращает массив значений. */
    protected function csv(Request $request, string $key): array
    {
        return collect(Arr::wrap($request->input($key)))
            ->filter(fn ($v) => is_scalar($v))
            ->flatMap(fn ($v) => explode(',', (string) $v))
            ->map(fn ($v) => trim($v))
            ->filter()
            ->values()
            ->all();
    }

    protected function limitOffset(Request $request, int $default = 50, int $max = 200): array
    {
        $limit = min(max((int) $request->input('limit', $default), 1), $max);
        $offset = max((int) $request->input('offset', 0), 0);

        return [$limit, $offset];
    }

    protected function applyDates($query, Request $request, string $column = 'created_at')
    {
        $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
        ]);

        // Stored in UTC, while the client may send any offset.
        if ($request->filled('date_from')) {
            $query->where($column, '>=', Carbon::parse($request->input('date_from'))->utc());
        }
        if ($request->filled('date_to')) {
            $to = Carbon::parse($request->input('date_to'));
            // A date without a time includes that whole day.
            $wholeDay = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('date_to'));
            $query->where($column, '<=', $wholeDay ? $to->endOfDay() : $to->utc());
        }

        return $query;
    }

    /** ?column=a,b for each of the columns. */
    protected function applyValues($query, Request $request, array $columns)
    {
        foreach ($columns as $column) {
            if ($values = $this->csv($request, $column)) {
                $query->whereIn($column, $values);
            }
        }

        return $query;
    }

    /** ?column=true|false. */
    protected function applyFlag($query, Request $request, string $column)
    {
        $value = $this->flag($request, $column);

        return $value === null ? $query : $query->where($column, $value);
    }

    protected function flag(Request $request, string $key): ?bool
    {
        $request->validate([$key => 'nullable|in:true,false,1,0']);

        return $request->filled($key) ? $request->boolean($key) : null;
    }

    /** ?search=text in any of the columns; "relation.column" looks into a relation. */
    protected function applySearch($query, Request $request, array $columns)
    {
        $request->validate(['search' => 'nullable|string|max:100']);

        if (! $request->filled('search')) {
            return $query;
        }

        $like = '%'.addcslashes($request->input('search'), '%_\\').'%';

        return $query->where(function ($q) use ($columns, $like) {
            foreach ($columns as $column) {
                str_contains($column, '.')
                    ? $q->orWhereRelation(Str::before($column, '.'), Str::after($column, '.'), 'ilike', $like)
                    : $q->orWhere($column, 'ilike', $like);
            }
        });
    }

    /** The answer of a list endpoint: {<key>: [...], total, ...$extra}, paged by ?limit and ?offset. */
    protected function page(Request $request, $query, string $key, array $extra = []): JsonResponse
    {
        [$limit, $offset] = $this->limitOffset($request);
        $total = (clone $query)->count();

        // Without the id, rows with equal sort values could move between pages.
        $items = $query->orderBy('id')->skip($offset)->take($limit)->get();

        return $this->ok([$key => $items, 'total' => $total] + $extra);
    }

    /** Number of rows per status: {total, <status>: n, ...}. */
    protected function countByStatus($query, array $statuses): array
    {
        $counts = $query->toBase()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return ['total' => (int) $counts->sum()]
            + array_map(fn ($status) => (int) ($counts[$status] ?? 0), array_combine($statuses, $statuses));
    }

    protected function orgModel(Request $request, string $model, string $id, array $with = [])
    {
        abort_unless(Str::isUuid($id), 404);

        return $model::where('organization_id', $request->user()->organization_id)
            ->with($with)
            ->findOrFail($id);
    }

    protected function ok(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data], $status);
    }
}
