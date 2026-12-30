<?php

namespace App\Services\Finance;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Payments received for issued invoices. They are refunded, never edited or deleted. */
class PaymentService
{
    public const COMPLETED = 'completed';
    public const REFUNDED = 'refunded';

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly LedgerService $ledger,
    ) {}

    /** With an account, the money is also booked there as income. */
    public function record(User $actor, array $data): Payment
    {
        return DB::transaction(function () use ($actor, $data) {
            $invoice = $this->invoices->lock(Invoice::findOrFail($data['invoice_id']));
            abort_unless(in_array($invoice->status, InvoiceService::PAYABLE, true), 409, 'Payments are accepted only for issued, unpaid invoices.');

            $outstanding = $this->invoices->outstanding($invoice);
            if (bccomp((string) $data['amount'], $outstanding, 2) > 0) {
                throw ValidationException::withMessages([
                    'amount' => ["The amount is more than what is left to pay ({$outstanding} {$invoice->currency})."],
                ]);
            }

            $paidAt = Carbon::parse($data['paid_at'] ?? now());
            $metadata = null;
            if (! empty($data['account_id'])) {
                [$transaction] = $this->ledger->book($actor, [
                    'account_id' => $data['account_id'],
                    'type' => 'income',
                    'amount' => $data['amount'],
                    'currency' => $invoice->currency,
                    'description' => "Payment for invoice {$invoice->invoice_number}",
                    'reference' => $invoice->invoice_number,
                    'date' => $paidAt->toDateString(),
                ]);
                $metadata = ['transaction_id' => $transaction->id];
            }

            $payment = Payment::create(Arr::only($data, ['amount', 'method', 'reference', 'notes']) + [
                'organization_id' => $actor->organization_id,
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'currency' => $invoice->currency,
                'status' => self::COMPLETED,
                'paid_at' => $paidAt,
                'metadata' => $metadata,
                'created_by' => $actor->id,
            ]);

            $this->invoices->settle($invoice);

            return $payment;
        });
    }

    public function refund(User $actor, Payment $payment): Payment
    {
        return DB::transaction(function () use ($actor, $payment) {
            // Same order of locks as in record(): the invoice first.
            $invoice = $payment->invoice ? $this->invoices->lock($payment->invoice) : null;
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_if($payment->status !== self::COMPLETED, 409, 'The payment has already been refunded.');

            if ($transactionId = $payment->metadata['transaction_id'] ?? null) {
                $this->ledger->reverse($actor, $transactionId, forRefund: true);
            }

            $payment->update(['status' => self::REFUNDED]);
            if ($invoice) {
                $this->invoices->settle($invoice);
            }

            return $payment;
        });
    }
}
