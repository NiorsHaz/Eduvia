<?php

namespace App\Support\Tenancy;

use App\Models\School;

/**
 * The school the current request belongs to. Bound as a singleton so the
 * middleware that resolves it and the code that reads it (and, from phase 1,
 * the global scope) share one value.
 */
final class TenantContext
{
    private ?School $school = null;

    public function set(School $school): void
    {
        $this->school = $school;
    }

    public function school(): ?School
    {
        return $this->school;
    }

    public function id(): ?int
    {
        return $this->school?->id;
    }

    public function has(): bool
    {
        return $this->school !== null;
    }

    public function clear(): void
    {
        $this->school = null;
    }
}
