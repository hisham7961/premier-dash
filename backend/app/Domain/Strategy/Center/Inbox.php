<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Approval\RequestsWaiting;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\Waiting;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyFind;
use App\Models\StrategyInboxMark;
use App\Models\StrategyIncident;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketGap;
use App\Models\StrategyMention;
use App\Models\StrategyOpportunity;
use App\Models\StrategyParty;
use App\Models\StrategyPlanReview;
use App\Models\StrategyPlanVersion;
use App\Models\StrategyPresenceAdvice;
use App\Models\StrategyPresenceFinding;
use App\Models\StrategyRemedy;
use App\Models\StrategyRivalResponse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Everything of a company that waits for somebody, from every part of the center, each thing once and the
 * gravest first. It keeps no state of what waits: that is where the thing itself is. All it keeps is what one
 * person has seen or put off.
 */
final readonly class Inbox
{
    /** The record another kind of entry is about, where its own number is not that of the record a request names. */
    private const RECORD_OF = [
        'spend.budget' => 'research_budgets', 'plans.version' => 'strategy_plan_versions', 'guard.remedy_approved' => 'strategy_remedies', 'board.version' => 'strategy_decision_versions',
        'cso.mandate' => 'strategy_officer_mandates',
    ];

    /** Where the permissions stand that a thing takes to be read. */
    private const TAKES = [
        'guard.incident' => StrategyIncident::class, 'guard.incident_nobody_took' => StrategyIncident::class, 'guard.remedy_approved' => StrategyRemedy::class, 'look.candidate' => StrategyFind::class,
        'look.joined' => StrategyParty::class, 'chances.twice' => StrategyOpportunity::class, 'chances.next_step' => StrategyOpportunity::class, 'chances.review' => StrategyOpportunity::class, 'chances.put_off_until_now' => StrategyOpportunity::class, 'chances.came_of_it' => StrategyOpportunity::class,
        'chances.nobody_took' => StrategyOpportunity::class, 'markets.suggested' => StrategyMarket::class, 'markets.gap' => StrategyMarketGap::class, 'group.capital_option' => StrategyCapitalOption::class,
        'plans.version' => StrategyPlanVersion::class, 'plans.review' => StrategyPlanReview::class, 'presence.finding' => StrategyPresenceFinding::class, 'presence.mention' => StrategyMention::class,
        'presence.advice' => StrategyPresenceAdvice::class, 'rivals.suggested' => StrategyParty::class, 'rivals.terms' => StrategyParty::class, 'rivals.response' => StrategyRivalResponse::class,
    ];

    public const SHOWN = ['now', 'put_off', 'all'];

    /** @param  iterable<SaysWhatWaits>  $parts */
    public function __construct(private iterable $parts, private EntityClock $clock, private ApprovedRecords $records, private AuditLogger $audit) {}

    /**
     * How many parts failed to answer, the kinds of which more wait than are told, and those of them of which
     * something this reader put off is not told either.
     *
     * @return array{entries: list<InboxEntry>, could_not_say: int, more: list<string>, put_off_behind: list<string>}
     */
    public function of(LegalEntity $company, User $reader): array
    {
        $today = $this->clock->today($company)->toDateString();
        $marks = StrategyInboxMark::query()->where('legal_entity_id', $company->id)->where('user_id', $reader->id)->get()->keyBy(static fn (StrategyInboxMark $one): string => $one->kind.':'.$one->record_id);
        $putOff = new PutOff($marks->filter(static fn (StrategyInboxMark $one): bool => $one->put_off_until !== null && $one->put_off_until->toDateString() > $today)
            ->map(static fn (StrategyInboxMark $one): array => ['until' => $one->put_off_until->toDateString(), 'severity' => (string) $one->severity])->all());
        [$all, $failed] = $this->ask($company, $reader, $putOff);
        $entries = [];

        foreach (self::together($all, (int) $company->id) as $things) {
            usort($things, static fn (Waiting $a, Waiting $b): int => [! $a->isTheirs, ! self::isARequest($a), Severity::rank($a->severity)] <=> [! $b->isTheirs, ! self::isARequest($b), Severity::rank($b->severity)]);
            $first = $things[0];
            $severity = array_reduce($things, static fn (string $worst, Waiting $one): string => Severity::rank($one->severity) < Severity::rank($worst) ? $one->severity : $worst, $first->severity);
            $due = array_filter(array_map(static fn (Waiting $one): ?string => $one->dueOn, $things));
            $mark = $marks->get($first->kind.':'.$first->recordId);
            $entries[] = new InboxEntry(
                $first, array_slice($things, 1), $severity, $due === [] ? null : min($due), $due !== [] && min($due) < $today, array_any($things, static fn (Waiting $one): bool => $one->isTheirs),
                $mark?->seen_at?->toIso8601String(), $putOff->until($first->kind, $first->recordId, $severity), $mark?->note, self::kindsWithMore($things),
            );
        }

        usort($entries, static fn (InboxEntry $a, InboxEntry $b): int => [Severity::rank($a->severity), ! $a->isOverdue, $a->dueOn ?? '9999', $a->first->since, $a->first->kind, $a->first->recordId]
            <=> [Severity::rank($b->severity), ! $b->isOverdue, $b->dueOn ?? '9999', $b->first->since, $b->first->kind, $b->first->recordId]);

        $more = self::kindsWithMore($all);
        $notTold = array_diff($putOff->things(), array_map(static fn (Waiting $one): string => $one->kind.':'.$one->recordId, $all));

        return [
            'entries' => $entries, 'could_not_say' => $failed, 'more' => $more,
            'put_off_behind' => array_values(array_filter($more, static fn (string $kind): bool => array_any($notTold, static fn (string $thing): bool => str_starts_with($thing, $kind.':')))),
        ];
    }

    /**
     * @param  list<Waiting>  $things
     * @return list<string>
     */
    private static function kindsWithMore(array $things): array
    {
        return array_values(array_unique(array_map(static fn (Waiting $one): string => $one->kind, array_filter($things, static fn (Waiting $one): bool => $one->hasMoreBehind))));
    }

    /**
     * That somebody has seen a thing, or does not want to be asked before a day. Only what waits for them, or
     * what they may see waiting, can be marked.
     *
     * @return list<string>
     */
    public function mark(LegalEntity $company, User $reader, string $kind, int $record, ?string $putOffUntil, ?string $note): array
    {
        if ($putOffUntil !== null && $putOffUntil <= $this->clock->today($company)->toDateString()) {
            return ['the_day_has_gone'];
        }

        $entry = array_find($this->of($company, $reader)['entries'], static fn (InboxEntry $one): bool => $one->first->kind === $kind && $one->first->recordId === $record);

        if ($entry === null) {
            return ['it_does_not_wait'];
        }

        $mark = StrategyInboxMark::query()->updateOrCreate(
            ['legal_entity_id' => $company->id, 'user_id' => $reader->id, 'kind' => $kind, 'record_id' => $record],
            ['seen_at' => now(), 'put_off_until' => $putOffUntil, 'severity' => $entry->severity, 'note' => $note],
        );
        $this->audit->log('strategy.inbox.marked', $mark, [], ['kind' => $kind, 'put_off_until' => $putOffUntil], actor: $reader);

        return [];
    }

    /** @return array{0: list<Waiting>, 1: int} */
    private function ask(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        [$all, $failed] = [[], 0];

        foreach ($this->parts as $part) {
            try {
                array_push($all, ...DB::transaction(static fn (): array => $part->waiting($company, $reader, $putOff)));
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        return [$all, $failed];
    }

    /**
     * A thing that two parts tell of is one entry: the record a request names, or the same page of one record.
     *
     * @param  list<Waiting>  $all
     * @return list<non-empty-list<Waiting>>
     */
    private static function together(array $all, int $company): array
    {
        $requests = array_map(static fn (Waiting $one): int => $one->recordId, array_filter($all, self::isARequest(...)));
        $about = $requests === [] ? collect() : Approval::query()->where('legal_entity_id', $company)->whereKey($requests)->get(['id', 'subject_type', 'subject_id'])->keyBy('id');
        $by = [];

        foreach ($all as $one) {
            $request = self::isARequest($one) ? $about->get($one->recordId) : null;
            $key = match (true) {
                $request !== null => $request->subject_type.':'.$request->subject_id,
                isset(self::RECORD_OF[$one->kind]) => self::RECORD_OF[$one->kind].':'.$one->recordId,
                default => $one->kind.':'.$one->recordId,
            };
            $by[$key][] = $one;
        }

        return array_values($by);
    }

    /** @return list<string>|null what a reader of it has to hold, or null where nobody here knows */
    public function needsOf(LegalEntity $company, Waiting $one): ?array
    {
        if (self::isARequest($one)) {
            $request = Approval::query()->where('legal_entity_id', $company->id)->find($one->recordId);
            $needs = $request === null ? null : $this->records->for((string) $request->operation)?->find($request)?->getAttribute('needs');

            return is_array($needs) ? $needs : null;
        }

        $its = isset(self::TAKES[$one->kind]) ? (self::TAKES[$one->kind])::query()->where('legal_entity_id', $company->id)->find($one->recordId) : null;

        return $its === null ? null : $its->needs ?? [];
    }

    private static function isARequest(Waiting $one): bool
    {
        return $one->kind === RequestsWaiting::KIND;
    }
}
