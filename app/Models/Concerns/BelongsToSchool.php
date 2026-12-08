<?php

namespace App\Models\Concerns;

use App\Models\Scopes\SchoolScope;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotResolved;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

trait BelongsToSchool
{
    public static function bootBelongsToSchool(): void
    {
        static::addGlobalScope(new SchoolScope);

        static::creating(function (Model $model): void {
            if (! Schema::hasColumn($model->getTable(), 'school_id')) {
                return;
            }

            if ($model->school_id !== null) {
                return;
            }

            $id = app(TenantContext::class)->id();

            if ($id === null) {
                // Some tenant tables (e.g. login_history) legitimately allow a
                // null school_id when no tenant is resolved yet (signed-out
                // requests). Fail closed only when the column is non-nullable.
                $nullable = false;

                foreach (Schema::getColumns($model->getTable()) as $column) {
                    if (($column['name'] ?? null) === 'school_id') {
                        $nullable = (bool) ($column['nullable'] ?? false);
                        break;
                    }
                }

                if (! $nullable) {
                    throw new TenantNotResolved('No tenant context is resolved when creating a school-scoped record.');
                }

                return;
            }

            $model->school_id = $id;
        });

        static::saving(function (Model $model): void {
            if ($model->exists && $model->isDirty('school_id')) {
                throw new \RuntimeException('A record cannot change its school.');
            }
        });
    }

    public function school()
    {
        return $this->belongsTo(School::class);
    }
}
