<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Facts;

use App\Domain\Strategy\Profile\Registers\RegisterDesk;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyProfileFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What is said about a company, who said it, and what a person made of it.
 *
 * It is only added to. What holds at a place ends when something newer is confirmed there, and stays to be
 * read. A page or a model never takes the place of what the books or a person say: it waits beside it,
 * and until somebody decides the place is in conflict.
 */
final readonly class FactBook
{
    /** It waits for a person. */
    public const NEW = 'new';

    /** It holds or waits already. */
    public const KNOWN = 'known';

    /** Somebody turned it down, and there is nothing new to it. */
    public const TURNED_DOWN = 'turned_down';

    /** After so many days what the books say of the company is offered again with the figures of today. */
    private const HOLDS_FOR_DAYS = 90;

    public function __construct(private RegisterDesk $desk) {}

    /** @return array{0: StrategyProfileFact|null, 1: string} the fact where it is new or known, and which of the two */
    public function propose(LegalEntity $company, FactDraft $draft): array
    {
        return $this->alone($company, function () use ($company, $draft): array {
            $fingerprint = FactShape::fingerprint($draft->value);
            $basis = hash('sha256', $draft->origin.'|'.$draft->basis);
            $said = $this->at($company, $draft->section, $draft->key, $draft->market);
            $holds = $said->firstWhere('state', StrategyProfileFact::CONFIRMED);
            $same = $said->filter(static fn (StrategyProfileFact $one): bool => FactShape::agree($one->value, $draft->value));
            $known = $same->first(static fn (StrategyProfileFact $one): bool => in_array($one->state, [StrategyProfileFact::CONFIRMED, StrategyProfileFact::PROPOSED], true));

            if ($known !== null && ! $this->isDue($known, $draft)) {
                $known->update(['last_found_on' => max($known->last_found_on->toDateString(), $draft->on)]);
                $this->desk->rests($company, $known, $draft->evidence);

                return [$known, self::KNOWN];
            }

            if ($known !== null && $this->wasTurnedDownSince($known, $draft, $basis, $said)) {
                return [null, self::TURNED_DOWN];
            }

            if ($known === null && $same->contains(static fn (StrategyProfileFact $one): bool => $one->basis === $basis && ! self::wasPassedByItsOwn($one, $said))) {
                return [null, self::TURNED_DOWN];
            }

            // The next reading of the same books takes the place of the one nobody has looked at yet.
            $said->where('state', StrategyProfileFact::PROPOSED)->filter(static fn (StrategyProfileFact $one): bool => $one->basis === $basis)
                ->each(static fn (StrategyProfileFact $one) => $one->update(['state' => StrategyProfileFact::SUPERSEDED]));

            return [$this->write($company, $draft, $fingerprint, $basis), self::NEW];
        });
    }

    /**
     * What a person of the company says. It holds from then on, unless something else holds there already
     * that they did not say they have seen. What another voice offered there goes on waiting beside it.
     *
     * Where something holds that they may not see they are told that, and the same whatever they say.
     *
     * @param  int|null  $insteadOf  the fact that holds there now, or that nobody knew anything of the part, as they saw it
     * @return array{0: StrategyProfileFact|null, 1: list<string>}
     */
    public function state(LegalEntity $company, FactDraft $draft, User $by, ?int $insteadOf = null, bool $isPublic = false): array
    {
        if ($isPublic && ! FactShape::mayBePublic($draft->section)) {
            return [null, ['never_outside']];
        }

        return $this->alone($company, function () use ($company, $draft, $by, $insteadOf, $isPublic): array {
            $holds = $this->at($company, $draft->section, $draft->key, $draft->market)->firstWhere('state', StrategyProfileFact::CONFIRMED);
            $fingerprint = FactShape::fingerprint($draft->value);

            if ($holds !== null && ! $holds->mayBeReadBy($by)) {
                return [null, ['holds_out_of_sight']];
            }

            if ($holds === null && $insteadOf !== null && $draft->section !== Section::OFFERS
                && $this->at($company, $draft->section, FactShape::notKnown($draft->section), null)->firstWhere('state', StrategyProfileFact::CONFIRMED)?->id === $insteadOf) {
                // Said in the place of "nobody knows", it has a place of its own, and ends that when it holds.
                $insteadOf = null;
            }

            if ($holds?->id !== $insteadOf) {
                return $holds !== null && $holds->fingerprint === $fingerprint ? [$holds, []] : [null, [$insteadOf === null ? 'something_holds_there' : 'changed_meanwhile']];
            }

            if ($holds !== null && FactShape::written($holds->value) === FactShape::written($draft->value) && $holds->language === $draft->language) {
                return [$holds, ['nothing_changes']];
            }

            $fact = $this->write($company, $draft, $fingerprint, hash('sha256', $draft->origin.'|'.$draft->basis), $by);
            $this->confirm($company, $fact, $by, $isPublic, null, isTheirWord: true);

            return [$fact, []];
        });
    }

    /**
     * Confirm what was proposed or turn it down. What is confirmed ends what held there and whatever else
     * waited there that this person may see.
     *
     * @return list<string> what stands in the way
     */
    public function decide(LegalEntity $company, StrategyProfileFact $fact, bool $itIsSo, User $by, bool $isPublic = false, ?string $because = null): array
    {
        if ($isPublic && ! FactShape::mayBePublic($fact->section)) {
            return ['never_outside'];
        }

        return $this->alone($company, function () use ($company, $fact, $itIsSo, $by, $isPublic, $because): array {
            $fact = $fact->newQuery()->whateverItNeeds()->whereKey($fact->id)->firstOrFail();

            if ($fact->state !== StrategyProfileFact::PROPOSED) {
                return ['already_decided'];
            }

            $itIsSo ? $this->confirm($company, $fact, $by, $isPublic, $because) : $this->end($fact, StrategyProfileFact::REFUSED, $by, $because);

            return [];
        });
    }

    /** @return list<string> */
    public function withdraw(LegalEntity $company, StrategyProfileFact $fact, User $by, ?string $because): array
    {
        return $this->alone($company, function () use ($fact, $by, $because): array {
            $fact = $fact->newQuery()->whateverItNeeds()->whereKey($fact->id)->firstOrFail();

            if ($fact->state !== StrategyProfileFact::CONFIRMED) {
                return ['does_not_hold'];
            }

            $this->end($fact, StrategyProfileFact::WITHDRAWN, $by, $because);

            return [];
        });
    }

    /** @return list<string> */
    public function mayBeNamedOutside(LegalEntity $company, StrategyProfileFact $fact, bool $isPublic): array
    {
        return $this->alone($company, function () use ($fact, $isPublic): array {
            $fact = $fact->newQuery()->whateverItNeeds()->whereKey($fact->id)->firstOrFail();

            if ($isPublic && (! FactShape::mayBePublic($fact->section) || $fact->needs !== [])) {
                return ['never_outside'];
            }

            if ($fact->state !== StrategyProfileFact::CONFIRMED) {
                return ['does_not_hold'];
            }

            $fact->update(['is_public' => $isPublic]);

            return [];
        });
    }

    /**
     * What waits at a place where it says something else than another voice does, by that place.
     *
     * @param  Collection<int, StrategyProfileFact>  $facts  confirmed and proposed ones
     * @return array<string, list<int>> the numbers of the facts that disagree
     */
    public static function conflicts(Collection $facts): array
    {
        $found = [];

        foreach ($facts->whereIn('state', [StrategyProfileFact::CONFIRMED, StrategyProfileFact::PROPOSED])->groupBy(static fn (StrategyProfileFact $one): string => $one->place()) as $place => $said) {
            foreach ($said as $one) {
                foreach ($said as $other) {
                    if (! FactShape::agree($one->value, $other->value) && ! Origin::speaksWithOneVoice($one->origin, $other->origin)) {
                        $found[$place] = $said->modelKeys();
                    }
                }
            }
        }

        return $found;
    }

    /** @return Collection<int, StrategyProfileFact> newest first, whatever became of them */
    public function at(LegalEntity $company, string $section, string $key, ?string $market): Collection
    {
        return StrategyProfileFact::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->at($section, $key, $market)->orderByDesc('id')->get();
    }

    private function write(LegalEntity $company, FactDraft $draft, string $fingerprint, string $basis, ?User $by = null): StrategyProfileFact
    {
        $fact = StrategyProfileFact::query()->create([
            'legal_entity_id' => $company->id, 'section' => $draft->section, 'key' => $draft->key, 'market' => $draft->market,
            'value' => $draft->value, 'language' => $draft->language,
            'standing' => $draft->value === null ? Standing::UNKNOWN : ($draft->standing ?? Origin::standing($draft->origin)),
            'origin' => $draft->origin, 'found_as' => $draft->foundAs?->toKept(), 'said_on' => $draft->on, 'last_found_on' => $draft->on,
            'fingerprint' => $fingerprint, 'basis' => $basis, 'state' => StrategyProfileFact::PROPOSED, 'needs' => $draft->needs, 'stated_by' => $by?->id,
        ]);
        $this->desk->rests($company, $fact, $draft->evidence);

        return $fact;
    }

    private function confirm(LegalEntity $company, StrategyProfileFact $fact, User $by, bool $isPublic, ?string $because, bool $isTheirWord = false): void
    {
        foreach ($this->at($company, $fact->section, $fact->key, $fact->market) as $other) {
            if ($other->id === $fact->id) {
                continue;
            }

            // To say something is not to decide on what another voice says otherwise, and nobody decides on what they may not see.
            $isSettled = $other->mayBeReadBy($by) && (! $isTheirWord || Origin::speaksWithOneVoice($other->origin, $fact->origin) || FactShape::agree($other->value, $fact->value));

            if ($other->state === StrategyProfileFact::CONFIRMED) {
                $this->end($other, StrategyProfileFact::SUPERSEDED, $by, null, (int) $fact->id);
            } elseif ($other->state === StrategyProfileFact::PROPOSED && $isSettled) {
                $this->end($other, StrategyProfileFact::REFUSED, $by, null, (int) $fact->id);
            }
        }

        // Whoever says something of a part has said that it is known.
        if ($fact->value !== null && in_array($fact->section, FactShape::SECTIONS, true)) {
            $this->at($company, $fact->section, FactShape::notKnown($fact->section), null)->where('state', StrategyProfileFact::CONFIRMED)
                ->each(fn (StrategyProfileFact $one) => $this->end($one, StrategyProfileFact::SUPERSEDED, $by, null, (int) $fact->id));
        }

        $needs = $isPublic ? [] : FactShape::needsOnceConfirmed($fact->section, $fact->needs);
        $fact->update(['state' => StrategyProfileFact::CONFIRMED, 'needs' => $needs, 'is_public' => $isPublic, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because]);
    }

    private function end(StrategyProfileFact $fact, string $as, User $by, ?string $because, ?int $for = null): void
    {
        $fact->update(['state' => $as, 'is_public' => false, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because, 'superseded_by_id' => $for]);
    }

    /** The same is known, and what stands beside it is a season old. */
    private function isDue(StrategyProfileFact $known, FactDraft $draft): bool
    {
        return $known->state === StrategyProfileFact::CONFIRMED && Origin::speaksWithOneVoice($known->origin, $draft->origin)
            && $known->origin !== Origin::PERSON && FactShape::written($known->value) !== FactShape::written($draft->value)
            && $known->said_on->addDays(self::HOLDS_FOR_DAYS)->lessThan(CarbonImmutable::parse($draft->on));
    }

    /**
     * Somebody looked at newer figures and left what holds as it is. That is asked again after a season, as
     * it is after a confirmation, and never with the figures they turned down.
     *
     * @param  Collection<int, StrategyProfileFact>  $said
     */
    private function wasTurnedDownSince(StrategyProfileFact $holds, FactDraft $draft, string $basis, Collection $said): bool
    {
        return $said->contains(static fn (StrategyProfileFact $one): bool => $one->state === StrategyProfileFact::REFUSED && $one->basis === $basis && $one->id > $holds->id
            && (FactShape::undated($one->value) === FactShape::undated($draft->value) || $one->said_on->addDays(self::HOLDS_FOR_DAYS)->greaterThanOrEqualTo(CarbonImmutable::parse($draft->on))));
    }

    /**
     * What the books said once and then said otherwise may come back. What a person put something else in
     * the place of may not.
     *
     * @param  Collection<int, StrategyProfileFact>  $said
     */
    private static function wasPassedByItsOwn(StrategyProfileFact $one, Collection $said): bool
    {
        $newer = $one->superseded_by_id === null ? null : $said->firstWhere('id', $one->superseded_by_id);

        return $one->state === StrategyProfileFact::SUPERSEDED && ($newer === null || Origin::speaksWithOneVoice($newer->origin, $one->origin));
    }

    /**
     * One after the other for each company, so that two decisions on one place cannot both hold.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function alone(LegalEntity $company, Closure $work): mixed
    {
        return DB::transaction(static function () use ($company, $work): mixed {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

            return $work();
        });
    }
}
