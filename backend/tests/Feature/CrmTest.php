<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->user = $this->createUser());
    }

    private function customer(?User $of = null): Customer
    {
        $of ??= $this->user;

        return Customer::create([
            'organization_id' => $of->organization_id, 'name' => 'Ada', 'email' => 'ada@example.test', 'created_by' => $of->id,
        ]);
    }

    private function lead(array $attributes = []): array
    {
        return $this->postJson('/api/v1/leads', $attributes + [
            'title' => 'Big order', 'source' => 'website', 'contact_name' => 'Ada', 'contact_email' => 'Ada@example.test', 'value' => 150.5,
        ])->assertCreated()->json('data');
    }

    public function test_a_lead_is_created_changed_found_and_deleted(): void
    {
        $lead = $this->lead();
        $this->assertSame(['new', 'medium', 'USD', '150.50'], [$lead['status'], $lead['priority'], $lead['currency'], $lead['value']]);
        $this->lead(['title' => 'Other', 'contact_name' => 'Bob']);

        $this->putJson("/api/v1/leads/{$lead['id']}", ['status' => 'qualified'])->assertOk()->assertJsonPath('data.title', 'Big order');
        $this->getJson('/api/v1/leads?status=qualified&search=big')->assertJsonPath('data.total', 1);

        $this->deleteJson("/api/v1/leads/{$lead['id']}")->assertOk();
        $this->getJson("/api/v1/leads/{$lead['id']}")->assertNotFound();
        $this->getJson('/api/v1/leads')->assertJsonPath('data.total', 1);
    }

    public function test_wrong_values_are_rejected(): void
    {
        $this->postJson('/api/v1/leads', ['value' => -1, 'currency' => 'dollars', 'source' => 'x', 'contact_email' => 'no'])
            ->assertJsonValidationErrors(['title', 'contact_name', 'value', 'currency', 'source', 'contact_email']);
        $id = $this->lead()['id'];
        $this->putJson("/api/v1/leads/$id", ['status' => 'converted'])->assertJsonValidationErrors('status');
        $this->putJson("/api/v1/leads/$id", ['title' => ''])->assertJsonValidationErrors('title');
    }

    public function test_records_of_another_organization_cannot_be_referenced(): void
    {
        $stranger = $this->createUser();
        $foreign = $this->customer($stranger)->id;

        $this->postJson('/api/v1/deals', ['title' => 'D', 'customer_id' => $foreign, 'amount' => 1])->assertJsonValidationErrors('customer_id');
        $own = $this->customer()->id;
        $this->postJson('/api/v1/deals', ['title' => 'D', 'customer_id' => $own, 'amount' => 1, 'owner_id' => $stranger->id])
            ->assertJsonValidationErrors('owner_id');
        $this->putJson("/api/v1/customers/$own", ['assigned_to' => $stranger->id])->assertJsonValidationErrors('assigned_to');
    }

    public function test_a_lead_is_converted_once_into_a_customer_and_a_deal(): void
    {
        $lead = $this->lead();

        $deal = $this->postJson("/api/v1/leads/{$lead['id']}/convert")->assertCreated()
            ->assertJsonPath('data.amount', '150.50')
            ->assertJsonPath('data.customer.name', 'Ada')
            ->assertJsonPath('data.status', 'open')
            ->json('data');

        $this->getJson("/api/v1/leads/{$lead['id']}")
            ->assertJsonPath('data.status', 'converted')->assertJsonPath('data.customer_id', $deal['customer_id']);
        $this->postJson("/api/v1/leads/{$lead['id']}/convert")->assertConflict();
        $this->putJson("/api/v1/leads/{$lead['id']}", ['status' => 'new'])->assertConflict();
        $this->assertSame(1, Deal::count());
    }

    public function test_conversion_reuses_a_customer_with_the_same_email_of_the_same_organization(): void
    {
        $this->customer($this->createUser());
        $own = $this->customer();

        $this->postJson("/api/v1/leads/{$this->lead()['id']}/convert")->assertCreated()->assertJsonPath('data.customer_id', $own->id);
        $this->assertSame(2, Customer::count());
    }

    public function test_the_stage_decides_the_outcome_of_a_deal(): void
    {
        $id = $this->postJson('/api/v1/deals', ['title' => 'D', 'customer_id' => $this->customer()->id, 'amount' => 10])
            ->assertCreated()->assertJsonPath('data.owner_id', $this->user->id)->json('data.id');

        $this->putJson("/api/v1/deals/$id", ['stage' => 'closed_lost', 'lost_reason' => 'Price', 'probability' => 70])
            ->assertJsonPath('data.status', 'lost')->assertJsonPath('data.probability', 0)->assertJsonPath('data.lost_reason', 'Price');
        $won = $this->putJson("/api/v1/deals/$id", ['stage' => 'closed_won'])
            ->assertJsonPath('data.status', 'won')->assertJsonPath('data.probability', 100)->assertJsonPath('data.lost_reason', null);
        $this->assertStringStartsWith(now()->toDateString(), $won->json('data.actual_close_date'));
        // Renaming a closed deal does not close it again.
        $this->travel(3)->days();
        $this->assertSame($won->json('data.actual_close_date'), $this->putJson("/api/v1/deals/$id", ['title' => 'E'])->json('data.actual_close_date'));

        $this->putJson("/api/v1/deals/$id", ['stage' => 'proposal'])
            ->assertJsonPath('data.status', 'open')->assertJsonPath('data.probability', 50)->assertJsonPath('data.actual_close_date', null);
    }

    public function test_a_deal_still_shows_a_deleted_customer(): void
    {
        $customer = $this->customer();
        $id = $this->postJson('/api/v1/deals', ['title' => 'D', 'customer_id' => $customer->id, 'amount' => 10])->json('data.id');
        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertOk();

        $this->getJson("/api/v1/deals/$id")->assertOk()->assertJsonPath('data.customer.name', 'Ada');
    }

    public function test_a_viewer_only_reads(): void
    {
        $id = $this->lead()['id'];
        Sanctum::actingAs($this->createUser($this->user->organization, Role::Viewer));

        $this->getJson("/api/v1/leads/$id")->assertOk();
        $this->postJson('/api/v1/leads', [])->assertForbidden();
        $this->postJson("/api/v1/leads/$id/convert")->assertForbidden();
    }

    public function test_bad_identifiers_are_not_a_server_error(): void
    {
        $this->getJson('/api/v1/deals/abc')->assertNotFound();
        $this->getJson('/api/v1/deals/'.Str::uuid())->assertNotFound();
        $this->getJson('/api/v1/deals?owner_id=abc')->assertUnprocessable();
        $this->getJson('/api/v1/leads?assigned_to=abc')->assertUnprocessable();
        $this->getJson('/api/v1/customers?assigned_to=abc')->assertUnprocessable();
    }
}
