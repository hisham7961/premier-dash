<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Research\PageRead;
use App\Domain\Research\Reading\KeptObservations;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Presence\Sites\SiteJudge;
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
 * is found, and what a person set aside stays aside for as long as it is the same.
 */
final readonly class Findings
{
    /** A page nothing leads to any more is not asked for again, so what stood on it ends by itself. */
    private const FORGOTTEN_AFTER_DAYS = 30;

    public function __construct(private EvidenceDesk $evidence, private EntityClock $clock, private AuditLogger $audit) {}

    /**
     * What was found is kept or renewed, and what was open and is not there any more is cleared, as far as these
     * looks can tell.
     *
     * @param  list<FindingDraft>  $found
     * @return int how many are new
     */
    public function after(Knowledge $who, StrategyPresencePlace $place, array $found, Seen $looks): int
    {
        [$seen, $new] = [[], 0];

        foreach ($found as $draft) {
            $digest = hash('sha256', implode("\n", [$place->id, $draft->kind, $draft->address, $draft->subject]));
            $needs = array_values(array_unique([...$place->needs, ...$draft->needs]));
            $row = [
                'severity' => $draft->severity, 'nature' => $draft->nature, 'said' => $draft->said->toKept(), 'confidence' => $draft->confidence->toKept(),
                'offer_key' => $draft->offerKey, 'country' => $draft->country, 'asks_the_law' => $draft->asksTheLaw, 'needs' => $needs, 'last_seen_on' => $looks->on,
                'gist' => $draft->about === null ? null : hash('sha256', $draft->about),
            ];
            $kept = StrategyPresenceFinding::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'digest' => $digest], [
                ...$row, 'strategy_presence_place_id' => $place->id, 'kind' => $draft->kind, 'address' => $draft->address, 'subject' => $draft->subject, 'state' => StrategyPresenceFinding::OPEN, 'first_seen_on' => $looks->on,
            ]);

            if ($kept->wasRecentlyCreated) {
                $new++;
            } else {
                $new += $this->renew($kept, $row) ? 1 : 0;
            }

            $this->rests($who, $kept, $draft, $needs);
            $seen[] = $kept->id;
        }

        $this->clear($place, $seen, $looks, $this->clock->today($who->company)->toDateString());

        return $new;
    }

    /**
     * Another price or another claim on the same page is something nobody decided about yet: what was said of the
     * last one stays on the trail, and neither its reason nor its place in the compliance center covers this one.
     *
     * @param  array<string, mixed>  $row
     */
    private function renew(StrategyPresenceFinding $kept, array $row): bool
    {
        $isAnother = $kept->gist !== null && $row['gist'] !== $kept->gist;
        $isBack = $kept->state === StrategyPresenceFinding::CLEARED || ($isAnother && $kept->state === StrategyPresenceFinding::SET_ASIDE);

        if ($isAnother && ($kept->state === StrategyPresenceFinding::SET_ASIDE || $kept->law_link !== null)) {
            $this->audit->log('strategy.presence_finding.became_another', $kept, context: ['legal_entity_id' => (int) $kept->legal_entity_id, 'kind' => $kept->kind, 'state' => $kept->state, 'link' => $kept->law_link]);
        }

        $kept->update([...$row, ...$isAnother ? ['law_link' => null] : [], ...$isBack ? [
            ...$kept->askedAgain(StrategyPresenceFinding::SET_ASIDE), 'state' => StrategyPresenceFinding::OPEN, 'cleared_on' => null, 'first_seen_on' => $row['last_seen_on'],
        ] : []]);

        return $isBack;
    }

    public function setAside(StrategyPresenceFinding $finding, string $because, User $by): void
    {
        $this->decide($finding, ['state' => StrategyPresenceFinding::SET_ASIDE, 'because' => $because, 'cleared_on' => null], $by, 'set_aside');
    }

    public function openAgain(StrategyPresenceFinding $finding, User $by): void
    {
        $finding->update([...$finding->askedAgain(StrategyPresenceFinding::SET_ASIDE), 'state' => StrategyPresenceFinding::OPEN, 'cleared_on' => null]);
        $this->audit->log('strategy.presence_finding.opened_again', $finding, context: ['legal_entity_id' => (int) $finding->legal_entity_id, 'kind' => $finding->kind], actor: $by);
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

    /** @param  list<int>  $seen */
    private function clear(StrategyPresencePlace $place, array $seen, Seen $looks, string $today): void
    {
        $there = static fn (): Builder => StrategyPresenceFinding::query()->whateverItNeeds()->where('strategy_presence_place_id', $place->id)->whereNotIn('id', $seen);
        $gone = ['state' => StrategyPresenceFinding::CLEARED, 'cleared_on' => $today];

        // What was looked for by itself was looked for sure. An outage that is over is over also where somebody set it aside: the next is another one.
        if ($looks->kinds !== null) {
            $there()->whereIn('state', [StrategyPresenceFinding::OPEN, StrategyPresenceFinding::SET_ASIDE])->whereIn('kind', $looks->kinds)->update($gone);

            return;
        }

        $asked = static fn (): Builder => StrategySiteCheck::query()->whateverItNeeds()->where('strategy_presence_place_id', $place->id)->where('round', $looks->round)->select('address');
        // Only a page that came, or that is not there at all, shows something no more.
        $told = $asked()->where(static fn (Builder $any): Builder => $any->whereNotNull('research_version_id')->orWhere('state', PageRead::GONE));

        $there()->where('state', StrategyPresenceFinding::SET_ASIDE)->whereIn('kind', array_diff([...SiteJudge::AT_THE_DOOR, 'page_fails'], $looks->not))->whereIn('address', $told)->update($gone);
        $there()->where('state', StrategyPresenceFinding::OPEN)->whereNotIn('kind', $looks->not)
            ->when(! $looks->isWhole, static fn (Builder $some): Builder => $some->where(static fn (Builder $any): Builder => $any->whereIn('address', $told)
                // What is said of the pages together is worked out anew where every page that was asked for came. That an article is not there takes a whole walk.
                ->when($looks->isThorough, static fn (Builder $all): Builder => $all->orWhere(static fn (Builder $of): Builder => $of->whereNull('address')->where('kind', '!=', 'article_not_seen')))
                // And that it is there after all takes one page.
                ->orWhere(static fn (Builder $all): Builder => $all->whereIn('kind', ['article_not_seen', 'rule_not_seen'])->whereIn('subject', $looks->subjects))
                ->orWhere(static fn (Builder $old): Builder => $old->where('last_seen_on', '<', CarbonImmutable::parse($looks->on)->subDays(self::FORGOTTEN_AFTER_DAYS)->toDateString())
                    ->where(static fn (Builder $where): Builder => $where->whereNull('address')->orWhereNotIn('address', $asked())))))
            ->update($gone);
    }

    /** @param  list<string>  $needs  of the finding, whose words the evidence repeats */
    private function rests(Knowledge $who, StrategyPresenceFinding $finding, FindingDraft $draft, array $needs): void
    {
        $rows = $draft->observations === [] ? collect() : ResearchObservation::query()->with('translations')->whereKey($draft->observations)->get();

        foreach ($rows as $row) {
            $this->evidence->attach($finding, $this->evidence->keep($who->company, new EvidenceDraft(...[...get_object_vars(EvidenceDraft::ofObservation(KeptObservations::one($row), $draft->said)), 'needs' => $needs])), EvidenceKind::SUPPORTS);
        }

        if ($rows->isNotEmpty() || $draft->checkId === null) {
            return;
        }

        $check = StrategySiteCheck::query()->whateverItNeeds()->findOrFail($draft->checkId);
        // How a page answered, or how it is made, is seen by the reader and stands in no sentence of the page.
        $this->evidence->attach($finding, $this->evidence->keep($who->company, new EvidenceDraft(
            EvidenceKind::PUBLIC_OBSERVATION,
            ['observation_id' => null, 'version_id' => $check->research_version_id, 'address' => $check->address, 'state' => $check->state, 'status' => $check->status, 'on' => $check->checked_on->toDateString()],
            Standing::OBSERVED_PUBLIC, Said::of('strategy_presence.a_look', ['address' => $check->address, 'day' => $check->checked_on->toDateString(), 'found' => $draft->said]), observedAt: $check->checked_at, needs: $needs,
        )), EvidenceKind::SUPPORTS);
    }
}
