<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A language the clients may offer.
 *
 * `ar` and `en` are built in and can never be disabled: their dictionaries are compiled into every
 * client, so a row saying the language is unavailable would be a row the screen contradicts.
 */
class Locale extends Model
{
    public const LTR = 'ltr';

    public const RTL = 'rtl';

    public const DIRECTIONS = [self::LTR, self::RTL];

    /** The two every client carries, whatever this table says. */
    public const BUILT_IN = ['ar', 'en'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_built_in' => 'boolean',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(LocaleMessage::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by')->withTrashed();
    }

    /** The languages a client may offer a reader. */
    public function scopeOffered(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    public function isRightToLeft(): bool
    {
        return $this->direction === self::RTL;
    }

    /**
     * Whether this language's words come from the clients rather than from this table.
     *
     * Both answers matter to a screen: a built-in language needs no translation work and shows no
     * coverage figure, because its coverage is whatever shipped.
     */
    public function isBuiltIn(): bool
    {
        return $this->is_built_in === true;
    }
}
