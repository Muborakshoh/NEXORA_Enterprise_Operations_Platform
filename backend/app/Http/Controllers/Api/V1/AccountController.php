<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Account;
use App\Services\Finance\AccountService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AccountController extends ResourceController
{
    protected string $model = Account::class;
    protected string $key = 'accounts';
    protected array $filters = ['type', 'currency'];
    protected array $flags = ['is_active'];
    protected array $order = ['name', 'asc'];

    public function __construct(private readonly AccountService $accounts) {}

    protected function rules(Request $request, ?Model $item): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:bank,cash,credit_card,savings,other',
            'description' => 'nullable|string|max:2000',
            'is_default' => 'sometimes|required|boolean',
            'is_active' => 'sometimes|required|boolean',
        ];

        // Later the balance follows from the transactions, and they are in the currency of the account.
        return $item ? $rules : $rules + [
            'currency' => 'required|string|regex:/^[A-Z]{3}$/',
            'opening_balance' => 'nullable|decimal:0,2|between:-999999999999.99,999999999999.99',
        ];
    }

    protected function create(Request $request, array $data): Model
    {
        return $this->accounts->create($this->owned($request, $data));
    }

    protected function change(Request $request, Model $item, array $data): Model
    {
        return $this->accounts->update($item, $data);
    }

    protected function remove(Request $request, Model $item): void
    {
        $this->accounts->delete($item);
    }
}
