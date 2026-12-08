<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    use BelongsToSchool;

    public $timestamps = false;

    protected $guarded = ['school_id'];

    protected $casts = [
        'committed_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function errors(): HasMany
    {
        return $this->hasMany(ImportBatchError::class, 'batch_id');
    }
}
