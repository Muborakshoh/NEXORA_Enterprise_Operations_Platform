<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Deal;
use App\Services\Crm\DealService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DealController extends ResourceController
{
    protected string $model = Deal::class;
    protected string $key = 'deals';
    protected array $search = ['title', 'customer.name'];
    protected array $filters = ['stage', 'status', 'owner_id', 'customer_id'];
    protected array $with = ['customer:id,name', 'owner:id,name,email'];

    public function __construct(private readonly DealService $deals) {}

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'customer_id' => ['required', 'uuid', $this->own($request, 'customers')],
            'amount' => 'required|decimal:0,2|min:0|max:999999999999.99',
            'currency' => 'sometimes|required|string|regex:/^[A-Z]{3}$/',
            'probability' => 'sometimes|required|integer|between:0,100',
            'stage' => ['sometimes', 'required', Rule::in(DealService::STAGES)],
            'owner_id' => ['sometimes', 'required', 'uuid', $this->colleague($request)],
            'expected_close_date' => 'nullable|date',
            'lost_reason' => 'nullable|string|max:1000',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:50',
        ];
    }

    protected function create(Request $request, array $data): Model
    {
        return $this->deals->create($this->owned($request, $data) + ['owner_id' => $request->user()->id]);
    }

    protected function change(Request $request, Model $item, array $data): Model
    {
        return $this->deals->update($item, $data);
    }
}
