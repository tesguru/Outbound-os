<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailVerification extends Model
{
    public const STATUSES = [
        'VALID', 'INVALID', 'UNKNOWN', 'CATCH_ALL', 'DISPOSABLE',
        'ROLE_BASED', 'BLOCKED', 'TIMEOUT', 'ERROR',
    ];

    protected $fillable = [
        'batch_id',
        'email',
        'normalized_email',
        'domain',
        'status',
        'mx_records',
        'is_disposable',
        'is_role_based',
        'is_catch_all',
        'smtp_response',
        'verification_duration_ms',
        'raw_response',
        'verified_at',
    ];

    protected $casts = [
        'mx_records' => 'array',
        'is_disposable' => 'boolean',
        'is_role_based' => 'boolean',
        'is_catch_all' => 'boolean',
        'raw_response' => 'array',
        'verified_at' => 'datetime',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(VerificationBatch::class, 'batch_id');
    }

    public function scopeProcessed($query)
    {
        return $query->whereNotNull('verified_at');
    }
}
