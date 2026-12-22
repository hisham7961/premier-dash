<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\LegalDocument;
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
 * ## The day boundary is in the business's zone
 *
 * "Expires today" is a question about a calendar, and the calendar is the owner's, not the
 * server's. The comparison is therefore made on dates in `BusinessTime::zone()`. A server on
 * Greenwich time is three hours behind Kuwait and four behind Dubai, so for those hours of every
 * night it would call a licence that ended yesterday one that ends today.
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

    /**
     * Where this document stands, as at a date.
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
        $asOf ??= BusinessTime::today();
        $today = $asOf->setTimezone(BusinessTime::zone())->startOfDay();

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
                    Unavailable::DATA_NOT_AVAILABLE,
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
                    Unavailable::DATA_NOT_AVAILABLE,
                    'No expiry date has been recorded from this document.',
                    [],
                    'لم يُسجَّل تاريخ انتهاء من هذا المستند.',
                ),
                'note' => 'No expiry date has been recorded from this document.',
                'note_ar' => 'لم يُسجَّل تاريخ انتهاء من هذا المستند.',
            ];
        }

        $expires = CarbonImmutable::parse($document->expires_on->toDateString(), BusinessTime::zone())->startOfDay();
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
        $remaining = $proposed
            ? Metric::unavailable(
                Unavailable::NOT_YET_MEASURED,
                'This expiry date was extracted and is awaiting review, so nothing is counted from it.',
                ['provenance' => LegalDocument::AI_PROPOSED, 'extracted_date' => $expires->toDateString()],
                'استُخرج تاريخ الانتهاء هذا وينتظر المراجعة، فلا يُحتسب منه شيء.',
            )
            : Metric::ok($days, ['as_of' => $today->toDateString(), 'zone' => BusinessTime::zone()]);

        return $answer + [
            'position' => $position,
            'days_remaining' => $remaining,
            'note' => $this->note($position, $days),
            'note_ar' => $this->noteAr($position, $days),
        ];
    }

    /**
     * The documents standing in one of these positions, asked of the database.
     *
     * The same three comparisons as {@see of()}, on the same day in the same zone, so that a filter
     * and the row it returns never disagree. `DocumentSearchTest` holds the two together.
     *
     * @param  Builder<LegalDocument>  $query
     * @return Builder<LegalDocument>
     */
    public function standing(Builder $query, string $position, int $windowDays = self::DEFAULT_WINDOW_DAYS): Builder
    {
        $today = BusinessTime::today()->toDateString();
        $edge = BusinessTime::today()->addDays($windowDays)->toDateString();
        $dated = $query->getModel()->qualifyColumn('expires_on');
        $kind = $query->getModel()->qualifyColumn('classification');

        if ($position === self::UNKNOWN) {
            return $query->where(static fn (Builder $either): Builder => $either
                ->whereNull($dated)
                ->orWhereNotIn($kind, DocumentCategory::EXPIRABLE));
        }

        $query->whereNotNull($dated)->whereIn($kind, DocumentCategory::EXPIRABLE);

        return match ($position) {
            self::LAPSED => $query->where($dated, '<', $today),
            self::LAPSING => $query->whereBetween($dated, [$today, $edge]),
            default => $query->where($dated, '>', $edge),
        };
    }

    /**
     * The sentence a screen prints. It says what the paper says and stops there.
     *
     * Read these next to each other: not one of them contains the word *renew*. That is the
     * invariant `DocumentExpiryTest` holds, because the sentence is where a fabricated obligation
     * would actually reach an owner — the column is only how it got there.
     */
    private function note(string $position, int $days): string
    {
        return match ($position) {
            self::LAPSED => sprintf('This document expired %d day(s) ago.', abs($days)),
            self::LAPSING => sprintf('This document expires in %d day(s).', $days),
            self::CURRENT => sprintf('This document expires in %d day(s).', $days),
            default => 'No expiry date has been recorded from this document.',
        };
    }

    private function noteAr(string $position, int $days): string
    {
        return match ($position) {
            self::LAPSED => sprintf('انتهى هذا المستند منذ %d يوم/أيام.', abs($days)),
            self::LAPSING => sprintf('ينتهي هذا المستند خلال %d يوم/أيام.', $days),
            self::CURRENT => sprintf('ينتهي هذا المستند خلال %d يوم/أيام.', $days),
            default => 'لم يُسجَّل تاريخ انتهاء من هذا المستند.',
        };
    }
}
