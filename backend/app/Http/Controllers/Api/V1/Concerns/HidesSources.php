<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Services\Analytics\DataSourceRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Whatever is derived from a data source is visible only to those who may read the source. */
trait HidesSources
{
    protected function visible($query, Request $request, string $column = 'data_source')
    {
        return $query->whereNotIn($column, app(DataSourceRegistry::class)->hiddenFrom($request->user()));
    }

    protected function visibleModel(Request $request, string $model, string $id): Model
    {
        return $this->visible($model::where('organization_id', $request->user()->organization_id), $request)->findOrFail($id);
    }

    protected function readableSource(Request $request): array
    {
        return ['string', Rule::in(app(DataSourceRegistry::class)->idsFor($request->user()))];
    }
}
