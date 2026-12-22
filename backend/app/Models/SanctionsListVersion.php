<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One published sanctions or watch list, as this installation holds it — V4 §24 (R24.10).
 *
 * Public reference data, like a gazette's text: it names no legal entity, no company and no
 * person, so it carries no scope and every reader with `legal.view` sees the same rows.
 * `LegalBoundaryTest` names it among the public tables so that exemption is covered rather than
 * assumed.
 *
 * ## `published_at` is nullable on purpose and everything turns on it
 *
 * R24.10: a screening against a list whose update date is unknown must be *"refused or reported
 * stale, never reported clear"*. A NOT NULL publication date would have forced whatever fetched
 * the list to invent one, which is the exact failure the requirement describes. Null means nobody
 * knows, {@see self::isStaleOn()} treats it as stale, and a run against it may not be recorded as
 * completed.
 */
class SanctionsListVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'published_at' => 'date',
            'retrieved_at' => 'datetime',
            'entry_count' => 'integer',
        ];
    }

    /** The names it gives. None means the list was only cited and there is nothing to compare with. */
    public function entries(): HasMany
    {
        return $this->hasMany(SanctionsListEntry::class, 'sanctions_list_version_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(SanctionsScreeningRun::class, 'sanctions_list_version_id');
    }

    /**
     * Whether this list is too old — or too undated — to screen against.
     *
     * Unknown counts as stale. That is the asymmetry the requirement asks for: a list that might
     * be current and a list that is known to be current are not the same thing, and only the
     * second one supports a clear result.
     */
    public function isStaleOn(?CarbonImmutable $asOf = null): bool
    {
        if ($this->published_at === null) {
            return true;
        }

        $asOf ??= CarbonImmutable::now();

        return $this->published_at->diffInDays($asOf) > SanctionsVocabulary::STALE_AFTER_DAYS;
    }

    /**
     * Why this list cannot be relied on, in both languages, or null where it can.
     *
     * @return array{en: string, ar: string}|null
     */
    public function stalenessReason(?CarbonImmutable $asOf = null): ?array
    {
        if (! $this->isStaleOn($asOf)) {
            return null;
        }

        if ($this->published_at === null) {
            return [
                'en' => sprintf(
                    'The %s list carries no publication date, so nobody can say what it is missing. '
                    .'No likeness on it is not a clearance.',
                    (string) $this->list_key,
                ),
                'ar' => sprintf(
                    'لا تحمل قائمة %s تاريخ نشر، فلا يُعرف ما الذي ينقصها. وعدم وجود تشابه فيها ليس تبرئة.',
                    (string) $this->list_key,
                ),
            ];
        }

        $days = (int) $this->published_at->diffInDays($asOf ?? CarbonImmutable::now());

        return [
            'en' => sprintf(
                'The %s list was published %d days ago. Older than %d days counts as out of date, so '
                .'no likeness on it is not a clearance.',
                (string) $this->list_key,
                $days,
                SanctionsVocabulary::STALE_AFTER_DAYS,
            ),
            'ar' => sprintf(
                'نُشرت قائمة %s قبل %d يوماً. وما زاد على %d يوماً يُعدّ قديماً، فعدم وجود تشابه فيها ليس تبرئة.',
                (string) $this->list_key,
                $days,
                SanctionsVocabulary::STALE_AFTER_DAYS,
            ),
        ];
    }
}
