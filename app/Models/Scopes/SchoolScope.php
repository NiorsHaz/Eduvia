<?php

namespace App\Models\Scopes;

use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotResolved;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Schema;

class SchoolScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        // During early migrations the schools table (or the column) may not
        // exist yet: leave the query unscoped rather than failing the run.
        if (! Schema::hasTable('schools') || ! Schema::hasColumn($model->getTable(), 'school_id')) {
            return;
        }

        $id = app(TenantContext::class)->id();

        if ($id === null) {
            throw new TenantNotResolved('No tenant context is resolved for a school-scoped query.');
        }

        $builder->where($model->qualifyColumn('school_id'), $id);
    }
}
