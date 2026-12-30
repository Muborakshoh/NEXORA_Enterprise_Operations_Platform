<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private string $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->user = $this->createUser());
        $this->customer = $this->customerOf($this->user);
    }

    private function customerOf(User $user): string
    {
        return Customer::create([
            'organization_id' => $user->organization_id, 'name' => 'Ada', 'email' => 'ada@example.test', 'created_by' => $user->id,
        ])->id;
    }

    private function account(array $attributes = []): string
    {
        return $this->postJson('/api/v1/accounts', $attributes + ['name' => 'Main', 'type' => 'bank', 'currency' => 'USD'])
            ->assertCreated()->json('data.id');
    }

    private function invoiceData(array $attributes = []): array
    {
        return $attributes + [
            'customer_id' => $this->customer,
            'issue_date' => '2026-01-01',
            'due_date' => '2026-01-31',
            'items' => [['description' => 'Work', 'quantity' => 2, 'unit_price' => 50]],
        ];
    }

    private function sentInvoice(array $attributes = []): string
    {
        $id = $this->postJson('/api/v1/invoices', $this->invoiceData($attributes))->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/$id/send")->assertOk()->assertJsonPath('data.status', 'sent');

        return $id;
    }

    private function pay(string $invoice, mixed $amount, array $attributes = [])
    {
        return $this->postJson('/api/v1/payments', $attributes + ['invoice_id' => $invoice, 'amount' => $amount, 'method' => 'cash']);
    }

    public function test_the_balance_of_an_account_is_set_once_and_then_only_by_transactions(): void
    {
        $id = $this->account(['opening_balance' => '100.50']);
        $this->getJson("/api/v1/accounts/$id")->assertJsonPath('data.balance', '100.50');

        $this->putJson("/api/v1/accounts/$id", ['name' => 'Renamed', 'balance' => 9999, 'opening_balance' => 9999, 'currency' => 'EUR'])->assertOk();

        $account = Account::findOrFail($id);
        $this->assertSame(['Renamed', '100.50', 'USD'], [$account->name, $account->balance, $account->currency]);
    }

    public function test_only_one_account_is_the_default(): void
    {
        $first = $this->account(['is_default' => true]);
        $second = $this->account(['is_default' => true]);

        $this->assertSame([$second], Account::where('is_default', true)->pluck('id')->all());
        $this->putJson("/api/v1/accounts/$first", ['is_default' => true])->assertOk();
        $this->assertSame([$first], Account::where('is_default', true)->pluck('id')->all());
    }

    public function test_an_account_with_money_is_not_deleted(): void
    {
        $this->deleteJson('/api/v1/accounts/'.$this->account(['opening_balance' => 1]))->assertConflict();
        $this->deleteJson('/api/v1/accounts/'.$this->account())->assertOk();
    }

    public function test_a_used_category_is_not_deleted(): void
    {
        $category = $this->postJson('/api/v1/transaction-categories', ['name' => 'Sales', 'type' => 'income'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/transaction-categories', ['name' => 'Sales', 'type' => 'expense'])->assertJsonValidationErrors('name');
        $this->putJson("/api/v1/transaction-categories/$category", ['name' => 'Sales'])->assertOk();
        $this->putJson("/api/v1/transaction-categories/$category", ['type' => 'expense'])->assertJsonValidationErrors('type');

        $this->postJson('/api/v1/transactions', [
            'account_id' => $this->account(), 'type' => 'income', 'amount' => 1, 'description' => 'T', 'date' => '2026-01-01', 'category_id' => $category,
        ])->assertCreated()->assertJsonPath('data.category.name', 'Sales');
        $this->deleteJson("/api/v1/transaction-categories/$category")->assertConflict();
    }

    public function test_the_server_counts_an_invoice(): void
    {
        $this->postJson('/api/v1/invoices', $this->invoiceData([
            'items' => [
                ['description' => 'A', 'quantity' => 3, 'unit_price' => 19.99, 'total' => 1],
                ['description' => 'B', 'quantity' => 0.5, 'unit_price' => 0.25],
            ],
            'discount_rate' => 10,
            'tax_rate' => 7.25,
            'total' => 1,
            'status' => 'paid',
        ]))->assertCreated()
            ->assertJsonPath('data.items.0.total', '59.97')
            ->assertJsonPath('data.items.1.total', '0.13')
            ->assertJsonPath('data.subtotal', '60.10')
            ->assertJsonPath('data.discount_amount', '6.01')
            ->assertJsonPath('data.tax_amount', '3.92')
            ->assertJsonPath('data.total', '58.01')
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_invoices_are_numbered_per_organization_and_numbers_are_not_reused(): void
    {
        $this->travelTo('2026-05-05');
        $create = fn () => $this->postJson('/api/v1/invoices', $this->invoiceData())->assertCreated()->json('data');

        $this->assertSame('INV-2026-0001', $create()['invoice_number']);
        $second = $create();
        $this->assertSame('INV-2026-0002', $second['invoice_number']);
        $this->deleteJson("/api/v1/invoices/{$second['id']}")->assertOk();
        $this->assertSame('INV-2026-0003', $create()['invoice_number']);

        Sanctum::actingAs($other = $this->createUser());
        $this->customer = $this->customerOf($other);
        $this->assertSame('INV-2026-0001', $create()['invoice_number']);
    }

    public function test_only_a_draft_can_be_edited_or_deleted(): void
    {
        $id = $this->postJson('/api/v1/invoices', $this->invoiceData())->json('data.id');
        $this->putJson("/api/v1/invoices/$id", ['tax_rate' => 10])->assertOk()->assertJsonPath('data.total', '110.00');
        $this->putJson("/api/v1/invoices/$id", ['due_date' => '2025-12-31'])->assertJsonValidationErrors('due_date');
        $this->putJson("/api/v1/invoices/$id", ['items' => []])->assertJsonValidationErrors('items');

        $this->postJson("/api/v1/invoices/$id/send")->assertOk();
        $this->putJson("/api/v1/invoices/$id", ['tax_rate' => 0])->assertConflict();
        $this->deleteJson("/api/v1/invoices/$id")->assertConflict();
        $this->postJson("/api/v1/invoices/$id/send")->assertConflict();
        $this->postJson("/api/v1/invoices/$id/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->pay($id, 1)->assertConflict();
    }

    public function test_payments_settle_an_invoice_and_are_booked_to_the_account(): void
    {
        $account = $this->account();
        $invoice = $this->sentInvoice();

        $this->pay($invoice, 100.01)->assertJsonValidationErrors('amount');
        $this->pay($invoice, 30, ['account_id' => $account])->assertCreated()->assertJsonPath('data.customer_id', $this->customer);
        $this->getJson("/api/v1/invoices/$invoice")
            ->assertJsonPath('data.status', 'partially_paid')->assertJsonPath('data.paid_amount', '30.00');
        $this->postJson("/api/v1/invoices/$invoice/cancel")->assertConflict();

        $this->pay($invoice, 70)->assertCreated();
        $this->getJson("/api/v1/invoices/$invoice")->assertJsonPath('data.status', 'paid');
        $this->pay($invoice, 0.01)->assertConflict();

        $this->assertSame('30.00', Account::findOrFail($account)->balance);
        $this->assertSame(1, Transaction::count());
    }

    public function test_a_refund_reopens_the_invoice_and_takes_the_money_back(): void
    {
        $account = $this->account();
        $invoice = $this->sentInvoice();
        $payment = $this->pay($invoice, 100, ['account_id' => $account])->json('data.id');

        // The booking cannot be taken back behind the back of the payment.
        $this->deleteJson('/api/v1/transactions/'.Transaction::sole()->id)->assertConflict();

        $this->postJson("/api/v1/payments/$payment/refund")->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->postJson("/api/v1/payments/$payment/refund")->assertConflict();

        $this->getJson("/api/v1/invoices/$invoice")->assertJsonPath('data.status', 'sent')->assertJsonPath('data.paid_date', null);
        $this->assertSame('0.00', Account::findOrFail($account)->balance);
        $this->pay($invoice, 100)->assertCreated();
    }

    public function test_a_payment_in_another_currency_changes_nothing(): void
    {
        $account = $this->account(['currency' => 'EUR']);
        $invoice = $this->sentInvoice();

        $this->pay($invoice, 10, ['account_id' => $account])->assertJsonValidationErrors('currency');

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('sent', Invoice::findOrFail($invoice)->status);
    }

    public function test_money_of_another_organization_is_out_of_reach(): void
    {
        $invoice = $this->sentInvoice();
        $account = $this->account();
        Sanctum::actingAs($other = $this->createUser());
        $this->customer = $this->customerOf($other);

        $this->pay($invoice, 1)->assertJsonValidationErrors('invoice_id');
        $this->pay($this->sentInvoice(), 1, ['account_id' => $account])->assertJsonValidationErrors('account_id');
    }

    public function test_overdue_invoices_are_found(): void
    {
        $this->travelTo('2026-02-01');
        $late = $this->sentInvoice();
        $this->sentInvoice(['due_date' => '2026-02-01']);
        $this->postJson('/api/v1/invoices', $this->invoiceData());

        $this->getJson('/api/v1/invoices?overdue=true')->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.invoices.0.id', $late)->assertJsonPath('data.invoices.0.is_overdue', true);
    }

    public function test_invoice_and_payment_changes_are_audited(): void
    {
        $this->pay($this->sentInvoice(), 5)->assertCreated();

        $log = AuditLog::where('resource_type', 'invoice')->where('action', 'create')->sole();
        $this->assertStringStartsWith('INV-', $log->resource_name);
        $this->assertSame(1, AuditLog::where('resource_type', 'payment')->count());
    }
}
