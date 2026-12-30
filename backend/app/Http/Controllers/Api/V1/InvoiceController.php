<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Invoice;
use App\Services\Finance\InvoiceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceController extends ResourceController
{
    protected string $model = Invoice::class;
    protected string $key = 'invoices';
    protected array $search = ['invoice_number', 'customer.name'];
    protected array $filters = ['status', 'customer_id'];
    protected array $with = ['customer:id,name,email'];

    public function __construct(private readonly InvoiceService $invoices) {}

    public function send(Request $request, string $id): JsonResponse
    {
        return $this->ok($this->present($this->invoices->send($this->find($request, $id))));
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        return $this->ok($this->present($this->invoices->cancel($this->find($request, $id))));
    }

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'customer_id' => ['required', 'uuid', $this->own($request, 'customers')],
            'currency' => 'sometimes|required|string|regex:/^[A-Z]{3}$/',
            'issue_date' => 'required|date',
            'due_date' => 'required|date'.($item ? '' : '|after_or_equal:issue_date'),
            'items' => 'required|array|list|max:100',
            'items.*.description' => 'required|string|max:500',
            'items.*.quantity' => 'required|decimal:0,2|gt:0|max:9999999',
            'items.*.unit_price' => 'required|decimal:0,2|min:0|max:999999999.99',
            'tax_rate' => 'sometimes|required|decimal:0,2|between:0,100',
            'discount_rate' => 'sometimes|required|decimal:0,2|between:0,100',
            'notes' => 'nullable|string|max:5000',
            'terms' => 'nullable|string|max:5000',
        ];
    }

    protected function filter($query, Request $request): void
    {
        $overdue = $this->flag($request, 'overdue');
        if ($overdue === true) {
            $query->overdue();
        }
    }

    protected function query(Request $request)
    {
        return parent::query($request)->withPaid();
    }

    protected function present(Model $item): Model
    {
        return $this->model::withPaid()->with([...$this->with, 'payments'])->findOrFail($item->id);
    }

    protected function create(Request $request, array $data): Model
    {
        return $this->invoices->create($request->user(), $data);
    }

    protected function change(Request $request, Model $item, array $data): Model
    {
        return $this->invoices->update($item, $data);
    }

    protected function remove(Request $request, Model $item): void
    {
        $this->invoices->delete($item);
    }
}
