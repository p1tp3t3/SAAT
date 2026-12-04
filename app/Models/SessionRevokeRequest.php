<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A participant's request to sign their other device out (they could not sign in on a new one).
 */
class SessionRevokeRequest extends Model
{
    protected $fillable = ['user_id', 'ip_address', 'user_agent', 'status', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', 'pending');
    }

    /** Approved (the sessions were revoked) or dismissed, by an administrator. */
    public function resolve(User $admin, string $status): void
    {
        $this->update(['status' => $status, 'resolved_by' => $admin->id, 'resolved_at' => now()]);
    }
}
