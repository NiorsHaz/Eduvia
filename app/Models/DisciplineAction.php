<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DisciplineAction extends Model
{
    use BelongsToSchool;

    public const TYPES = ['conversation', 'parent_contact', 'detention', 'restorative', 'suspension', 'expulsion'];

    /** Consequences that cannot be decided before the family was heard. */
    public const DUE_PROCESS_TYPES = ['suspension', 'expulsion'];

    protected $guarded = ['school_id'];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'notice_sent_at' => 'datetime',
        'response_at' => 'datetime',
        'second_approved_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function incident(): BelongsTo
    {
        return $this->belongsTo(DisciplineIncident::class, 'discipline_incident_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function secondApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'second_approver_id');
    }

    public function appeals(): HasMany
    {
        return $this->hasMany(DisciplineAppeal::class)->orderBy('lodged_at');
    }
}
