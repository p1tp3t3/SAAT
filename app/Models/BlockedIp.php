<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An IP address an administrator blocked (System > Security Monitor): every request from it is refused until it is
 * unblocked or expires_at passes (null: until unblocked). Read and changed through App\Support\IpBlocklist.
 */
class BlockedIp extends Model
{
    protected $fillable = ['ip_address', 'blocked_by', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    /** The blocks still in force. */
    public function scopeInForce(Builder $query): void
    {
        $query->where(fn (Builder $block) => $block->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isInForce(): bool
    {
        return $this->expires_at === null || $this->expires_at->isFuture();
    }
}
