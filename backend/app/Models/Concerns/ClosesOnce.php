<?php

namespace App\Models\Concerns;

/** A security record that was decided stays decided: its status cannot be moved back. */
trait ClosesOnce
{
    public function review(array $attributes): void
    {
        abort_if(in_array($this->status, ['resolved', 'false_positive'], true), 409, 'This entry is already closed.');

        $this->update($attributes);
    }
}
