<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\Finance\LedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    use ParsesFilters;

    private const RELATIONS = ['account', 'category', 'createdBy:id,name,email'];

    public function __construct(private readonly LedgerService $ledger) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'type' => ['nullable', Rule::in(LedgerService::TYPES)],
            'status' => ['nullable', Rule::in([LedgerService::COMPLETED, LedgerService::REVERSED, LedgerService::REVERSAL])],
            'account_id' => ['nullable', 'uuid'],
            'category_id' => ['nullable', 'uuid'],
        ]);

        $query = Transaction::where('organization_id', $request->user()->organization_id);
        $this->applySearch($query, $request, ['description', 'reference']);
        $this->applyValues($query, $request, ['type', 'status', 'account_id', 'category_id']);
        $this->applyDates($query, $request, 'date');

        // Money is never added up across currencies.
        $summary = (clone $query)
            ->where('status', LedgerService::COMPLETED)
            ->whereIn('type', LedgerService::TYPES)
            ->selectRaw("
                currency,
                COALESCE(SUM(amount) FILTER (WHERE type = 'income'), 0)::numeric(20,2) AS total_income,
                COALESCE(SUM(amount) FILTER (WHERE type = 'expense'), 0)::numeric(20,2) AS total_expense,
                SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END)::numeric(20,2) AS net_amount
            ")
            ->groupBy('currency')
            ->orderBy('currency')
            ->toBase()
            ->get();

        return $this->page(
            $request,
            $query->with(self::RELATIONS)->orderByDesc('date')->orderByDesc('created_at'),
            'transactions',
            ['summary' => $summary],
        );
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->ok($this->orgModel($request, Transaction::class, $id, self::RELATIONS));
    }

    public function store(Request $request): JsonResponse
    {
        $organizationId = $request->user()->organization_id;
        $key = $this->idempotencyKey($request);

        $data = $request->validate([
            'account_id' => [
                'required', 'uuid',
                Rule::exists('accounts', 'id')->where('organization_id', $organizationId)->whereNull('deleted_at'),
            ],
            'type' => ['required', 'string', Rule::in(LedgerService::TYPES)],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'currency' => ['nullable', 'string', 'size:3'],
            'description' => ['required', 'string', 'max:255'],
            'category_id' => [
                'nullable', 'uuid',
                Rule::exists('transaction_categories', 'id')->where('organization_id', $organizationId),
            ],
            'reference' => ['nullable', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'tags' => ['nullable', 'array'],
            'metadata' => ['nullable', 'array'],
        ], [
            'type.in' => 'Only income and expense transactions are supported at the moment.',
        ]);

        [$transaction, $repeated] = $this->ledger->book($request->user(), $data, $key);
        $response = $this->ok($transaction->load(self::RELATIONS), $repeated ? 200 : 201);

        return $repeated ? $response->header('Idempotent-Replayed', 'true') : $response;
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'description' => ['sometimes', 'required', 'string', 'max:255'],
            'category_id' => [
                'nullable', 'uuid',
                Rule::exists('transaction_categories', 'id')->where('organization_id', $request->user()->organization_id),
            ],
            'reference' => ['nullable', 'string', 'max:255'],
            'date' => ['sometimes', 'required', 'date'],
            'tags' => ['nullable', 'array'],
            'metadata' => ['nullable', 'array'],
        ]);

        return $this->ok($this->ledger->describe($request->user(), $id, $data)->load(self::RELATIONS));
    }

    /** DELETE never removes a financial record: it books a reversal entry. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $reversal = $this->ledger->reverse($request->user(), $id);

        return $this->ok([
            'message' => 'Transaction reversed',
            'reversal' => $reversal->load(self::RELATIONS),
        ]);
    }

    private function idempotencyKey(Request $request): ?string
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null || $key === '') {
            return null;
        }
        if (! preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $key)) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Idempotency-Key must be 8-100 characters: letters, digits, . _ : -'],
            ]);
        }

        return $key;
    }
}
