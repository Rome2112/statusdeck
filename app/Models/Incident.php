<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Incident extends Model
{
    protected $fillable = [
        'monitor_id',
        'started_at',
        'resolved_at',
        'status_code',
        'error',
        'duration_seconds',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    public function durationSeconds(): int
    {
        return $this->duration_seconds
            ?? (int) $this->started_at->diffInSeconds($this->resolved_at ?? now());
    }
}
