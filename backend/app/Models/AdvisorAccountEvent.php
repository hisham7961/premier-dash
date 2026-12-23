<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One thing that somebody else did to an adviser's account, or that a colleague said about it.
 *
 * It is written once. What became of it is said by the lines after it.
 */
class AdvisorAccountEvent extends Model
{
    /** The password was chosen with a link. Named here is whoever made the link, because they had read it. */
    public const OPENED = 'opened';

    /** The account was given a password by somebody else. */
    public const PASSWORD = 'password';

    /** A link into an account that was in use was made. */
    public const LINK = 'link';

    /** The name or the address they sign in with was changed. */
    public const ADDRESS = 'address';

    /** Another person's name was put on the account, or theirs was written otherwise. */
    public const NAME = 'name';

    /** A colleague says that the account is the adviser's own. */
    public const VOUCHED = 'vouched';

    /** A colleague says that this does not hold any longer. */
    public const TAKEN_BACK = 'taken_back';

    /** Who knows the way in is asked anew from here on. */
    public const STARTS_ANEW = [self::OPENED, self::PASSWORD];

    /** Whoever did one of these had a way in. */
    public const LETS_IN = [self::OPENED, self::PASSWORD, self::LINK];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('What was said about an account stays as it was said. Write the next line.');
        });
    }

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by')->withTrashed();
    }
}
