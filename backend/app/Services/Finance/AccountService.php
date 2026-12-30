<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Organization;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class AccountService
{
    public function create(array $data): Account
    {
        return DB::transaction(function () use ($data) {
            $this->unsetOtherDefaults($data['organization_id'], $data);

            return Account::create(Arr::except($data, 'opening_balance') + ['balance' => $data['opening_balance'] ?? 0]);
        });
    }

    public function update(Account $account, array $data): Account
    {
        return DB::transaction(function () use ($account, $data) {
            $this->unsetOtherDefaults($account->organization_id, $data);
            $account->update($data);

            return $account;
        });
    }

    public function delete(Account $account): void
    {
        DB::transaction(function () use ($account) {
            $account = Account::whereKey($account->id)->lockForUpdate()->firstOrFail();
            abort_if(bccomp((string) $account->balance, '0', 2) !== 0, 409, 'Only an account with a zero balance can be deleted.');
            $account->delete();
        });
    }

    private function unsetOtherDefaults(string $organizationId, array $data): void
    {
        if (empty($data['is_default'])) {
            return;
        }

        Organization::whereKey($organizationId)->lockForUpdate()->first();
        Account::where('organization_id', $organizationId)->where('is_default', true)->update(['is_default' => false]);
    }
}
