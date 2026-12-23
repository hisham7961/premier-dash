<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An address a search returned, proposed as a place where the law is published or as the page of a body
 * that answers for it.
 *
 * Seen by a search engine, opened by nobody here and trusted by nobody. The name and the kind are a
 * model's words. A person makes a source or an authority of it, or puts it aside.
 */
class LegalSourceFind extends Model
{
    public const SOURCE = 'source';

    public const AUTHORITY = 'authority';

    public const PROPOSED = 'proposed';

    public const TAKEN_UP = 'taken_up';

    public const SET_ASIDE = 'set_aside';

    /** @var list<string> */
    public const STATES = [self::PROPOSED, self::TAKEN_UP, self::SET_ASIDE];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<LegalSourceSearch, $this> */
    public function search(): BelongsTo
    {
        return $this->belongsTo(LegalSourceSearch::class, 'legal_source_search_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return HasOne<LegalSource, $this> */
    public function becameSource(): HasOne
    {
        return $this->hasOne(LegalSource::class);
    }

    /** @return HasOne<LegalAuthority, $this> */
    public function becameAuthority(): HasOne
    {
        return $this->hasOne(LegalAuthority::class);
    }

    /** Whether something on record was made of it. An authority entered by mistake can be removed again. */
    public function isEntered(): bool
    {
        return $this->state === self::TAKEN_UP && ($this->becameSource()->exists() || $this->becameAuthority()->exists());
    }
}
