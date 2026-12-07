<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'icon',
    'target_amount',
    'start_date',
    'duration_months',
    'deadline',
    'description',
    'status',
])]
class SavingsGoal extends Model
{
    /** Ikon yang boleh dipilih pengguna. Harus sama dengan savingsIcons.js. */
    public const ICONS = [
        'wallet',
        'plane',
        'home',
        'education',
        'smartphone',
        'laptop',
    ];

    protected function casts(): array
    {
        return [
            'target_amount' => 'integer',
            'start_date' => 'date',
            'duration_months' => 'integer',
            'deadline' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
