<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class CustomerController extends ResourceController
{
    protected string $model = Customer::class;
    protected string $key = 'customers';
    protected array $search = ['name', 'email', 'company'];
    protected array $filters = ['status', 'assigned_to'];
    protected array $with = ['assignedUser:id,name,email', 'createdBy:id,name,email'];

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'company' => 'nullable|string|max:255',
            'position' => 'nullable|string|max:255',
            'status' => 'sometimes|required|string|in:active,inactive,prospect,churned',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:50',
            'metadata' => 'nullable|array',
            'assigned_to' => ['nullable', 'uuid', $this->colleague($request)],
        ];
    }

    protected function present(Model $item): Model
    {
        return parent::present($item)->loadCount(['leads', 'deals', 'invoices']);
    }
}
