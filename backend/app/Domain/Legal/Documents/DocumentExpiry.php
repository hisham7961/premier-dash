<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Documents\Correspondence\Days;
use App\Domain\Legal\EntityClock;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where a document stands against its own end date — V4 §22, R22.21.
 *
 * ## An expiry is a fact about paper. It is not an obligation to renew
 *
 * This is the whole reason the class exists, and `ThresholdPosition` argues the identical
 * separation one module over: a figure over a statutory limit means the figure is over the limit,
 * and whether the entity must *register* depends on applicability the threshold code does not
 * gather. The same holds here. A commercial licence that lapsed on the 1st of March is a lapsed
 * licence. Whether that creates a duty — to renew, to stop trading, to notify somebody within
 * thirty days — depends on the rule in force in that jurisdiction for that activity, which is the
 * obligation engine's question and is answered from evidence this class never reads.
 *
 * So every answer here says `lapsed`, `lapsing` or `current`, and **no answer says "renew by"**.
 * There is no such column on the row either. A platform that printed a renewal date beside a
 * statutory limit would be inventing the one figure an owner would plan around — §35's prohibition
 * on fabricated obligations and deadlines, in the place it is easiest to break by accident, because
 * "the licence expires on the 1st" and "you must renew by the 1st" look like the same sentence.
 *
 * ## Three honest refusals
 *
 *  - **No date on the paper.** `DATA_NOT_AVAILABLE`. Not zero days, not today, not expired.
 *  - **A date no person stands behind.** R22.8: an `ai_proposed` expiry is withheld from the
 *    countdown with `NOT_YET_MEASURED`, because a date a model read off a blurred scan driving a
 *    red banner is exactly the use the requirement forbids. It is still *shown* — the review queue
 *    needs it — and `proposed` on the answer says which it is.
 *  - **A kind of document that does not expire.** An audit report has no end date to count to.
 *
 * ## The day boundary is where the legal entity is
 *
 * "Expires today" is a question about a calendar, and the calendar is the entity's own
 * ({@see EntityClock}), not the server's. A server on Greenwich time is three hours behind Kuwait and
 * four behind Dubai, so for those hours of every night it would call a licence that ended yesterday
 * one that ends today.
 */
final class DocumentExpiry
{
    /** The paper has ended. */
    public const LAPSED = 'lapsed';

    /** It ends inside the window the caller asked about. */
    public const LAPSING = 'lapsing';

    /** It ends, later. */
    public const CURRENT = 'current';

    /** It does not end, or nothing here says when. */
    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const POSITIONS = [self::LAPSED, self::LAPSING, self::CURRENT, self::UNKNOWN];

    /**
     * How many days before expiry a document counts as lapsing.
     *
     * A default, not a rule. It is not read from any jurisdiction's law, and nothing in this answer
     * claims it is: `window_days` is reported back so a screen says "within 60 days" rather than
     * implying a statutory notice period that this platform made up.
     */
    public const DEFAULT_WINDOW_DAYS = 60;

    public function __construct(private readonly EntityClock $clock = new EntityClock) {}

    /**
     * Where this document stands, as at a date, on the calendar of the legal entity it belongs to.
     *
     * `days_remaining` is a {@see Metric} rather than an int so that the three refusals above are
     * expressible without a magic number. Negative when it has lapsed, which is the one case where
     * the sign carries the meaning and is worth keeping rather than clamping to zero: "expired 40
     * days ago" is a different conversation from "expires in 0 days".
     *
     * @return array{
     *     position: string,
     *     expires_on: ?string,
     *     days_remaining: Metric,
     *     window_days: int,
     *     provenance: ?string,
     *     proposed: bool,
     *     renewal_obligation: null,
     *     note: string,
     *     note_ar: string,
     * }
     */
    public function of(
        LegalDocument $document,
        ?CarbonImmutable $asOf = null,
        int $windowDays = self::DEFAULT_WINDOW_DAYS,
    ): array {
        $entity = $document->loadMissing('legalEntity')->legalEntity;
        $zone = $entity === null ? BusinessTime::zone() : $this->clock->zoneOf($entity)['zone'];
        $today = ($asOf ?? CarbonImmutable::now())->setTimezone($zone)->startOfDay();

        $provenance = $document->expiry_provenance === null ? null : (string) $document->expiry_provenance;
        $proposed = $provenance === LegalDocument::AI_PROPOSED;

        $answer = [
            'expires_on' => $document->expires_on?->toDateString(),
            'window_days' => $windowDays,
            'provenance' => $provenance,
            'proposed' => $proposed,
            /*
             * Named and null, never absent. A client reading this payload has to be able to see
             * that the question "when must this be renewed" was asked and deliberately not
             * answered here — an absent key reads as an oversight and invites somebody to add it.
             */
            'renewal_obligation' => null,
        ];

        if (! DocumentCategory::expires((string) $document->classification)) {
            return $answer + [
                'position' => self::UNKNOWN,
                'days_remaining' => Metric::unavailable(
                    Unavailable::NO_ACTIVITY,
                    'This kind of document does not carry an expiry date.',
                    ['classification' => (string) $document->classification],
                    'هذا النوع من المستندات لا يحمل تاريخ انتهاء.',
                ),
                'note' => 'This kind of document does not carry an expiry date.',
                'note_ar' => 'هذا النوع من المستندات لا يحمل تاريخ انتهاء.',
            ];
        }

        if ($document->expires_on === null) {
            return $answer + [
                'position' => self::UNKNOWN,
                'days_remaining' => Metric::unavailable(
                    Unavailable::NO_ACTIVITY,
                    'No expiry date has been recorded from this document.',
                    [],
                    'لم يُسجَّل تاريخ انتهاء من هذا المستند.',
                ),
                'note' => 'No expiry date has been recorded from this document.',
                'note_ar' => 'لم يُسجَّل تاريخ انتهاء من هذا المستند.',
            ];
        }

        $expires = CarbonImmutable::parse($document->expires_on->toDateString(), $zone)->startOfDay();
        $days = (int) $today->diffInDays($expires, false);

        $position = match (true) {
            $days < 0 => self::LAPSED,
            $days <= $windowDays => self::LAPSING,
            default => self::CURRENT,
        };

        /*
         * R22.8, at the one point where it bites: the position is still reported, because an owner
         * reviewing a scan needs to see what the model read, but the countdown a screen would put a
         * red banner on is withheld until a person stands behind the date.
         */
        if ($proposed) {
            $why = 'This expiry date was extracted and is awaiting review, so nothing is counted from it.';
            $whyAr = 'استُخرج تاريخ الانتهاء هذا وينتظر المراجعة، فلا يُحتسب منه شيء.';

            return $answer + [
                'position' => $position,
                'days_remaining' => Metric::unavailable(
                    Unavailable::NOT_YET_MEASURED,
                    $why,
                    ['provenance' => LegalDocument::AI_PROPOSED, 'extracted_date' => $expires->toDateString()],
                    $whyAr,
                ),
                'note' => $why,
                'note_ar' => $whyAr,
            ];
        }

        return $answer + [
            'position' => $position,
            'days_remaining' => Metric::ok($days, ['as_of' => $today->toDateString(), 'zone' => $zone]),
            'note' => self::note($days),
            'note_ar' => self::noteAr($days),
        ];
    }

    /**
     * The documents standing in one of these positions, asked of the database.
     *
     * The same three comparisons as {@see of()}, each entity's papers on that entity's own day, so
     * that a filter and the row it returns never disagree. `DocumentSearchTest` holds the two together.
     *
     * @param  Builder<LegalDocument>  $query
     * @return Builder<LegalDocument>
     */
    public function standing(Builder $query, string $position, int $windowDays = self::DEFAULT_WINDOW_DAYS): Builder
    {
        $dated = $query->getModel()->qualifyColumn('expires_on');
        $kind = $query->getModel()->qualifyColumn('classification');

        if ($position === self::UNKNOWN) {
            return $query->where(static fn (Builder $either): Builder => $either
                ->whereNull($dated)
                ->orWhereNotIn($kind, DocumentCategory::EXPIRABLE));
        }

        $query->whereNotNull($dated)->whereIn($kind, DocumentCategory::EXPIRABLE);

        $days = $this->days();
        $whose = $query->getModel()->qualifyColumn('legal_entity_id');

        return $query->where(static function (Builder $any) use ($days, $whose, $dated, $position, $windowDays): void {
            foreach ($days as $today => $entities) {
                $edge = CarbonImmutable::parse($today)->addDays($windowDays)->toDateString();

                $any->orWhere(static function (Builder $theirs) use ($days, $entities, $whose, $dated, $position, $today, $edge): void {
                    $theirs->when(count($days) > 1, static fn (Builder $q): Builder => $q->whereIn($whose, $entities));

                    match ($position) {
                        self::LAPSED => $theirs->where($dated, '<', $today),
                        self::LAPSING => $theirs->whereBetween($dated, [$today, $edge]),
                        default => $theirs->where($dated, '>', $edge),
                    };
                });
            }
        });
    }

    /**
     * The day it is for the entities this reader reaches, and which of them it is that day for. One
     * day for nearly all of the twenty-four hours, and two while midnight passes from one to the next.
     *
     * @return array<string, list<int>>
     */
    private function days(): array
    {
        $days = [];

        foreach (LegalEntity::query()->with('jurisdiction')->get(['id', 'jurisdiction_id']) as $entity) {
            $days[$this->clock->today($entity)->toDateString()][] = (int) $entity->id;
        }

        return $days === [] ? [BusinessTime::today()->toDateString() => []] : $days;
    }

    /**
     * The sentence a screen prints. It says what the paper says and stops there.
     *
     * Read these next to each other: not one of them contains the word *renew*. That is the
     * invariant `DocumentExpiryTest` holds, because the sentence is where a fabricated obligation
     * would actually reach an owner — the column is only how it got there.
     */
    private static function note(int $days): string
    {
        return match (true) {
            $days < 0 => 'This document expired '.Days::en(-$days).' ago.',
            $days === 0 => 'This document expires today.',
            default => 'This document expires in '.Days::en($days).'.',
        };
    }

    private static function noteAr(int $days): string
    {
        return match (true) {
            $days < 0 => 'مضى على انتهاء هذا المستند '.Days::ar(-$days).'.',
            $days === 0 => 'ينتهي هذا المستند اليوم.',
            default => 'بقي على انتهاء هذا المستند '.Days::ar($days).'.',
        };
    }
}
