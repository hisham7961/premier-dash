<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Research\Observation;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Profile\Readiness;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Standing;
use App\Domain\Strategy\Watching\ChangeInASentence;
use App\Models\ResearchPageVersion;
use App\Models\StrategyEvidence;
use App\Models\StrategyFind;
use App\Models\StrategyResearchRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Everything the research found for one company: what it is, how it fits, what speaks against it and what it rests on.
 *
 * Whoever is somebody outside is handed to the one book of parties as a suggestion. Nothing here confirms anything:
 * a person does, and a weak lead stays one until then.
 */
final readonly class FindsDesk
{
    /** So many facts of a page are kept as evidence, the ones that say who and how much first. */
    private const MOST_EVIDENCE = 8;

    private const TELLS_MOST = ['name', 'country', 'price', 'low_price', 'availability', 'brand', 'legal_name', 'rating', 'published', 'title'];

    /** So many products of one page are worth a row each. */
    private const MOST_OF_ONE_PAGE = 5;

    /** What was read is looked at again after so many days. */
    private const FRESH_DAYS = 90;

    public function __construct(
        private Relevance $relevance,
        private PartyBook $parties,
        private ScoreDesk $scores,
        private EvidenceDesk $evidence,
        private SourcesCompared $sources,
        private Exclusions $exclusions,
        private WhatWasRead $read,
        private EntityClock $clock,
        private AuditLogger $audit,
    ) {}

    /**
     * Keep what a site is to the aim of a run. Done again, it is the same rows.
     *
     * @return array{finds: list<StrategyFind>, left_out: string|null} why nothing of it was kept, in the words of `strategy_look.left_out`
     */
    public function take(StrategyResearchRun $run, Knowledge $who, SiteSeen $site): array
    {
        [$name, $from] = $site->name();
        $why = $this->exclusions->whyLeftOut($who, $site->address(), $name);

        if ($why !== null) {
            return ['finds' => [], 'left_out' => $why];
        }

        return match ($run->kind) {
            AimKind::PRODUCT, AimKind::APP => ['finds' => $this->things($run, $who, $site), 'left_out' => null],
            // Which countries pages speak of is told over all of them, at the end.
            AimKind::MARKET => ['finds' => [], 'left_out' => null],
            AimKind::REPORT, AimKind::TREND => ['finds' => [$this->keep($run, $who, $site, mb_substr(trim((string) $site->versions[0]->title) ?: $name, 0, 300), 'title', (string) $site->versions[0]->page->address)], 'left_out' => null],
            AimKind::SOURCE => ['finds' => [$this->keep($run, $who, $site, $name, $from, $site->address())], 'left_out' => null],
            default => $this->party($run, $who, $site, $name, $from),
        };
    }

    /**
     * Countries that pages of several sources speak of and the company is not in.
     *
     * @return list<StrategyFind>
     */
    public function markets(StrategyResearchRun $run, Knowledge $who): array
    {
        $ours = array_filter(array_map(static fn ($one): ?string => is_array($one->value) ? ($one->value['country'] ?? null) : null, $who->markets()));
        $seen = [];

        foreach ($run->steps()->where('state', 'done')->orderBy('position')->get() as $step) {
            $site = $this->read->site($step->versions);

            foreach ($site === null ? [] : $site->countries() as $country) {
                if (! in_array($country, $ours, true)) {
                    $seen[$country][] = $site;
                }
            }
        }

        $finds = [];

        foreach ($seen as $country => $sites) {
            $versions = array_merge(...array_map(static fn (SiteSeen $one): array => $one->versions, $sites));
            $all = new SiteSeen($versions, array_merge(...array_map(static fn (SiteSeen $one): array => $one->facts, $sites)));
            $isAlone = count(array_unique($this->sources->families($versions))) < 2;
            $finds[] = $this->keep($run, $who, $all, Vocabulary::place($country, 'en'), 'place', null, $isAlone, [$country]);
        }

        return $finds;
    }

    /** Work out again how everything nobody has decided about fits, by what the profile says now. Returns how many moved. */
    public function matchAgain(Knowledge $who, ?Turn $turn = null): int
    {
        $moved = 0;
        $isExploratory = $who->isReadyFor(Purpose::RESEARCH)->state !== Readiness::READY;

        foreach (StrategyFind::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyFind::SUGGESTED)->with('party')->orderBy('id')->lazyById(100) as $find) {
            if (Turn::isOver($turn)) {
                break;
            }

            $site = $find->decision() === StrategyFind::SUGGESTED && $find->kind !== AimKind::MARKET ? $this->read->site($find->versions) : null;

            if ($site === null) {
                continue;
            }

            $before = [$find->strength, $find->relevance];
            $fit = $this->relevance->of($who, $site, $find->kind, $isExploratory);
            $this->write($find, $who, $fit, $isExploratory);

            if ($fit->strength !== StrategyFind::SET_ASIDE && $find->strategy_party_id === null && AimKind::role($find->kind) !== null) {
                $find->update(['strategy_party_id' => $this->parties->suggest($who, $this->draftOf($find->kind, $site, $find->name, $fit))?->id]);
            }

            $moved += [$find->strength, $find->refresh()->relevance] === $before ? 0 : 1;
        }

        return $moved;
    }

    /** Decide about something that was found. Somebody outside is decided about in the one book of parties. */
    public function decide(StrategyFind $find, string $state, User $by, ?string $because): void
    {
        DB::transaction(function () use ($find, $state, $by, $because): void {
            $held = StrategyFind::query()->lockForUpdate()->findOrFail($find->id);
            $was = $held->decision();

            if ($held->party !== null) {
                match ($state) {
                    StrategyFind::CONFIRMED => $this->parties->confirm($held->party, $by, $because),
                    StrategyFind::EXCLUDED => $this->parties->exclude($held->party, $by, (string) $because),
                    default => $this->parties->reject($held->party, $by, (string) $because),
                };
            } else {
                $held->forceFill(['state' => $state, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because])->save();
            }

            $this->audit->log('strategy.find.decided', $held, ['state' => ['from' => $was, 'to' => $state]], actor: $by);
        });
    }

    /** Say that a piece of evidence under a find is wrong: with what is right, or only that it is not to be relied on. */
    public function correct(StrategyFind $find, Knowledge $who, StrategyEvidence $evidence, ?string $right, string $because, User $by): StrategyEvidence
    {
        return DB::transaction(function () use ($find, $who, $evidence, $right, $because, $by): StrategyEvidence {
            $kept = $this->evidence->keep($who->company, new EvidenceDraft(
                EvidenceKind::STATEMENT, ['text' => $because, 'by' => (int) $by->id, 'instead_of' => (int) $evidence->id, 'read_as' => $right],
                $right === null ? Standing::UNKNOWN : Standing::OWNER_STATED,
                Said::of('strategy_look.corrected.'.($right === null ? 'not_relied_on' : 'by_a_person'), $right === null ? [] : ['value' => $right]),
                needs: $evidence->needs, supersedes: (int) $evidence->id,
            ));
            $this->evidence->attach($find, $kept, $right === null ? EvidenceKind::CONTRADICTS : EvidenceKind::CONTEXT);
            $this->audit->log('strategy.evidence.corrected', $find, ['evidence_id' => (int) $evidence->id, 'is_replaced' => $right !== null], actor: $by);

            return $kept;
        });
    }

    /** @return array{finds: list<StrategyFind>, left_out: string|null} */
    private function party(StrategyResearchRun $run, Knowledge $who, SiteSeen $site, string $name, string $from): array
    {
        if ($this->parties->whyLeftOut($who, $this->draftOf($run->kind, $site, $name, null)) !== null) {
            return ['finds' => [], 'left_out' => 'one_of_ours_or_left_out'];
        }

        return ['finds' => [$this->keep($run, $who, $site, $name, $from, $site->address())], 'left_out' => null];
    }

    /** @return list<StrategyFind> */
    private function things(StrategyResearchRun $run, Knowledge $who, SiteSeen $site): array
    {
        $thing = $run->kind === AimKind::APP ? 'app' : 'product';
        $items = [];

        foreach ($site->facts as $one) {
            if ($one->thing === $thing && trim($one->about) !== '') {
                $items[$one->versionId.'.'.$one->item][] = $one;
            }
        }

        $finds = [];

        foreach (array_slice($items, 0, self::MOST_OF_ONE_PAGE) as $facts) {
            $version = array_values(array_filter($site->versions, static fn (ResearchPageVersion $one): bool => (int) $one->id === $facts[0]->versionId))[0];
            $finds[] = $this->keep($run, $who, new SiteSeen([$version, ...array_filter($site->versions, static fn (ResearchPageVersion $one): bool => ! $one->is($version))], $facts), mb_substr($facts[0]->about, 0, 300), 'their_word', (string) $version->page->address);
        }

        return $finds;
    }

    /** @param  list<string>|null  $places */
    private function keep(StrategyResearchRun $run, Knowledge $who, SiteSeen $site, string $name, string $from, ?string $address, bool $isAlone = false, ?array $places = null): StrategyFind
    {
        $fit = $this->relevance->of($who, $site, $run->kind, $run->is_exploratory);
        $today = $this->clock->today($who->company)->toDateString();
        // The same subject by where it stands, and by its name only where it is a country.
        $isParty = AimKind::role($run->kind) !== null;
        $digest = hash('sha256', match (true) {
            $address === null => $name,
            $isParty => $site->place?->ownDomain() ?? $site->place?->whole ?? $address,
            default => $address.'#'.ReadWords::of($name)->text,
        });

        return DB::transaction(function () use ($run, $who, $site, $name, $from, $address, $isAlone, $places, $fit, $today, $digest): StrategyFind {
            $find = StrategyFind::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'kind' => $run->kind, 'digest' => $digest], [
                'first_run_id' => $run->id, 'last_run_id' => $run->id, 'name' => $name, 'name_from' => $from, 'address' => $address, 'host' => $address === null ? null : $site->host,
                'language' => $site->versions[0]->language, 'strength' => StrategyFind::WEAK, 'coverage' => '0', 'confidence' => $fit->confidence->toKept(), 'found_on' => $today, 'seen_on' => $today,
            ]);
            $find->fill([
                'last_run_id' => $run->id, 'seen_on' => $today, 'versions' => array_values(array_unique([...$site->versionIds(), ...array_slice($find->versions ?? [], 0, 20)])),
                'places' => $places ?? $site->countries(), 'claims' => array_slice($this->sources->of($site->versions, AimKind::role($run->kind) === null && $address !== null ? $name : null), 0, 40),
                // A name of their own is better than the name of their site.
                ...$find->name_from === 'domain' && $from !== 'domain' ? ['name' => $name, 'name_from' => $from] : [],
            ])->save();
            $this->write($find, $who, $fit, $run->is_exploratory, $isAlone);

            if (AimKind::role($run->kind) !== null && $fit->strength !== StrategyFind::SET_ASIDE) {
                $party = $this->parties->suggest($who, $this->draftOf($run->kind, $site, $name, $fit));
                $find->update(['strategy_party_id' => $party?->id]);
                $party?->roles()->whateverItNeeds()->where('role', AimKind::role($run->kind))->whereNull('market')->update(['fit_score_id' => $find->strategy_score_id]);
            }

            $this->restOn($find, $who, $site->facts, $fit->matched);

            return $find;
        });
    }

    private function write(StrategyFind $find, Knowledge $who, Fit $fit, bool $isExploratory, bool $isAlone = false): void
    {
        $strength = $isAlone && $fit->strength === StrategyFind::STRONG ? StrategyFind::WEAK : $fit->strength;
        $against = $isAlone ? [...$fit->against, Said::of('strategy_look.against.needs_a_second_source')] : $fit->against;
        $find->forceFill([
            'strength' => $strength, 'closeness' => $fit->closeness, 'relevance' => $fit->score->value, 'coverage' => $fit->score->coverage,
            'strategy_score_id' => $this->scores->keep($fit->score, $who, $find)->id,
            'why' => Said::allToKept($fit->why), 'against' => Said::allToKept($against), 'matched' => $fit->matched,
            'confidence' => ($isAlone ? Confidence::of(Confidence::LOW, Said::of('strategy_core.because.one_source')) : $fit->confidence)->toKept(),
            'is_exploratory' => $isExploratory, 'profile_version_id' => $who->versionId,
        ])->save();
    }

    private function draftOf(string $kind, SiteSeen $site, string $name, ?Fit $fit): PartyDraft
    {
        return new PartyDraft(
            $name, 'look', [(string) AimKind::role($kind) => $fit === null ? [] : $fit->why],
            $fit->confidence ?? Confidence::of(Confidence::LOW, Said::of('strategy_core.because.one_source')), address: $site->address(), markets: $site->countries(),
        );
    }

    /**
     * @param  list<Observation>  $facts
     * @param  list<string>  $matched
     */
    private function restOn(StrategyFind $find, Knowledge $who, array $facts, array $matched): void
    {
        $until = $this->clock->today($who->company)->addDays(self::FRESH_DAYS)->toDateString();
        $facts = array_values(array_filter($facts, static fn (Observation $one): bool => in_array($one->kind, self::TELLS_MOST, true)));
        usort($facts, static fn (Observation $a, Observation $b): int => array_search($a->kind, self::TELLS_MOST, true) <=> array_search($b->kind, self::TELLS_MOST, true));

        foreach (array_slice($facts, 0, self::MOST_EVIDENCE) as $one) {
            $this->evidence->attach($find, $this->evidence->keep($who->company, EvidenceDraft::ofObservation($one, ChangeInASentence::seen($one), freshUntil: $until, limitations: array_map(
                static fn (string $doubt): Said => Said::of('strategy_look.doubts.'.$doubt), $one->doubts,
            ))), EvidenceKind::SUPPORTS);
        }

        // What the company knows of itself and this was matched with stands beside it.
        $own = [];

        foreach (Section::ALL as $section) {
            foreach ($who->section($section) as $one) {
                $own = in_array($one->key, $matched, true) ? [...$own, ...$one->evidenceIds] : $own;
            }
        }

        foreach (StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->whereKey(array_unique($own))->get() as $kept) {
            $this->evidence->attach($find, $kept, EvidenceKind::CONTEXT);
        }
    }
}
