<?php

namespace App\Services\Crm;

use App\Models\Deal;

/** The stage decides the status, the closing date and, for closed deals, the probability. */
class DealService
{
    public const OPEN_STAGES = ['prospecting', 'qualification', 'proposal', 'negotiation'];
    public const STAGES = [...self::OPEN_STAGES, 'closed_won', 'closed_lost'];

    public function create(array $data): Deal
    {
        return Deal::create($this->withOutcome($data, null));
    }

    public function update(Deal $deal, array $data): Deal
    {
        $deal->update($this->withOutcome($data, $deal));

        return $deal;
    }

    private function withOutcome(array $data, ?Deal $deal): array
    {
        $stage = $data['stage'] ?? $deal?->stage ?? self::OPEN_STAGES[0];
        $closed = ! in_array($stage, self::OPEN_STAGES, true);

        if ($closed) {
            $won = $stage === 'closed_won';

            return [
                'status' => $won ? 'won' : 'lost',
                'probability' => $won ? 100 : 0,
                'actual_close_date' => $deal?->stage === $stage ? $deal->actual_close_date : now()->toDateString(),
                'lost_reason' => $won ? null : ($data['lost_reason'] ?? $deal?->lost_reason),
            ] + $data;
        }

        $reopened = $deal !== null && $deal->status !== 'open';

        return ['status' => 'open', 'actual_close_date' => null, 'lost_reason' => null]
            + $data
            + ($reopened ? ['probability' => 50] : []);
    }
}
