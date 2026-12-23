<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Modules\Due\DueNotices;
use App\Domain\Legal\Monitoring\Watch\WatchedCompanies;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\LegalNotices;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Company;
use App\Models\LegalEntity;

/**
 * Everything the compliance centre has to tell anybody, handed to the one place that tells people.
 *
 * It decides what is worth saying and in what words. Who hears it, through which channel, in which
 * hours and how often is settled where every other notice is. The notices are worked out one entity
 * at a time, each held to that entity and the companies still read for it, so that what is said of one
 * cannot have come out of another.
 */
final class CentreNotices implements LegalNotices
{
    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
        private readonly DatedNotices $dated,
        private readonly DueNotices $registers,
        private readonly FoundNotices $found,
        private readonly WaitingNotices $waiting,
        private readonly OfficerNotices $officer,
        private readonly AdviserNotices $advisers,
        private readonly GivenNotices $given,
        private readonly ProductCaseNotices $products,
        private readonly SanctionsNotices $sanctions,
        private readonly FilingAnswerNotices $answers,
        private readonly CentrePartsAtRest $resting,
    ) {}

    public function candidates(string $type, DetectionWindow $window): iterable
    {
        if ($type === NotificationTypes::LEGAL_SOURCE_UNREACHABLE) {
            yield from $this->waiting->sources();

            return;
        }

        if ($type === NotificationTypes::DECISION_WAITING) {
            // Of companies and of groups of them, and of no legal entity. A group is looked at with every
            // company there is, because one of its companies can be out of use.
            $companyIds = self::companiesInUse();

            yield from $this->companies->runOver($companyIds, fn (): array => $this->waiting->onTheirPages($companyIds));
            yield from $this->companies->runOver(
                Company::query()->orderBy('id')->pluck('id')->map(intval(...))->all(),
                fn (): array => $this->waiting->ofGroups(),
            );

            return;
        }

        if (in_array($type, [NotificationTypes::LEGAL_APPROVAL_PENDING, NotificationTypes::LEGAL_WORK_GIVEN], true)) {
            // A rule or a source belongs to no entity and is decided once for all of them, and a
            // company can have something to decide or to do before any entity is linked to it.
            $companyIds = self::companiesInUse();
            $given = $type === NotificationTypes::LEGAL_WORK_GIVEN;

            yield from $given ? $this->given->ofTheLaw() : $this->waiting->decisions(null);
            yield from $this->companies->runOver($companyIds, fn (): array => $given
                ? $this->given->ofCompanies($companyIds)
                : $this->waiting->decisionsOf($companyIds));
        }

        foreach ($this->enumerate() as $entity) {
            yield from $this->heldTo($entity, fn (): array => $this->of($entity, $type, $window));
        }
    }

    public function stillStands(string $type, ?int $legalEntityId, array $data): bool
    {
        // Work about a company's books or about public law belongs to no entity. It was given to one person.
        if ($legalEntityId === null && isset($data['given'])) {
            return $this->given->stands($data);
        }

        // Written before notices said what they were about, or by somebody else's detector.
        $ofTheOfficer = isset($data['officer_run_id']) || isset($data['outward_attempt_id']);
        // The day of a permit, a visa, a contract or a step, told from the registers and not the calendar.
        $ofARegister = isset($data['subject'], $data['subject_id'], $data['due_on']);

        if ($legalEntityId === null || (! $ofTheOfficer && ! $ofARegister && ! isset($data['kind']) && ! isset($data['run_id']) && ! isset($data['given']) && ! isset($data['product_case']) && ! isset($data['sanctions_match']))) {
            return false;
        }

        if ($this->resting->silences($type, $legalEntityId, null)) {
            return false;
        }

        return $this->entities->runOnly($legalEntityId, function () use ($legalEntityId, $data, $ofTheOfficer, $ofARegister): bool {
            if ($ofTheOfficer) {
                return $this->officer->stands($data);
            }

            $entity = LegalEntity::query()->find($legalEntityId);

            return $entity instanceof LegalEntity && $this->heldTo($entity, fn (): bool => match (true) {
                isset($data['given']) => $this->given->stands($data),
                isset($data['product_case']) => $this->products->stands($data),
                isset($data['sanctions_match']) => $this->sanctions->stands($entity, $data),
                $ofARegister => $this->registers->stands($entity, $data),
                isset($data['kind']) => $this->dated->stands($entity, $data),
                default => $this->found->stands($data),
            });
        });
    }

    /** @return list<int> */
    private static function companiesInUse(): array
    {
        return Company::query()->where('is_active', true)->orderBy('id')->pluck('id')->map(intval(...))->all();
    }

    /** @return list<Candidate> */
    private function of(LegalEntity $entity, string $type, DetectionWindow $window): array
    {
        return match ($type) {
            NotificationTypes::LEGAL_APPROVAL_PENDING => $this->waiting->decisions($entity),
            NotificationTypes::LEGAL_MONITORING => $this->found->of($entity, $type, $window),
            NotificationTypes::LEGAL_OFFICER => $this->officer->of($entity, $window),
            NotificationTypes::LEGAL_ADVISER_REQUEST => $this->advisers->of($entity, $window),
            NotificationTypes::LEGAL_WORK_GIVEN => $this->given->of($entity),
            NotificationTypes::LEGAL_PRODUCT_CASE => $this->products->of($entity),
            NotificationTypes::LEGAL_SANCTIONS_MATCH => $this->sanctions->of($entity),
            NotificationTypes::LEGAL_FILING_ANSWERED => $this->answers->of($entity),
            // What a text says today, and the day an announced one takes effect.
            NotificationTypes::LEGAL_REGULATION_CHANGED => [...$this->found->of($entity, $type, $window), ...$this->dated->of($entity, $type)],
            default => $this->dated->of($entity, $type),
        };
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function heldTo(LegalEntity $entity, callable $work): mixed
    {
        return $this->entities->runOnly(
            (int) $entity->id,
            fn (): mixed => $this->companies->runOver(WatchedCompanies::of($entity)['read'], $work),
        );
    }

    /** @return list<LegalEntity> */
    private function enumerate(): array
    {
        return $this->entities->runUnscoped(
            static fn (): array => LegalEntity::query()->registered()->live()->with('jurisdiction')->orderBy('id')->get()->all(),
        );
    }
}
