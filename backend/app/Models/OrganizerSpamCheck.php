<?php

namespace HiEvents\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrganizerSpamCheck extends BaseModel
{
    use SoftDeletes;

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(Organizer::class);
    }

    protected function getCastMap(): array
    {
        return [
            'verdict' => 'array',
            'checked_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }
}
