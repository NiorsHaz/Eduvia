<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A group of schools under one owner, with read-mostly oversight. */
class SchoolGroup extends Model
{
    protected $guarded = [];

    public function schools(): HasMany
    {
        return $this->hasMany(School::class, 'group_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_user')
            ->withPivot('role')
            ->withTimestamps();
    }
}
