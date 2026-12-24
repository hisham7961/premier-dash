<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Research\Reading\KeptObservations;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\ResearchObservation;
use App\Models\StrategyPresenceFinding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySiteCheck;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What stands out, kept for as long as it is seen. The same thing on the same page is one row, however often it
 * is found, and what a person set aside stays aside.
 */
final readonly class Findings
{
    /** A page nothing leads to any more is not asked for again, so what stood on it ends by itself. */
    private const FORGOTTEN_AFTER_DAYS = 30;

    public function __construct(private EvidenceDesk $evidence, private EntityClock $clock, private AuditLogger $audit) {}

    /**
     * After a walk: what was found is kept or renewed, and what was open and is not there any more is cleared.
     *
     * @param  list<FindingDraft>  $found
     * @param  string  $round  of which looks
     * @param  bool  $isWhole  every part of the site that is looked at was looked at, so that silence says something
     * @param  list<string>|null  $kinds  what was looked for, where that was not everything
     * @return int how many are new
     */
    public function after(Knowledge $who, StrategyPresencePlace $place, array $found, string $round, bool $isWhole, ?array $kinds = null): int
    {
        $today = $this->clock->today($who->company)->toDateString();
        [$seen, $new] = [[], 0];

        foreach ($found as $draft) {
            $digest = hash('sha256', implode("\n", [$place->id, $draft->kind, $draft->address, $draft->subject]));
            $needs = array_values(array_unique([...$place->needs, ...$draft->needs]));
            $row = [
                'severity' => $draft->severity, 'nature' => $draft->nature, 'said' => $draft->said->toKept(), 'confidence' => $draft->confidence->toKept(),
                'offer_key' => $draft->offerKey, 'country' => $draft->country, 'asks_the_law' => $draft->asksTheLaw, 'needs' => $needs, 'last_seen_on' => $today,
            ];
            $kept = StrategyPresenceFinding::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'digest' => $digest], [
                ...$row, 'strategy_presence_place_id' => $place->id, 'kind' => $draft->kind, 'address' => $draft->address, 'subject' => $draft->subject, 'state' => StrategyPresenceFinding::OPEN, 'first_seen_on' => $today,
            ]);

            if ($kept->wasRecentlyCreated) {
                $new++;
            } elseif ($kept->state === StrategyPresenceFinding::CLEARED) {
                $kept->update([...$row, 'state' => StrategyPresenceFinding::OPEN, 'cleared_on' => null, 'first_seen_on' => $today]);
                $new++;
            } else {
                $kept->update($row);
            }

            $this->rests($who, $kept, $draft);
            $seen[] = $kept->id;
        }

        $this->clear($place, $seen, $round, $isWhole, $kinds, $today);

        return $new;
    }

    public function setAside(StrategyPresenceFinding $finding, string $because, User $by): void
    {
        $this->decide($finding, ['state' => StrategyPresenceFinding::SET_ASIDE, 'because' => $because, 'cleared_on' => null], $by, 'set_aside');
    }

    public function openAgain(StrategyPresenceFinding $finding, User $by): void
    {
        $this->decide($finding, ['state' => StrategyPresenceFinding::OPEN, 'because' => null, 'cleared_on' => null], $by, 'opened_again');
    }

    /** Where the compliance center took the question up. A question that has no such link was asked by nobody yet. */
    public function linkTheLaw(StrategyPresenceFinding $finding, ?string $link, User $by): void
    {
        $finding->update(['law_link' => $link]);
        $this->audit->log('strategy.presence_finding.law_linked', $finding, context: ['legal_entity_id' => (int) $finding->legal_entity_id, 'kind' => $finding->kind, 'link' => $link], actor: $by);
    }

    /** @param  array<string, mixed>  $change */
    private function decide(StrategyPresenceFinding $finding, array $change, User $by, string $what): void
    {
        $finding->update([...$change, 'decided_by' => $by->id, 'decided_at' => now()]);
        // That a reason was given is on the trail, and its words stay with the record.
        $this->audit->log('strategy.presence_finding.'.$what, $finding, context: ['legal_entity_id' => (int) $finding->legal_entity_id, 'kind' => $finding->kind], actor: $by);
    }

    /**
     * @param  list<int>  $seen
     * @param  list<string>|null  $kinds
     */
    private function clear(StrategyPresencePlace $place, array $seen, string $round, bool $isWhole, ?array $kinds, string $today): void
    {
        $open = StrategyPresenceFinding::query()->whateverItNeeds()->where('strategy_presence_place_id', $place->id)->where('state', StrategyPresenceFinding::OPEN)->whereNotIn('id', $seen)
            ->when($kinds !== null, static fn (Builder $some): Builder => $some->whereIn('kind', $kinds));
        // A page that was read in this round and shows it no more says so, also where the rest was not read.
        $readNow = StrategySiteCheck::query()->whateverItNeeds()->where('strategy_presence_place_id', $place->id)->where('round', $round)->where('found', '!=', '{}')->select('address');
        $open->when(! $isWhole, static fn (Builder $some): Builder => $some->where(static fn (Builder $any): Builder => $any->whereIn('address', $readNow)
            // What is said of the pages together was worked out again. That an article is not there can only be told by a whole walk.
            ->orWhere(static fn (Builder $all): Builder => $all->whereNull('address')->where('kind', '!=', 'article_not_seen'))
            ->orWhere('last_seen_on', '<', CarbonImmutable::parse($today)->subDays(self::FORGOTTEN_AFTER_DAYS)->toDateString())))->update(['state' => StrategyPresenceFinding::CLEARED, 'cleared_on' => $today]);
    }

    private function rests(Knowledge $who, StrategyPresenceFinding $finding, FindingDraft $draft): void
    {
        $rows = $draft->observations === [] ? collect() : ResearchObservation::query()->with('translations')->whereKey($draft->observations)->get();

        foreach ($rows as $row) {
            $this->evidence->attach($finding, $this->evidence->keep($who->company, EvidenceDraft::ofObservation(KeptObservations::one($row), $draft->said)), EvidenceKind::SUPPORTS);
        }

        if ($rows->isNotEmpty() || $draft->checkId === null) {
            return;
        }

        $check = StrategySiteCheck::query()->whateverItNeeds()->findOrFail($draft->checkId);
        // How a page answered, or how it is made, is seen by the reader and stands in no sentence of the page.
        $this->evidence->attach($finding, $this->evidence->keep($who->company, new EvidenceDraft(
            EvidenceKind::PUBLIC_OBSERVATION,
            ['observation_id' => null, 'version_id' => $check->research_version_id, 'address' => $check->address, 'state' => $check->state, 'status' => $check->status, 'on' => $check->checked_on->toDateString()],
            Standing::OBSERVED_PUBLIC, Said::of('strategy_presence.a_look', ['address' => $check->address, 'day' => $check->checked_on->toDateString(), 'found' => $draft->said]), observedAt: $check->checked_at,
        )), EvidenceKind::SUPPORTS);
    }
}
