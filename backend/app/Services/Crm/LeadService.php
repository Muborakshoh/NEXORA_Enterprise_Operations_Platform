<?php

namespace App\Services\Crm;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LeadService
{
    public function update(Lead $lead, array $data): Lead
    {
        abort_if($lead->converted_at !== null, 409, 'A converted lead cannot be changed.');
        $lead->update($data);

        return $lead;
    }

    /**
     * Turns a lead into a customer (an existing one if it is linked or has the same email) and a deal.
     *
     * @param  array{amount?: mixed, title?: string}  $data
     */
    public function convert(User $actor, Lead $lead, array $data): Deal
    {
        return DB::transaction(function () use ($actor, $lead, $data) {
            // Two clicks must not create two deals.
            $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            abort_if($lead->converted_at !== null, 409, 'The lead has already been converted.');

            $customer = $lead->customer
                ?? Customer::where('organization_id', $lead->organization_id)
                    ->whereRaw('lower(email) = ?', [mb_strtolower($lead->contact_email)])
                    ->oldest()
                    ->first()
                ?? Customer::create([
                    'organization_id' => $lead->organization_id,
                    'name' => $lead->contact_name,
                    'email' => $lead->contact_email,
                    'phone' => $lead->contact_phone,
                    'company' => $lead->company,
                    'status' => 'active',
                    'assigned_to' => $lead->assigned_to,
                    'created_by' => $actor->id,
                ]);

            $deal = Deal::create([
                'organization_id' => $lead->organization_id,
                'customer_id' => $customer->id,
                'lead_id' => $lead->id,
                'title' => $data['title'] ?? $lead->title,
                'description' => $lead->description,
                'amount' => $data['amount'] ?? $lead->value ?? 0,
                'currency' => $lead->currency,
                'owner_id' => $lead->assigned_to ?? $actor->id,
                'expected_close_date' => $lead->expected_close_date,
                'created_by' => $actor->id,
            ]);

            $lead->update(['status' => 'converted', 'customer_id' => $customer->id, 'converted_at' => now()]);

            return $deal;
        });
    }
}
