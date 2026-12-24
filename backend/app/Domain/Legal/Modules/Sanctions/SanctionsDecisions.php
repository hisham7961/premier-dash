<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Sanctions;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\SanctionsPotentialMatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * What a named person decides about a likeness, and what follows when they say it is the same party.
 *
 * The party is marked wherever its name stands, the people who answer for the company's duties are
 * told, and a risk is opened for them to confirm. Nothing is stopped or sent, and how serious it is
 * and how likely are the person's to say. One party has one open risk however many lists name it.
 */
final readonly class SanctionsDecisions
{
    public const DECIDED = 'legal.sanctions.decided';

    public const LIFTED = 'legal.sanctions.mark_lifted';

    public function __construct(
        private SanctionsScreening $screening,
        private RiskRegister $risks,
        private SanctionsNews $news,
        private AuditLogger $audit,
    ) {}

    /** @return array{0: SanctionsPotentialMatch|null, 1: list<string>} */
    public function decide(SanctionsPotentialMatch $match, string $decision, string $reason, User $by, ?string $severity = null, ?string $likelihood = null): array
    {
        return DB::transaction(function () use ($match, $decision, $reason, $by, $severity, $likelihood): array {
            $held = self::held($match);

            if ($held->isAdjudicated()) {
                return [null, ['already_decided']];
            }

            $isIt = $decision === SanctionsVocabulary::CONFIRMED;
            // Whoever may decide this and may not write risks leaves the risk to those who may, and
            // they are told that none is on record yet.
            $writes = $isIt && $by->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS);
            $risk = $writes ? $this->openRiskOf($held) : null;

            if ($writes && $risk === null && ($unsaid = self::unsaid($severity, $likelihood)) !== []) {
                return [null, $unsaid];
            }

            $decided = $this->screening->adjudicate($held, $decision, (int) $by->id, $reason);

            if ($writes) {
                $this->leadTo($decided, $risk ?? $this->recordRisk($decided, $by, (string) $severity, (string) $likelihood), $by);
            }

            $this->audit->log(self::DECIDED, $decided, [
                'adjudication' => ['from' => SanctionsVocabulary::PENDING, 'to' => $decided->adjudication],
            ], [
                'legal_entity_id' => (int) $decided->legal_entity_id,
                'run_id' => (int) $decided->sanctions_screening_run_id,
                ...($decided->legal_risk_id === null ? [] : ['legal_risk_id' => (int) $decided->legal_risk_id]),
            ], $by);

            if ($isIt) {
                $this->news->confirmed($decided);
            }

            return [$decided, []];
        });
    }

    /**
     * Put a confirmed party on the register of risks, where the confirmation did not.
     *
     * @return array{0: SanctionsPotentialMatch|null, 1: list<string>}
     */
    public function openRisk(SanctionsPotentialMatch $match, User $by, ?string $severity = null, ?string $likelihood = null): array
    {
        return DB::transaction(function () use ($match, $by, $severity, $likelihood): array {
            $held = self::held($match);

            if (! $held->isMarked()) {
                return [null, [$held->lifted_at === null ? 'nobody_confirmed_it' : 'mark_already_lifted']];
            }

            if ($held->risk?->isClosed() === false) {
                return [null, ['its_risk_is_open']];
            }

            $risk = $this->openRiskOf($held);

            if ($risk === null && ($unsaid = self::unsaid($severity, $likelihood)) !== []) {
                return [null, $unsaid];
            }

            $this->leadTo($held, $risk ?? $this->recordRisk($held, $by, (string) $severity, (string) $likelihood), $by);

            return [$held, []];
        });
    }

    /**
     * Take the mark off a party, with why. The decision that put it there stays as it was made, and so
     * does its risk, which is closed where risks are.
     *
     * @return array{0: SanctionsPotentialMatch|null, 1: list<string>}
     */
    public function lift(SanctionsPotentialMatch $match, string $reason, User $by): array
    {
        return DB::transaction(function () use ($match, $reason, $by): array {
            $held = self::held($match);

            if (! $held->isMarked()) {
                return [null, [$held->lifted_at === null ? 'nobody_confirmed_it' : 'mark_already_lifted']];
            }

            // The same entry of the same list can have been confirmed each time it was compared.
            $same = $this->ofTheSameParty($held)->filter(static fn (SanctionsPotentialMatch $one): bool => $one->isMarked()
                && $one->list_entry_reference === $held->list_entry_reference
                && $one->run?->listVersion?->list_key === $held->run?->listVersion?->list_key);

            foreach ($same as $one) {
                $one->forceFill(['lifted_at' => now(), 'lifted_by' => $by->id, 'lift_reason' => $reason])->save();
            }

            $this->audit->log(self::LIFTED, $held, [], [
                'legal_entity_id' => (int) $held->legal_entity_id,
                'run_id' => (int) $held->sanctions_screening_run_id,
                'decisions' => $same->count(),
            ], $by);

            return [$held->refresh(), []];
        });
    }

    /** The risk of this party that is still open, whichever list or fact it came from. */
    public function openRiskOf(SanctionsPotentialMatch $match): ?LegalRisk
    {
        return $this->ofTheSameParty($match)
            ->map(static fn (SanctionsPotentialMatch $one): ?LegalRisk => $one->risk)
            ->first(static fn (?LegalRisk $risk): bool => $risk !== null && ! $risk->isClosed());
    }

    /** @return Collection<int, SanctionsPotentialMatch> */
    private function ofTheSameParty(SanctionsPotentialMatch $match): Collection
    {
        $party = ListedParties::partyOf($match);

        return SanctionsPotentialMatch::query()
            ->where('legal_entity_id', $match->legal_entity_id)
            ->where('adjudication', SanctionsVocabulary::CONFIRMED)
            ->with(['run.listVersion', 'risk'])
            ->orderBy('id')
            ->get()
            ->filter(static fn (SanctionsPotentialMatch $one): bool => ListedParties::partyOf($one) === $party);
    }

    /** Two people looking at one likeness are answered one after the other, each on what it then says. */
    private static function held(SanctionsPotentialMatch $match): SanctionsPotentialMatch
    {
        return SanctionsPotentialMatch::query()->whereKey($match->getKey())->lockForUpdate()->with(['run.listVersion', 'risk'])->firstOrFail();
    }

    /** @return list<string> */
    private static function unsaid(?string $severity, ?string $likelihood): array
    {
        return [
            ...($severity === null ? ['required:severity'] : []),
            ...($likelihood === null ? ['required:likelihood'] : []),
        ];
    }

    private function recordRisk(SanctionsPotentialMatch $match, User $by, string $severity, string $likelihood): LegalRisk
    {
        $entity = LegalEntity::query()->findOrFail($match->legal_entity_id);
        $list = $match->run?->listVersion;
        $zone = (new EntityClock)->zoneOf($entity)['zone'];

        $say = static fn (string $what, string $language): string => (string) __('legal_sanctions.risk.'.$what, [
            // A title is short, and a name can be as long as one.
            'name' => Figures::name(Str::limit((string) $match->run?->subject_label, $what === 'title' ? 150 : 255)),
            'who' => Figures::name($by->name),
            'on' => PeriodName::day((string) $match->decided_at?->setTimezone($zone)->toDateString(), $language),
            'listed' => Figures::name($match->list_entry_label),
            'reference' => Figures::name($match->list_entry_reference),
            'list' => Figures::name((string) ($language === 'ar' ? $list?->publisher_ar ?? $list?->publisher : $list?->publisher)),
            'dated' => $list?->published_at === null
                ? (string) __('legal_sanctions.risk.undated', [], $language)
                : PeriodName::day($list->published_at->toDateString(), $language),
        ], $language);

        [$risk, $problems] = $this->risks->record([
            'legal_entity_id' => (int) $entity->id,
            'title' => $say('title', 'en'),
            'title_ar' => $say('title', 'ar'),
            'description' => $say('description', 'en'),
            'description_ar' => $say('description', 'ar'),
            'severity' => $severity,
            'likelihood' => $likelihood,
            'provenance' => 'asserted',
            'detected_on' => (new EntityClock)->today($entity)->toDateString(),
        ], $by);

        // Everything it is made of was checked before, so a refusal here is a fault and takes the decision back.
        return $risk ?? throw new LogicException('A confirmed party led to no risk: '.implode(', ', $problems));
    }

    private function leadTo(SanctionsPotentialMatch $match, LegalRisk $risk, User $by): void
    {
        $match->forceFill(['legal_risk_id' => $risk->id])->save();
        $match->setRelation('risk', $risk);
        $list = $match->run?->listVersion;

        $this->risks->attachEvidence($risk, [
            'kind' => LegalRiskEvidence::EXTERNAL_REFERENCE,
            'reference' => Str::limit(implode(', ', array_filter([$list?->publisher, $list?->published_at?->toDateString(), $match->list_entry_reference])), 250),
            'provenance' => 'asserted',
            // Why it is the same party, in the words of whoever said so.
            'description' => $match->decision_reason,
            'content_digest' => $list?->content_digest,
        ], $by);
    }
}
