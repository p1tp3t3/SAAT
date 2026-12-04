<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A notification a user deleted (its id from App\Support\Notifications, e.g. "attendance-12-in").
 */
class DismissedNotification extends Model
{
    protected $fillable = ['user_id', 'notification_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
