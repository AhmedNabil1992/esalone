<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAgentOtp extends Model
{
    protected $fillable = [
        'customer_id',
        'code_hash',
        'confirm_token_hash',
        'purpose',
        'payload',
        'attempts',
        'expires_at',
        'consumed_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'attempts' => 'integer',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isUsable(): bool
    {
        return $this->consumed_at === null
            && $this->attempts < 5
            && ! $this->expires_at->isPast();
    }
}
