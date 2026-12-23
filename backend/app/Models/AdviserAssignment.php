<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One record, one room or one whole page that an adviser was given to see, under one engagement.
 *
 * An engagement says between which days, for what and of which kinds. What it opens is written here,
 * one line for each thing, with who gave it and until when. A line is kept after it ends.
 */
class AdviserAssignment extends Model
{
    use LegalEntityScoped;

    /** A page about the whole entity, which has a name and no number. */
    public const REGISTER = 'register';

    /** Every kind a line can be about, and the part of the legal centre an engagement has to name for it. */
    public const AREA_OF = [
        'obligation' => 'obligations',
        'filing' => 'filings',
        'document' => 'documents',
        'letter' => 'documents',
        'data_room' => 'documents',
        'case' => 'cases',
        'risk' => 'cases',
        'registration' => 'corporate',
        'report' => 'reports',
        'rule_version' => 'rules',
    ];

    /** Somebody chose it on the page of the engagement. */
    public const GIVEN = 'given';

    /** The adviser was asked about it, and has to be able to read it. */
    public const ASKED_ABOUT = 'asked_about';

    /** A paper handed over in answer to what they asked for. */
    public const HANDED_OVER = 'handed_over';

    public const ORIGINS = [self::GIVEN, self::ASKED_ABOUT, self::HANDED_OVER];

    public const STANDING = 'standing';

    public const NOT_BEGUN = 'not_begun';

    public const ENDED = 'ended';

    public const TAKEN_BACK = 'taken_back';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'may_take_copy' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => self::TAKEN_BACK,
            ! $this->expires_at->isFuture() => self::ENDED,
            $this->starts_at->isFuture() => self::NOT_BEGUN,
            default => self::STANDING,
        };
    }

    /**
     * The ones that let their holder in at this moment, as far as the line itself says. Whether the
     * engagement stands is asked beside it.
     *
     * @param  Builder<self>  $rows
     * @return Builder<self>
     */
    public function scopeStanding(Builder $rows): Builder
    {
        return $rows->whereNull($this->getTable().'.revoked_at')
            ->where($this->getTable().'.starts_at', '<=', now())
            ->where($this->getTable().'.expires_at', '>', now());
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(UserLegalEntityAccess::class, 'engagement_id');
    }

    public function givenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by')->withTrashed();
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by')->withTrashed();
    }

    public function roomLink(): BelongsTo
    {
        return $this->belongsTo(LegalDataRoomLink::class, 'data_room_link_id');
    }
}
