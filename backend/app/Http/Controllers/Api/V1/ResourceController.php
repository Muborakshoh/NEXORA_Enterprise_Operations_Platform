<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * List, read, create, change and delete records of the user's organization.
 * Whatever a module needs beyond that lives in its service.
 */
abstract class ResourceController extends Controller
{
    use ParsesFilters;

    /** @var class-string<Model> */
    protected string $model;

    /** Name of the list in the answer. */
    protected string $key;

    /** @var list<string> */
    protected array $search = ['name'];

    /** @var list<string> */
    protected array $filters = [];

    /** @var list<string> */
    protected array $flags = [];

    /** @var list<string> */
    protected array $with = [];

    /** @var array{string, string} */
    protected array $order = ['created_at', 'desc'];

    /** Validation of a new record; on a change only the fields that were sent are checked. */
    abstract protected function rules(Request $request, ?Model $item): array;

    public function index(Request $request): JsonResponse
    {
        $query = $this->query($request)->with($this->with);
        $this->applySearch($query, $request, $this->search);
        $this->assertIdentifiers($request);
        $this->applyValues($query, $request, $this->filters);
        foreach ($this->flags as $flag) {
            $this->applyFlag($query, $request, $flag);
        }
        $this->filter($query, $request);

        $extra = $this->summary($request, clone $query);

        return $this->page($request, $query->orderBy(...$this->order), $this->key, $extra);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->ok($this->present($this->find($request, $id)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules($request, null));

        return $this->ok($this->present($this->create($request, $data)->refresh()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $item = $this->find($request, $id);

        $rules = [];
        foreach ($this->rules($request, $item) as $field => $rule) {
            $rule = is_string($rule) ? explode('|', $rule) : $rule;
            $rules[$field] = str_contains($field, '.') ? $rule : ['sometimes', ...$rule];
        }

        return $this->ok($this->present($this->change($request, $item, $request->validate($rules))->refresh()));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->remove($request, $this->find($request, $id));

        return $this->ok(null);
    }

    /** The database fails on ?customer_id=abc. */
    private function assertIdentifiers(Request $request): void
    {
        foreach ($this->filters as $column) {
            if ((str_ends_with($column, '_id') || $column === 'assigned_to') && $request->has($column)) {
                foreach ($this->csv($request, $column) as $value) {
                    validator([$column => $value], [$column => 'uuid'])->validate();
                }
            }
        }
    }

    /** Extra conditions of the list. */
    protected function filter($query, Request $request): void {}

    /** Extra fields of the list answer. */
    protected function summary(Request $request, $query): array
    {
        return [];
    }

    protected function create(Request $request, array $data): Model
    {
        return $this->model::create($this->owned($request, $data));
    }

    protected function change(Request $request, Model $item, array $data): Model
    {
        $item->update($data);

        return $item;
    }

    protected function remove(Request $request, Model $item): void
    {
        $item->delete();
    }

    protected function present(Model $item): Model
    {
        return $item->load($this->with);
    }

    protected function query(Request $request)
    {
        return $this->model::where('organization_id', $request->user()->organization_id);
    }

    protected function find(Request $request, string $id): Model
    {
        return $this->orgModel($request, $this->model, $id);
    }

    /** The organization and the author always come from the session, never from the request. */
    protected function owned(Request $request, array $data): array
    {
        $data['organization_id'] = $request->user()->organization_id;
        if ((new $this->model)->isFillable('created_by')) {
            $data['created_by'] = $request->user()->id;
        }

        return $data;
    }

    /** The referenced row belongs to the same organization and is not deleted. */
    protected function own(Request $request, string $table, bool $softDeletes = true): Exists
    {
        $rule = Rule::exists($table, 'id')->where('organization_id', $request->user()->organization_id);

        return $softDeletes ? $rule->whereNull('deleted_at') : $rule;
    }

    /** A colleague who still has a role in the organization. */
    protected function colleague(Request $request): Exists
    {
        return Rule::exists('organization_user', 'user_id')->where('organization_id', $request->user()->organization_id);
    }
}
