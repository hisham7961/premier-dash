<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Adapters;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;

/**
 * What came back from an external compliance source — or, far more often, why nothing did.
 *
 * ## Why this type has no "empty result" state
 *
 * R24.5 and §35 between them say the thing this class exists to make structurally true: *"never
 * fabricate a live screening, filing or official-verification outcome in its absence."* The way
 * that rule is broken is not by inventing data. It is by returning an empty list from an adapter
 * nobody configured and letting the screen above render "no matches found" — which is a screening
 * result, produced by a screening that never happened.
 *
 * So there are exactly three outcomes and none of them is an empty success:
 *
 * - **blocked** — the source is not configured, not authorised, or refused. Carries a named reason
 *   and a bilingual sentence. A caller cannot mistake it for a clear result because it has no
 *   payload at all.
 * - **stale** — a response exists but what it rests on is too old to rely on, and the age is
 *   stated. R24.10's own words: a list whose update date is unknown is *"reported stale, never
 *   reported clear"*.
 * - **answered** — a real response, with the payload and the provenance of what produced it.
 *
 * ## Why it converts to a `Metric` rather than being one
 *
 * A `Metric` is a figure with a state. An adapter outcome is a round trip with a state, and most
 * of this module's callers want the round trip's payload rather than a number. {@see self::metric()}
 * is there so the one thing a screen does with a blocked source — print the honest unavailable
 * state the rest of the platform prints — needs no second vocabulary.
 */
final readonly class SourceOutcome
{
    public const BLOCKED = 'blocked';

    public const STALE = 'stale';

    public const ANSWERED = 'answered';

    /**
     * @param  string  $state  One of the three above.
     * @param  string  $source  The source key this outcome came from.
     * @param  string|null  $reason  An {@see Unavailable} constant, where the state is not `answered`.
     * @param  string|null  $detail  Why, in English.
     * @param  string|null  $detailAr  Why, in Arabic.
     * @param  array<string, mixed>  $payload  The response. Empty unless the state is `answered`.
     * @param  array<string, mixed>  $provenance  What produced it: the list, its publisher, its dates.
     */
    private function __construct(
        public string $state,
        public string $source,
        public ?string $reason = null,
        public ?string $detail = null,
        public ?string $detailAr = null,
        public array $payload = [],
        public array $provenance = [],
    ) {}

    /**
     * The source cannot be reached, is not configured, or refused.
     *
     * The default reason is `data_not_available` rather than a legal-specific constant:
     * {@see Unavailable} is a closed vocabulary whose every addition costs five hand-written lists
     * across the backend, the two web dictionaries and both Flutter tables, and "this installation
     * holds no credential for an official list" is a specific instance of data this platform does
     * not have. The named `$detail` carries the specificity, in both languages, which is what the
     * reader actually reads.
     */
    public static function blocked(
        string $source,
        string $detail,
        string $detailAr,
        string $reason = Unavailable::DATA_NOT_AVAILABLE,
    ): self {
        return new self(self::BLOCKED, $source, $reason, $detail, $detailAr);
    }

    /**
     * There is a response, but what it rests on is too old to be relied on — R24.10.
     *
     * Deliberately not a kind of `answered`: a stale screening is not a screening with a caveat,
     * and the difference between "no match on a list published yesterday" and "no match on a list
     * of unknown age" is the whole value of the exercise. The payload is withheld for the same
     * reason `blocked` withholds it.
     *
     * @param  array<string, mixed>  $provenance
     */
    public static function stale(
        string $source,
        string $detail,
        string $detailAr,
        array $provenance = [],
    ): self {
        return new self(self::STALE, $source, Unavailable::BEFORE_COVERAGE, $detail, $detailAr, [], $provenance);
    }

    /**
     * A real response from a configured source.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $provenance
     */
    public static function answered(string $source, array $payload, array $provenance): self
    {
        return new self(self::ANSWERED, $source, null, null, null, $payload, $provenance);
    }

    public function isAnswered(): bool
    {
        return $this->state === self::ANSWERED;
    }

    /**
     * The honest unavailable state a screen prints for anything that is not an answer.
     *
     * Throws rather than returning an `ok` metric for an answered outcome: a payload is not a
     * figure, and a caller asking a round trip to become a number has confused the two.
     */
    public function metric(): Metric
    {
        if ($this->isAnswered()) {
            throw new \LogicException(
                'An answered outcome carries a payload, not a figure. Read ->payload instead.',
            );
        }

        return Metric::unavailable(
            (string) $this->reason,
            (string) $this->detail,
            ['source' => $this->source, 'outcome' => $this->state] + $this->provenance,
            (string) $this->detailAr,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'source' => $this->source,
            'reason' => $this->reason,
            'detail' => $this->detail,
            'detail_ar' => $this->detailAr,
            'provenance' => $this->provenance,
        ] + ($this->isAnswered() ? ['payload' => $this->payload] : []);
    }
}
