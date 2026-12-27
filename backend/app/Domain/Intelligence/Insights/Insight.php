<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use JsonSerializable;

/**
 * One thing the owner should know, with the arithmetic that produced it attached.
 *
 * Deliberately not a sentence a model wrote. Every insight here is computed by a detector from
 * figures the metric registry measured, which is what makes three things true at once:
 *
 * - **It is reproducible.** The same data produces the same insight, in the same order, with
 *   the same figures. Ask twice, get the same answer.
 * - **It is checkable.** `figures` carries the numbers the sentence is built from, and
 *   `method` names how they were compared, so a reader who disbelieves it can go and look.
 * - **It is arithmetic, not opinion.** *"Do not delegate mathematical forecasting entirely to
 *   an LLM"* applies to detection too: the model's job, when it is involved at all, is to say
 *   this in a sentence — not to decide whether it is true.
 *
 * `where` is a route and a filter set, not a free-text hint, so the drill-down lands on the
 * same filtered view the figures came from rather than somewhere approximate.
 */
final class Insight implements JsonSerializable
{
    /** Something is wrong and costs money today. */
    public const URGENT = 'urgent';

    /** Worth a look this week. */
    public const NOTABLE = 'notable';

    /** Context, not a problem. */
    public const INFORMATIONAL = 'informational';

    public const SEVERITIES = [self::URGENT, self::NOTABLE, self::INFORMATIONAL];

    /** Tone, for a reader skimming: is this a gain, a loss, or neither? */
    public const UP = 'up';

    public const DOWN = 'down';

    public const FLAT = 'flat';

    /**
     * @param  string  $kind  Stable identifier of the detector that produced it.
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $body
     * @param  array<string, mixed>  $figures  The measured numbers the body is built from.
     * @param  array{route: string, query?: array<string, mixed>}|null  $where  Where to look.
     * @param  array{en: string, ar: string}|null  $method  How it was decided, in a sentence.
     * @param  list<int>  $companyIds  Whose figures these are.
     * @param  string|null  $subject  What inside the kind this is about - a customer id, a
     *                                category key - so that two findings of one kind are two
     *                                findings. Null where the kind is about the business as a
     *                                whole and there is only ever one of it per period.
     * @param  array{start: string, end: string}|null  $period  The days the evidence covers, where
     *                                                          they are not the days that were
     *                                                          asked for. A forward-looking finding
     *                                                          says so here; everything else leaves
     *                                                          it null and the presenter fills it
     *                                                          from the requested range.
     * @param  array{en: string, ar: string}|null  $action  A possible management action. V3 §39 asks
     *                                                      for one, and it is a next step rather
     *                                                      than a cause: §39 also says do not invent
     *                                                      causes, so this names what to look at and
     *                                                      never why the figure moved.
     * @param  array{id: string, query?: array<string, mixed>}|null  $report  The report that holds
     *                                                                        the records behind this,
     *                                                                        by `ReportCatalogue` id.
     *                                                                        `where` is a screen;
     *                                                                        this is the export.
     * @param  list<array{en: string, ar: string}>  $limitations  What this finding cannot tell you,
     *                                                            stated by the detector that knows.
     *                                                            An empty list is a claim and is
     *                                                            asserted against, not a default.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $severity,
        public readonly array $title,
        public readonly array $body,
        public readonly array $figures = [],
        public readonly ?array $where = null,
        public readonly ?array $method = null,
        public readonly string $direction = self::FLAT,
        public readonly array $companyIds = [],
        /** Higher sorts first within a severity. Set from the size of the effect, not taste. */
        public readonly float $weight = 0.0,
        public readonly ?string $subject = null,
        public readonly ?array $period = null,
        public readonly ?array $action = null,
        public readonly ?array $report = null,
        public readonly array $limitations = [],
        /**
         * Everybody the title, the body or the figures call by name: `{kind, id, name}`, the kind one
         * of `Minimiser::KINDS` and the id the one other tools group by.
         *
         * Filled where the sentence is written, because nobody can tell a name from a word afterwards.
         * A model is given these as tokens; a name that is missing here would go to it as it reads.
         *
         * @var list<array{kind: string, id: int|string, name: string}>
         */
        public readonly array $named = [],
        /**
         * What happened in it, each with a name of its own and its day, where one matter comes more than once: a payout,
         * a movement, a warning. Whoever judged the one has not judged the next.
         *
         * @var list<array{id: string, on: string|null}>
         */
        public readonly array $happened = [],
    ) {}

    public function rank(): int
    {
        return match ($this->severity) {
            self::URGENT => 0,
            self::NOTABLE => 1,
            default => 2,
        };
    }

    /**
     * What makes this finding *this* finding, for a reader's own decision to be filed against.
     *
     * V3 §39 asks that an owner be able to dismiss, save or mark a finding for follow-up, and
     * insights are computed on every request rather than stored - so a decision has to attach to
     * something stable that recomputation reproduces. Four things make the identity, and each is
     * there for a reason:
     *
     * - **kind**, so dismissing a margin finding says nothing about a receivables finding.
     * - **subject**, so dismissing one customer's inactivity does not dismiss the next customer's.
     * - **companies**, sorted, so a decision taken while looking at one company is not applied to
     *   another's identical finding.
     * - **the period**, so dismissing this month's finding does not silence next month's. That is
     *   the whole point: a dismissal is "I have seen this", not "never tell me this again".
     *
     * Hashed so the stored key is one short column with no business data in it, and the readable
     * parts are stored beside it anyway, so a row can be read without this function.
     *
     * @param  array{start: string, end: string}  $period
     */
    public function fingerprint(array $period): string
    {
        $companies = $this->companyIds;
        sort($companies);

        return hash('sha256', implode('|', [
            $this->kind,
            $this->subject ?? '',
            implode(',', $companies),
            $period['start'],
            $period['end'],
        ]));
    }

    /** @return array<string, mixed> */
    /**
     * The whole finding as plain data, for the cache.
     *
     * Not `jsonSerialize()`, which is the API's shape: it drops `weight` — a sort key, of no
     * interest to a client and essential to a cached sweep — and renames `companyIds`. A cache
     * needs every constructor argument back, so this is every constructor argument.
     *
     * Plain arrays rather than the object, because `config('cache.serializable_classes')` is
     * `false`: the framework will not unserialize a class from the cache, deliberately, so that a
     * leaked `APP_KEY` cannot be turned into a gadget chain. That is a control worth keeping, so
     * the findings travel as data and are rebuilt here.
     *
     * `Tests\Feature\Intelligence\InsightCacheTest::every_field_of_a_finding_survives_the_cache()`
     * reflects over this constructor and fails if a parameter is missing from either direction,
     * so a field added above cannot be silently dropped on the way through Redis.
     *
     * @return array<string, mixed>
     */
    public function toCacheArray(): array
    {
        return [
            'kind' => $this->kind,
            'severity' => $this->severity,
            'title' => $this->title,
            'body' => $this->body,
            'figures' => $this->figures,
            'where' => $this->where,
            'method' => $this->method,
            'direction' => $this->direction,
            'companyIds' => $this->companyIds,
            'weight' => $this->weight,
            'subject' => $this->subject,
            'period' => $this->period,
            'action' => $this->action,
            'report' => $this->report,
            'limitations' => $this->limitations,
            'named' => $this->named,
            'happened' => $this->happened,
        ];
    }

    /** @param array<string, mixed> $row */
    public static function fromCacheArray(array $row): self
    {
        return new self(
            kind: (string) $row['kind'],
            severity: (string) $row['severity'],
            title: (array) $row['title'],
            body: (array) $row['body'],
            figures: (array) ($row['figures'] ?? []),
            where: $row['where'] ?? null,
            method: $row['method'] ?? null,
            direction: (string) ($row['direction'] ?? self::FLAT),
            companyIds: array_map('intval', (array) ($row['companyIds'] ?? [])),
            weight: (float) ($row['weight'] ?? 0.0),
            subject: $row['subject'] ?? null,
            period: $row['period'] ?? null,
            action: $row['action'] ?? null,
            report: $row['report'] ?? null,
            limitations: (array) ($row['limitations'] ?? []),
            named: array_values((array) ($row['named'] ?? [])),
            happened: array_values((array) ($row['happened'] ?? [])),
        );
    }

    public function jsonSerialize(): array
    {
        return [
            'kind' => $this->kind,
            'subject' => $this->subject,
            'severity' => $this->severity,
            'direction' => $this->direction,
            'title' => $this->title,
            'body' => $this->body,
            'figures' => $this->figures,
            'where' => $this->where,
            'report' => $this->report,
            'action' => $this->action,
            'limitations' => $this->limitations,
            'method' => $this->method,
            'period' => $this->period,
            'companies' => $this->companyIds,
        ];
    }
}
