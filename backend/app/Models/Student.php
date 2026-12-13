<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Student extends Model
{
    protected $fillable = [
        'user_id',
        'student_id_number',
        'department',
        'batch',
        'campus',
        'emergency_contact',
        'gps_contribution_opt_in',
        'gps_consent_at',
        'trust_score',
        'total_contributions',
    ];

    protected function casts(): array
    {
        return [
            'gps_contribution_opt_in' => 'boolean',
            'gps_consent_at' => 'datetime',
            'trust_score' => 'float',
            'total_contributions' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
