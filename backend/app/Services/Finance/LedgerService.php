<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Models\User;
use App\Services\SecurityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The only place that changes account balances: each change is a transaction. */
class LedgerService
{
    public const TYPES = ['income', 'expense'];

    public const COMPLETED = 'completed';
    public const REVERSED = 'reversed';
    public const REVERSAL = 'reversal';

    /**
     * Books an income or an expense and moves the balance.
     * With a key, repeating the same request answers the first transaction.
     *
     * @return array{0: Transaction, 1: bool} the transaction and whether it is a repeat
     */
    public function book(User $actor, array $data, ?string $key = null): array
    {
        $amount = number_format((float) $data['amount'], 2, '.', '');

        if ($existing = $this->findByKey($actor->organization_id, $key)) {
            return [$this->sameRequest($existing, $data, $amount), true];
        }

        try {
            return [DB::transaction(function () use ($actor, $data, $amount, $key) {
                $account = Account::query()
                    ->where('organization_id', $actor->organization_id)
                    ->whereKey($data['account_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertAccountUsable($account, $data['currency'] ?? null);
                $this->assertCategoryMatches($actor->organization_id, $data['category_id'] ?? null, $data['type']);

                $transaction = Transaction::create([
                    'organization_id' => $actor->organization_id,
                    'account_id' => $account->id,
                    'type' => $data['type'],
                    'amount' => $amount,
                    'currency' => $account->currency,
                    'description' => $data['description'],
                    'category_id' => $data['category_id'] ?? null,
                    'reference' => $data['reference'] ?? null,
                    'date' => $data['date'],
                    'status' => self::COMPLETED,
                    'tags' => $data['tags'] ?? null,
                    'metadata' => $data['metadata'] ?? null,
                    'created_by' => $actor->id,
                    'idempotency_key' => $key,
                ]);

                $this->moveBalance($account, $transaction->type, $amount);

                SecurityLogger::audit($actor, 'create', 'transaction', $transaction->id, $transaction->description, request(), [
                    'type' => $transaction->type,
                    'amount' => $amount,
                    'currency' => $account->currency,
                    'account_id' => $account->id,
                ]);

                return $transaction;
            }), false];
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent request with the same key won the race.
            $existing = $this->findByKey($actor->organization_id, $key) ?? throw $e;

            return [$this->sameRequest($existing, $data, $amount), true];
        }
    }

    /** Amount, type, account and currency never change: money is corrected by a reversal. */
    public function describe(User $actor, string $id, array $data): Transaction
    {
        return DB::transaction(function () use ($actor, $id, $data) {
            $transaction = $this->locked($actor, $id);

            abort_if($transaction->status !== self::COMPLETED, 409, 'Only completed transactions can be edited.');

            if (array_key_exists('category_id', $data)) {
                $this->assertCategoryMatches($actor->organization_id, $data['category_id'], $transaction->type);
            }

            $transaction->fill($data);
            $dirty = $transaction->getDirty();
            $old = array_intersect_key($transaction->getOriginal(), $dirty);
            $transaction->save();

            if ($dirty !== []) {
                SecurityLogger::audit($actor, 'update', 'transaction', $transaction->id, $transaction->description, request(), [
                    'old' => $old,
                    'new' => $dirty,
                ]);
            }

            return $transaction;
        });
    }

    /** Never removes a financial record: books the opposite entry and marks the original. */
    public function reverse(User $actor, string $id, bool $forRefund = false): Transaction
    {
        return DB::transaction(function () use ($actor, $id, $forRefund) {
            $original = $this->locked($actor, $id);

            abort_if($original->status !== self::COMPLETED, 409, 'The transaction has already been reversed.');
            abort_unless(in_array($original->type, self::TYPES, true), 409, 'Reversal is not supported for this transaction type yet.');
            abort_if(
                ! $forRefund && $this->belongsToPayment($original),
                409,
                'This transaction belongs to a payment. Refund the payment instead.',
            );

            $account = Account::withTrashed()
                ->where('organization_id', $actor->organization_id)
                ->whereKey($original->account_id)
                ->lockForUpdate()
                ->firstOrFail();

            $amount = (string) $original->amount;
            $oppositeType = $original->type === 'income' ? 'expense' : 'income';

            $reversal = Transaction::create([
                'organization_id' => $actor->organization_id,
                'account_id' => $account->id,
                'type' => $oppositeType,
                'amount' => $amount,
                'currency' => $original->currency,
                'description' => 'Reversal: '.Str::limit($original->description, 240, ''),
                'reference' => $original->reference,
                'date' => now()->toDateString(),
                'status' => self::REVERSAL,
                'metadata' => ['reversal_of' => $original->id],
                'created_by' => $actor->id,
            ]);

            $this->moveBalance($account, $oppositeType, $amount);

            $original->update([
                'status' => self::REVERSED,
                'metadata' => array_merge($original->metadata ?? [], ['reversed_by' => $reversal->id]),
            ]);

            SecurityLogger::audit($actor, 'custom', 'transaction', $original->id, $original->description, request(), [
                'operation' => 'reverse',
                'reversal_id' => $reversal->id,
                'amount' => $amount,
                'currency' => $original->currency,
                'account_id' => $account->id,
            ]);

            return $reversal;
        });
    }

    private function locked(User $actor, string $id): Transaction
    {
        return Transaction::query()
            ->where('organization_id', $actor->organization_id)
            ->whereKey($id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function belongsToPayment(Transaction $transaction): bool
    {
        return Payment::where('organization_id', $transaction->organization_id)
            ->where('metadata->transaction_id', $transaction->id)
            ->where('status', PaymentService::COMPLETED)
            ->exists();
    }

    private function findByKey(string $organizationId, ?string $key): ?Transaction
    {
        return $key === null ? null : Transaction::query()
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $key)
            ->first();
    }

    private function sameRequest(Transaction $existing, array $data, string $amount): Transaction
    {
        abort_unless(
            $existing->account_id === $data['account_id']
                && $existing->type === $data['type']
                && (string) $existing->amount === $amount,
            409,
            'Idempotency-Key was already used with a different request.',
        );

        return $existing;
    }

    private function assertAccountUsable(Account $account, ?string $currency): void
    {
        if (! $account->is_active) {
            throw ValidationException::withMessages(['account_id' => ['The account is inactive.']]);
        }
        if ($currency !== null && strtoupper($currency) !== strtoupper($account->currency)) {
            throw ValidationException::withMessages([
                'currency' => ["The transaction currency must match the account currency ({$account->currency})."],
            ]);
        }
    }

    private function assertCategoryMatches(string $organizationId, ?string $categoryId, string $type): void
    {
        if ($categoryId === null) {
            return;
        }

        $category = TransactionCategory::query()
            ->where('organization_id', $organizationId)
            ->find($categoryId);

        if ($category === null || $category->type !== $type) {
            throw ValidationException::withMessages([
                'category_id' => ['The category type does not match the transaction type.'],
            ]);
        }
    }

    /** Must be called inside a DB transaction with the account row locked. */
    private function moveBalance(Account $account, string $type, string $amount): void
    {
        $type === 'income'
            ? $account->increment('balance', $amount)
            : $account->decrement('balance', $amount);
    }
}
