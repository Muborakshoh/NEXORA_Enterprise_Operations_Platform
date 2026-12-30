<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Lead;
use App\Services\Crm\LeadService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeadController extends ResourceController
{
    protected string $model = Lead::class;
    protected string $key = 'leads';
    protected array $search = ['title', 'contact_name', 'contact_email', 'company'];
    protected array $filters = ['status', 'priority', 'source', 'assigned_to'];
    protected array $with = ['customer:id,name', 'assignedUser:id,name,email'];

    public function __construct(private readonly LeadService $leads) {}

    public function convert(Request $request, string $id): JsonResponse
    {
        $lead = $this->find($request, $id);
        $data = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'amount' => 'sometimes|required|decimal:0,2|min:0|max:999999999999.99',
        ]);

        return $this->ok($this->leads->convert($request->user(), $lead, $data)->refresh()->load('customer:id,name'), 201);
    }

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'title' => 'required|string|max:255',
            'source' => 'required|string|in:website,referral,cold_call,email,social_media,event,partner,other',
            // "converted" is set by the conversion only.
            'status' => 'sometimes|required|string|in:new,contacted,qualified,unqualified',
            'priority' => 'sometimes|required|string|in:low,medium,high,urgent',
            'value' => 'nullable|decimal:0,2|min:0|max:999999999999.99',
            'currency' => 'sometimes|required|string|regex:/^[A-Z]{3}$/',
            'contact_name' => 'required|string|max:255',
            'contact_email' => 'required|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'company' => 'nullable|string|max:255',
            'expected_close_date' => 'nullable|date',
            'description' => 'nullable|string|max:5000',
            'customer_id' => ['nullable', 'uuid', $this->own($request, 'customers')],
            'assigned_to' => ['nullable', 'uuid', $this->colleague($request)],
        ];
    }

    protected function change(Request $request, Model $item, array $data): Model
    {
        return $this->leads->update($item, $data);
    }
}
