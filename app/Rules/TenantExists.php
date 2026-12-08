<?php

namespace App\Rules;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * Like `exists:table,column`, but additionally requires the matched row to
 * belong to the currently resolved tenant (school_id). Use this for any
 * foreign key that is a tenant-scoped table so a request cannot reference
 * another school's record.
 */
class TenantExists implements ValidationRule
{
    public function __construct(
        private string $table,
        private string $column = 'id',
        private string $schoolColumn = 'school_id',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $tenantId = app(TenantContext::class)->id();

        $query = DB::table($this->table)->where($this->column, $value);

        if ($this->schoolColumn !== '') {
            $query->where($this->schoolColumn, $tenantId);
        }

        if (! $query->exists()) {
            $fail('The selected :attribute is invalid.');
        }
    }
}
