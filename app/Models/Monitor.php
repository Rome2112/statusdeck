<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Monitor extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'url',
        'check_interval',
        'timeout',
        'expected_status',
        'current_status',
        'last_status_code',
        'last_latency_ms',
        'last_checked_at',
        'next_check_at',
    ];

    protected function casts(): array
    {
        return [
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
        ];
    }

    public function checks(): HasMany
    {
        return $this->hasMany(Check::class);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }
}
