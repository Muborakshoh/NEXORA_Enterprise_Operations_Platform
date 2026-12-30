<?php

namespace App\Services\Finance;

use App\Models\Invoice;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * draft -> sent -> partially_paid -> paid, or cancelled.
 * Only a draft can be edited or deleted; payments decide the rest.
 */
class InvoiceService
{
    public const STATUSES = ['draft', 'sent', 'partially_paid', 'paid', 'cancelled'];
    public const PAYABLE = ['sent', 'partially_paid'];

    private const MAX_TOTAL = '9999999999999.99';

    public function create(User $actor, array $data): Invoice
    {
        return DB::transaction(function () use ($actor, $data) {
            // One organization hands out one number at a time.
            Organization::whereKey($actor->organization_id)->lockForUpdate()->firstOrFail();

            return Invoice::create($this->totals($data) + $data + [
                'organization_id' => $actor->organization_id,
                'invoice_number' => $this->nextNumber($actor->organization_id),
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);
        });
    }

    public function update(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = $this->lock($invoice);
            abort_if($invoice->status !== 'draft', 409, 'Only a draft invoice can be edited.');

            $data += $invoice->only(['items', 'tax_rate', 'discount_rate', 'issue_date', 'due_date']);
            if (Carbon::parse($data['due_date'])->lt(Carbon::parse($data['issue_date']))) {
                throw ValidationException::withMessages(['due_date' => ['The due date cannot be before the issue date.']]);
            }
            $invoice->update($this->totals($data) + $data);

            return $invoice;
        });
    }

    public function send(Invoice $invoice): Invoice
    {
        return $this->move($invoice, ['draft'], 'sent', 'Only a draft invoice can be issued.');
    }

    public function cancel(Invoice $invoice): Invoice
    {
        return $this->move($invoice, ['draft', 'sent'], 'cancelled', 'An invoice with payments cannot be cancelled. Refund the payments first.');
    }

    public function delete(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice = $this->lock($invoice);
            abort_if($invoice->status !== 'draft', 409, 'Only a draft invoice can be deleted. Cancel this one instead.');
            $invoice->delete();
        });
    }

    /** Sets the status from the completed payments. The invoice row must be locked. */
    public function settle(Invoice $invoice): void
    {
        $paid = $this->paid($invoice);

        $status = match (true) {
            bccomp($paid, (string) $invoice->total, 2) >= 0 => 'paid',
            bccomp($paid, '0', 2) > 0 => 'partially_paid',
            default => 'sent',
        };

        $invoice->update(['status' => $status, 'paid_date' => $status === 'paid' ? now()->toDateString() : null]);
    }

    public function outstanding(Invoice $invoice): string
    {
        return bcsub((string) $invoice->total, $this->paid($invoice), 2);
    }

    public function lock(Invoice $invoice): Invoice
    {
        return Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
    }

    private function paid(Invoice $invoice): string
    {
        return bcadd((string) ($invoice->payments()->where('status', PaymentService::COMPLETED)->sum('amount') ?: '0'), '0', 2);
    }

    private function move(Invoice $invoice, array $from, string $to, string $message): Invoice
    {
        return DB::transaction(function () use ($invoice, $from, $to, $message) {
            $invoice = $this->lock($invoice);
            abort_unless(in_array($invoice->status, $from, true), 409, $message);
            $invoice->update(['status' => $to]);

            return $invoice;
        });
    }

    /** The server counts the money; totals sent by a client are never used. */
    private function totals(array $data): array
    {
        $subtotal = '0.00';
        $items = [];
        foreach ($data['items'] as $item) {
            $total = $this->round(bcmul((string) $item['quantity'], (string) $item['unit_price'], 4));
            $subtotal = bcadd($subtotal, $total, 2);
            $items[] = [
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'total' => $total,
            ];
        }

        $discount = $this->percent($subtotal, (string) ($data['discount_rate'] ?? 0));
        $tax = $this->percent(bcsub($subtotal, $discount, 2), (string) ($data['tax_rate'] ?? 0));
        $total = bcadd(bcsub($subtotal, $discount, 2), $tax, 2);

        if (bccomp($subtotal, self::MAX_TOTAL, 2) > 0 || bccomp($total, self::MAX_TOTAL, 2) > 0) {
            throw ValidationException::withMessages(['items' => ['The total of the invoice is too large.']]);
        }

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total' => $total,
        ];
    }

    private function percent(string $amount, string $rate): string
    {
        return $this->round(bcdiv(bcmul($amount, $rate, 6), '100', 6));
    }

    private function round(string $amount): string
    {
        return bcadd($amount, '0.005', 2);
    }

    private function nextNumber(string $organizationId): string
    {
        $prefix = 'INV-'.now()->year.'-';

        // Deleted invoices keep their number.
        $last = Invoice::withTrashed()
            ->where('organization_id', $organizationId)
            ->whereRaw('invoice_number ~ ?', ['^'.$prefix.'[0-9]{1,9}$'])
            ->selectRaw('max(substring(invoice_number from ?::int)::int) as last', [strlen($prefix) + 1])
            ->value('last');

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
