<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisciplineAppeal extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];

    protected $casts = [
        'lodged_at' => 'date',
        'decided_at' => 'datetime',
    ];

    public function action(): BelongsTo
    {
        return $this->belongsTo(DisciplineAction::class, 'discipline_action_id');
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class, 'lodged_by_guardian_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
