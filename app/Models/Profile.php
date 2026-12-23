<?php

namespace App\Models;

use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    /** Keyed by user_id (no id column). */
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'first_name',
        'middle_name',
        'last_name',
        'suffix',
        'contact_number',
        'avatar',
    ];

    /** Each word of a name part starts with a capital letter (juan dela cruz: Juan Dela Cruz); the rest stays as typed (McDonald). */
    public static function capitalize(?string $value): ?string
    {
        // (one space between words)
        $value = $value === null ? null : trim(preg_replace('/\s+/u', ' ', $value));

        return filled($value) ? preg_replace_callback('/(^|[\s-])(\p{Ll})/u', fn (array $match) => $match[1].mb_strtoupper($match[2]), $value) : null;
    }

    protected function firstName(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => self::capitalize($value));
    }

    protected function middleName(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => self::capitalize($value));
    }

    protected function lastName(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => self::capitalize($value));
    }

    protected function suffix(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => self::capitalize($value));
    }

    protected $hidden = [
        // a file name: pages get User::avatarUrl() instead
        'avatar',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
