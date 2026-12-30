<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_shows_the_figures_of_the_organization(): void
    {
        $other = $this->createUser();
        Customer::create(['organization_id' => $other->organization_id, 'name' => 'X', 'email' => 'x@example.test', 'created_by' => $other->id]);

        Sanctum::actingAs($user = $this->createUser());
        $customer = $this->postJson('/api/v1/customers', ['name' => 'C', 'email' => 'c@example.test'])->json('data.id');
        foreach (['USD', 'USD', 'EUR'] as $i => $currency) {
            Account::create([
                'organization_id' => $user->organization_id, 'name' => "A$i", 'type' => 'bank', 'currency' => $currency, 'balance' => 10, 'created_by' => $user->id,
            ]);
        }
        $invoice = $this->postJson('/api/v1/invoices', [
            'customer_id' => $customer, 'issue_date' => '2026-01-01', 'due_date' => '2026-01-02',
            'items' => [['description' => 'W', 'quantity' => 1, 'unit_price' => 100]],
        ])->json('data.id');
        $this->postJson("/api/v1/invoices/$invoice/send")->assertOk();
        $this->postJson('/api/v1/payments', ['invoice_id' => $invoice, 'amount' => 40, 'method' => 'cash'])->assertCreated();

        $this->getJson('/api/v1/overview')->assertOk()
            ->assertJsonPath('data.modules.crm.customers', 1)
            ->assertJsonPath('data.modules.finance.balances', [['currency' => 'EUR', 'amount' => '10.00'], ['currency' => 'USD', 'amount' => '20.00']])
            ->assertJsonPath('data.modules.finance.overdue_invoices', 1)
            ->assertJsonPath('data.modules.finance.overdue_amount', [['currency' => 'USD', 'amount' => '60.00']])
            ->assertJsonPath('data.modules.security.active_events', 0)
            // A customer, three accounts, an invoice and its two changes, a payment.
            ->assertJsonCount(8, 'data.recent_activity');
    }

    public function test_it_shows_only_permitted_modules(): void
    {
        Sanctum::actingAs($this->createUser(role: Role::Viewer));
        $this->getJson('/api/v1/overview')->assertOk()->assertJsonMissingPath('data.modules.security')
            ->assertJsonPath('data.recent_activity', null)->assertJsonPath('data.modules.crm.customers', 0);

        Sanctum::actingAs($this->createUser(role: null));
        $this->assertStringContainsString('"modules":{}', $this->getJson('/api/v1/overview')->assertOk()->getContent());
    }
}
