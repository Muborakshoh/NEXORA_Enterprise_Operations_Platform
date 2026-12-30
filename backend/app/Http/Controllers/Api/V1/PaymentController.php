<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Payment;
use App\Services\Finance\PaymentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends ResourceController
{
    protected string $model = Payment::class;
    protected string $key = 'payments';
    protected array $search = ['reference', 'invoice.invoice_number', 'customer.name'];
    protected array $filters = ['status', 'method', 'invoice_id'];
    protected array $with = ['invoice:id,invoice_number', 'customer:id,name'];
    protected array $order = ['paid_at', 'desc'];

    public function __construct(private readonly PaymentService $payments) {}

    public function refund(Request $request, string $id): JsonResponse
    {
        return $this->ok($this->present($this->payments->refund($request->user(), $this->find($request, $id))));
    }

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'invoice_id' => ['required', 'uuid', $this->own($request, 'invoices')],
            'amount' => 'required|decimal:0,2|gt:0|max:9999999999999.99',
            'method' => 'required|string|in:bank_transfer,cash,credit_card,check,other',
            'account_id' => ['nullable', 'uuid', $this->own($request, 'accounts')],
            'reference' => 'nullable|string|max:255',
            'paid_at' => 'nullable|date|before_or_equal:tomorrow',
            'notes' => 'nullable|string|max:2000',
        ];
    }

    protected function create(Request $request, array $data): Model
    {
        return $this->payments->record($request->user(), $data);
    }
}
