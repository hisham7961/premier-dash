<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Acts;

use App\Domain\Legal\Modules\Records\RecordDecision;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\BooksAuditFinding;
use App\Models\ComplianceRecord;
use App\Models\LegalAdviceRequest;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Which acts outside this platform an entity's own records call for, and whether they still do.
 *
 * Every one rests on a record that exists: a duty with a day, a letter nobody answered, a contract in
 * draft, a registration that ran out, papers an adviser is waiting for, a mistake an audit found.
 */
final class ActsWanted
{
    public const DUTY = 'legal_obligation';

    public const LETTER = 'letter';

    public const CONTRACT = 'compliance_record';

    public const REGISTRATION = 'registration';

    public const ADVICE = 'advice_request';

    public const FINDING = 'books_finding';

    /** @var array<string, class-string<Model>> */
    private const RECORDS = [
        self::DUTY => LegalObligation::class,
        self::LETTER => LegalCorrespondence::class,
        self::CONTRACT => ComplianceRecord::class,
        self::REGISTRATION => LegalEntityRegistration::class,
        self::ADVICE => LegalAdviceRequest::class,
        self::FINDING => BooksAuditFinding::class,
    ];

    /** Duties somebody still has to do something about. */
    public const UNFINISHED = [LegalObligation::DRAFT, LegalObligation::ASSIGNED, LegalObligation::IN_PROGRESS, LegalObligation::REJECTED];

    /** A contract nobody has approved yet, and nobody has turned down. */
    private const STILL_A_DRAFT = [RecordVocabulary::DECISION_NONE, RecordVocabulary::DECISION_PENDING];

    /**
     * @param  list<int>  $books  the companies whose books the reader holds
     * @param  array<int, string>  $owed  duties with tax still to pay, and whether the sum is on record or worked out
     * @return list<WantedAct> what is late or falls due first before the rest
     */
    public function of(LegalEntity $entity, CarbonImmutable $today, string $until, array $books, array $owed): array
    {
        $wanted = [
            ...$this->duties($entity, $until, $owed),
            ...$this->letters($entity, $until),
            ...$this->registrations($entity, $today, $until),
            ...$this->adviceAskedFor($entity),
            ...$this->contracts($entity, $today, $until),
            ...$this->mistakes($books),
        ];

        usort($wanted, static fn (WantedAct $a, WantedAct $b): int => ($a->dueOn ?? '9999-12-31') <=> ($b->dueOn ?? '9999-12-31'));

        return $wanted;
    }

    /** The record a request is about, as the person asking may reach it now. */
    public static function record(string $kind, int $id): ?Model
    {
        $class = self::RECORDS[$kind] ?? null;

        return $class === null ? null : $class::query()->find($id);
    }

    /** Whether the record still calls for it. A duty that was met since, or a letter that was answered, does not. */
    public static function stillWanted(Model $record): bool
    {
        return match (true) {
            $record instanceof LegalObligation => $record->applicability === 'yes' && in_array($record->lifecycle_state, self::UNFINISHED, true),
            $record instanceof LegalCorrespondence => LegalCorrespondence::query()->whereKey($record->id)->unanswered()->exists(),
            $record instanceof ComplianceRecord => in_array($record->status, RecordVocabulary::LIVE, true) && self::isADraft($record),
            $record instanceof LegalEntityRegistration => $record->effective_to !== null,
            $record instanceof LegalAdviceRequest => $record->isOpen(),
            $record instanceof BooksAuditFinding => $record->isOpen(),
            default => false,
        };
    }

    private static function isADraft(ComplianceRecord $contract): bool
    {
        return in_array(RecordDecision::of($contract)->state, self::STILL_A_DRAFT, true);
    }

    /** What must not have moved between the asking and the deciding. */
    public static function standsAt(Model $record): string
    {
        return substr(hash('sha256', (string) json_encode(match (true) {
            $record instanceof LegalObligation => [$record->determined_rule_version_id, $record->due_on?->toDateString(), $record->period_key],
            $record instanceof LegalCorrespondence => [$record->response_due_at?->toIso8601String(), $record->response_due_state],
            $record instanceof ComplianceRecord => [$record->legal_document_id, (int) $record->version],
            $record instanceof LegalEntityRegistration => [$record->status, $record->effective_to?->toDateString()],
            $record instanceof LegalAdviceRequest => [$record->needed_on?->toDateString()],
            $record instanceof BooksAuditFinding => [$record->check_key, $record->amount],
            default => [],
        })), 0, 16);
    }

    /**
     * @param  array<int, string>  $owed
     * @return list<WantedAct>
     */
    private function duties(LegalEntity $entity, string $until, array $owed): array
    {
        $wanted = [];
        $duties = LegalObligation::query()->with('determinedByVersion.rule')
            ->where('legal_entity_id', $entity->id)
            ->where('applicability', 'yes')
            ->whereIn('lifecycle_state', self::UNFINISHED)
            ->exceptUntold()
            ->whereDate('due_on', '<=', $until)
            ->orderBy('due_on')->orderBy('id')
            ->get();

        foreach ($duties as $duty) {
            if ($duty->determinedByVersion?->rule?->kind === RuleOutcome::FILING_REQUIREMENT) {
                $wanted[] = $this->about($duty, AutonomyCatalogue::SUBMIT_A_FILING);
            }

            if (isset($owed[(int) $duty->id])) {
                $wanted[] = $this->about($duty, AutonomyCatalogue::PAY, $owed[(int) $duty->id]);
            }
        }

        return $wanted;
    }

    private function about(LegalObligation $duty, string $act, ?string $amountIs = null): WantedAct
    {
        return new WantedAct(
            act: $act, kind: self::DUTY, about: $duty, standsAt: self::standsAt($duty),
            legalEntityId: (int) $duty->legal_entity_id, jurisdictionId: $duty->jurisdiction_id === null ? null : (int) $duty->jurisdiction_id,
            obligationId: (int) $duty->id, ruleVersionId: $duty->determined_rule_version_id === null ? null : (int) $duty->determined_rule_version_id,
            period: (string) $duty->period_key, dueOn: $duty->due_on?->toDateString(), amountIs: $amountIs,
        );
    }

    /**
     * Letters to the entity whose confirmed day to answer is near or gone, as far as whoever the review is for
     * could open them: the request is put in their name.
     *
     * @return list<WantedAct>
     */
    private function letters(LegalEntity $entity, string $until): array
    {
        return LegalCorrespondence::query()->openToWhoeverAsks()
            ->where('legal_entity_id', $entity->id)
            ->unanswered()->dueBetween('0001-01-01', $until)
            ->orderBy('response_due_at')->get()
            ->map(static fn (LegalCorrespondence $letter): WantedAct => new WantedAct(
                act: AutonomyCatalogue::SEND_A_LETTER, kind: self::LETTER, about: $letter, standsAt: self::standsAt($letter),
                legalEntityId: (int) $entity->id, dueOn: $letter->responseDueOn(),
            ))->all();
    }

    /** @return list<WantedAct> */
    private function registrations(LegalEntity $entity, CarbonImmutable $today, string $until): array
    {
        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('status', ['active', 'expired'])
            ->whereDate('effective_to', '>=', $today->subYear())
            ->whereDate('effective_to', '<=', $until)
            ->orderBy('effective_to')->get()
            // One that somebody renewed since has another row of the same kind that runs on.
            ->reject(static fn (LegalEntityRegistration $ended): bool => LegalEntityRegistration::query()
                ->where('legal_entity_id', $entity->id)->where('kind', $ended->kind)
                ->where('jurisdiction_id', $ended->jurisdiction_id)->whereKeyNot($ended->id)
                ->where('status', 'active')
                ->where(static fn ($runs) => $runs->whereNull('effective_to')->orWhereDate('effective_to', '>', $ended->effective_to))
                ->exists())
            ->map(static fn (LegalEntityRegistration $ended): WantedAct => new WantedAct(
                act: AutonomyCatalogue::ACT_FOR_THE_COMPANY, kind: self::REGISTRATION, about: $ended, standsAt: self::standsAt($ended),
                legalEntityId: (int) $entity->id, jurisdictionId: $ended->jurisdiction_id === null ? null : (int) $ended->jurisdiction_id,
                dueOn: $ended->effective_to->toDateString(),
            ))->values()->all();
    }

    /** @return list<WantedAct> papers an outside adviser is waiting for */
    private function adviceAskedFor(LegalEntity $entity): array
    {
        return LegalAdviceRequest::query()
            ->where('legal_entity_id', $entity->id)
            ->where('kind', LegalAdviceRequest::MISSING_DATA)->where('state', LegalAdviceRequest::OPEN)
            ->orderBy('needed_on')->get()
            ->map(static fn (LegalAdviceRequest $asked): WantedAct => new WantedAct(
                act: AutonomyCatalogue::SHARE_A_DOCUMENT, kind: self::ADVICE, about: $asked, standsAt: self::standsAt($asked),
                legalEntityId: (int) $entity->id, dueOn: $asked->needed_on?->toDateString(),
            ))->all();
    }

    /**
     * Contracts that are written, are to start in these days, and that nobody has approved. One that was
     * put on file long after it was signed starts in the past and is not among them.
     *
     * @return list<WantedAct>
     */
    private function contracts(LegalEntity $entity, CarbonImmutable $today, string $until): array
    {
        return ComplianceRecord::query()->with(['approval', 'amounts', 'links'])
            ->where('legal_entity_id', $entity->id)
            ->live()->ofKind('contract')->whereNotNull('legal_document_id')
            ->whereDate('starts_on', '>=', $today)->whereDate('starts_on', '<=', $until)
            ->orderBy('starts_on')->orderBy('id')->get()
            ->filter(self::isADraft(...))->values()
            ->map(static fn (ComplianceRecord $contract): WantedAct => new WantedAct(
                act: AutonomyCatalogue::SIGN_A_CONTRACT, kind: self::CONTRACT, about: $contract, standsAt: self::standsAt($contract),
                legalEntityId: (int) $entity->id, dueOn: $contract->starts_on?->toDateString(),
            ))->all();
    }

    /**
     * Mistakes the audits found in the books. Each belongs to one company, so whoever does not hold that
     * company never hears of it, whatever entity they hold.
     *
     * @param  list<int>  $books
     * @return list<WantedAct>
     */
    private function mistakes(array $books): array
    {
        return BooksAuditFinding::query()->whereIn('company_id', $books)->stillOpen()->worstFirst()->limit(10)->get()
            ->map(static fn (BooksAuditFinding $finding): WantedAct => new WantedAct(
                act: AutonomyCatalogue::CHANGE_THE_BOOKS, kind: self::FINDING, about: $finding, standsAt: self::standsAt($finding),
                legalEntityId: null, companyId: (int) $finding->company_id,
            ))->all();
    }
}
