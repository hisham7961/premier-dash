<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Outward\OutwardAct;
use App\Domain\Legal\Outward\OutwardCaller;
use App\Domain\Legal\Outward\OutwardDoor;
use App\Domain\Legal\PublicUrl;
use App\Models\Approval;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingEndpoint;
use App\Models\LegalFilingSubmission;
use App\Models\LegalOutwardAttempt;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Throwable;

/**
 * What a filing brings to the door before it could leave this platform, and everything that is missing.
 *
 * The door is shut as shipped. For a filing, opening it takes a setting on the server, a permission,
 * an address that was confirmed to be the authority's own and allowed, a connection to it, a filing
 * approved on the document it has now, and an approval of this one act. Everything missing is named,
 * each time somebody tries is written down, and nothing is handed over while anything is missing.
 */
final class SubmissionGate
{
    public const FAILED = 'legal.filing_sending_failed';

    /** How an attempt to send names what it was about. */
    private const ABOUT = 'filing';

    public function __construct(
        private readonly FilingConnectors $connectors,
        private readonly FilingSubmissions $submissions,
        private readonly ApprovalGate $approvals,
        private readonly OutwardDoor $door,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** @return list<string> everything that is missing, in the order somebody would put it right */
    public function unmet(LegalFiling $filing, User $by): array
    {
        return array_values(array_filter([
            ...$this->unmetByTheConnection(self::endpointFor($filing), $by),
            ...self::whyNotTheAuthoritysOwn($filing),
            ...$this->submissions->whyNotFinal($filing),
            ...self::whyNotAgain($filing),
            $this->approvalOf($filing) === null ? 'sending_not_approved' : null,
        ]));
    }

    /**
     * Ask for the approval of handing this document over, once.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestApproval(LegalFiling $filing, User $by): array
    {
        $problems = [
            ...$this->unmetByTheConnection(self::endpointFor($filing), $by),
            ...self::whyNotTheAuthoritysOwn($filing),
            ...$this->submissions->whyNotFinal($filing),
            ...self::whyNotAgain($filing),
        ];

        if ($problems !== []) {
            return [null, $problems];
        }

        $endpoint = self::endpointFor($filing);
        $document = FilingApproval::documentOf($filing);
        $payload = self::payload($filing, $document, $endpoint);

        // One that was asked for another document, or before the address changed, is asked again.
        Approval::query()
            ->forOperation(ApprovalOperation::FILING_SUBMIT_EXTERNAL)
            ->forSubject(LegalFiling::class, (int) $filing->id)
            ->pending()
            ->where('payload_digest', '<>', ApprovalDigest::of($payload))
            ->get()
            ->each(fn (Approval $stale) => $this->approvals->supersede((int) $stale->id, $by, 'asked_again'));

        return $this->approvals->request(
            operation: ApprovalOperation::FILING_SUBMIT_EXTERNAL,
            by: $by,
            payload: $payload,
            companyId: $filing->book()->companyId,
            legalEntityId: $filing->book()->entityId,
            subjectType: LegalFiling::class,
            subjectId: (int) $filing->id,
            subjectVersion: $document->content_sha256,
            recipient: PublicUrl::hostOf((string) $endpoint->url),
            idempotencyKey: 'filing-send:'.$filing->id.':'.$document->id,
        );
    }

    /**
     * Somebody is trying to hand it over. Where anything is missing they are turned away, with every
     * reason, and it is written down that they tried.
     *
     * @return list<string> nothing, where nothing is missing
     */
    public function turnAway(LegalFiling $filing, User $by): array
    {
        $unmet = $this->unmet($filing, $by);

        if ($unmet !== []) {
            $this->door->refuse(self::actOf($filing), OutwardCaller::person($by), $unmet, $this->approvalOf($filing)?->id);
        }

        return $unmet;
    }

    /**
     * Hand the document over, if nothing is missing.
     *
     * The approval is spent before the document leaves, so two people pressing at once send one.
     *
     * @return array{0: ?LegalFilingSubmission, 1: list<string>}
     */
    public function send(LegalFiling $filing, User $by): array
    {
        $unmet = $this->turnAway($filing, $by);
        $endpoint = self::endpointFor($filing);
        $document = FilingApproval::documentOf($filing);

        if ($unmet !== [] || $endpoint === null || $document === null) {
            return [null, $unmet];
        }

        $answer = $this->door->attempt(
            self::actOf($filing),
            OutwardCaller::person($by),
            new FilingCarrier($this->connectors, $endpoint, $document),
            $this->approvalOf($filing)?->id,
        );

        if ($answer->reasons === ['no_answer']) {
            // Nobody knows whether it arrived, and the filing is not said to have been submitted.
            $this->audit->log(self::FAILED, $filing, ['document_id' => (int) $document->id], actor: $by, companyId: $filing->book()->companyId);
        }

        if (! $answer->wentOut() || $answer->answered === null) {
            return [null, array_values(array_unique(array_map(
                static fn (string $reason): string => str_starts_with($reason, 'approval_') ? 'sending_not_approved' : $reason,
                $answer->reasons,
            )))];
        }

        return [$this->submissions->recordSent($filing, $document, (string) $endpoint->connector, $answer->answered, $by), []];
    }

    /**
     * Ask the authority's system what became of a filing it was handed.
     *
     * What it answers is written down as it came. Nothing about the filing is decided here.
     *
     * @param  ?User  $by  nobody where this platform asks by itself. That this very document goes there was
     *                     approved, and the address was confirmed and allowed, each by a person. Asking
     *                     changes nothing on the other side.
     * @return array{0: bool, 1: list<string>} whether it has decided
     */
    public function ask(LegalFilingSubmission $submission, ?User $by): array
    {
        $unmet = $this->whyNotAsked($submission, $by);
        $endpoint = self::endpointOf($submission);

        if ($unmet !== [] || $endpoint === null) {
            return [false, $unmet];
        }

        try {
            $answer = $this->connectors->get((string) $endpoint->connector)->outcomeOf($endpoint, (string) $submission->submission_reference);
        } catch (Throwable $e) {
            $this->submissions->recordSilence($submission, $e::class, $by);

            return [false, ['asked_and_not_answered']];
        }

        $problems = $this->submissions->recordHeard($submission, $answer, $by);

        return [$answer !== null && $problems === [], $problems];
    }

    /** The same by this platform itself, once its turn has come and where nobody else has taken it. */
    public function askInTurn(LegalFilingSubmission $submission): void
    {
        if ($this->whyNotAsked($submission) === [] && $this->submissions->takeTurn($submission)) {
            $this->ask($submission, null);
        }
    }

    /**
     * What stands in the way of asking about it: for one person, or for anybody at all.
     *
     * @return list<string>
     */
    public function whyNotAsked(LegalFilingSubmission $submission, ?User $by = null): array
    {
        return match (true) {
            $submission->outcome !== null => ['outcome_already_recorded'],
            ! $submission->wasSentFromHere() => ['not_sent_from_here'],
            default => [
                ...$this->unmetByTheConnection(self::endpointOf($submission), $by),
                ...($submission->submission_reference === null ? ['no_reference_to_ask_about'] : []),
            ],
        };
    }

    public static function isOpen(): bool
    {
        return config('premier.legal.external_submission') === true;
    }

    public static function endpointFor(LegalFiling $filing): ?LegalFilingEndpoint
    {
        return LegalFilingEndpoint::query()
            ->where('authority_id', '=', $filing->authority_id)
            ->where('environment', '=', LegalFilingEndpoint::LIVE)
            ->orderByRaw('verified_at is null')
            ->orderBy('id')
            ->first();
    }

    /**
     * Where one was sent. Another address of the same authority knows nothing of it.
     */
    private static function endpointOf(LegalFilingSubmission $submission): ?LegalFilingEndpoint
    {
        return LegalFilingEndpoint::query()
            ->where('authority_id', '=', $submission->filing?->authority_id)
            ->where('environment', '=', LegalFilingEndpoint::LIVE)
            ->where('connector', '=', $submission->connector)
            ->first();
    }

    /** @return list<string> */
    private function unmetByTheConnection(?LegalFilingEndpoint $endpoint, ?User $by): array
    {
        return array_values(array_filter([
            self::isOpen() ? null : 'sending_is_off',
            // The return is a matter of tax, and nothing leaves this centre without the permission for that.
            $by === null || $by->firstMissing([Permissions::TAX_APPROVE_RETURNS, Permissions::LEGAL_APPROVE_ACTIONS]) === null ? null : 'not_permitted',
            $endpoint === null ? 'no_endpoint' : null,
            $endpoint !== null && ! $endpoint->isVerified() ? 'endpoint_not_verified' : null,
            $endpoint !== null && ! $endpoint->hostIsApproved() ? 'host_not_approved' : null,
            $endpoint !== null && ! FilingEndpoints::isPublic((string) $endpoint->url) ? 'address_not_public' : null,
            $endpoint === null || ! $this->connectors->has((string) $endpoint->connector) ? 'no_connector' : null,
        ]));
    }

    /**
     * It went out once and nobody has said yet whether it arrived. The task to find out is what settles
     * that; an attempt whose task is still to come is open as well.
     *
     * @return list<string>
     */
    private static function whyNotAgain(LegalFiling $filing): array
    {
        $open = self::unanswered($filing)->contains(static fn (LegalOutwardAttempt $attempt): bool => ! Task::query()
            ->withoutGlobalScope(TaskScope::class)
            ->forSubject($attempt)
            ->where('kind', Task::OUTWARD_ANSWER)
            ->whereIn('state', Task::SETTLED)
            ->exists());

        return $open ? ['earlier_sending_unanswered'] : [];
    }

    /** @return Collection<int, LegalOutwardAttempt> the times it was given out and no answer came, the latest first */
    private static function unanswered(LegalFiling $filing): Collection
    {
        return LegalOutwardAttempt::query()
            ->where('legal_entity_id', $filing->legal_entity_id)
            ->where('subject_kind', self::ABOUT)
            ->where('subject_id', $filing->id)
            ->where('state', LegalOutwardAttempt::UNKNOWN)
            ->orderByDesc('id')
            ->get();
    }

    /** Nothing written on what was invented for trying the software goes to an authority. @return list<string> */
    private static function whyNotTheAuthoritysOwn(LegalFiling $filing): array
    {
        $document = FilingApproval::documentOf($filing);
        $invented = $filing->form?->isInvented() === true || $document?->taxonomy?->isInvented() === true || $document?->layout?->isInvented() === true;

        return $invented ? ['invented_is_not_sent'] : [];
    }

    private function approvalOf(LegalFiling $filing): ?Approval
    {
        $document = FilingApproval::documentOf($filing);
        $approval = $this->approvals->standingFor(ApprovalOperation::FILING_SUBMIT_EXTERNAL, LegalFiling::class, (int) $filing->id);

        return $approval !== null && $approval->subject_version === $document?->content_sha256 ? $approval : null;
    }

    /** The act as the door is asked about it. Without a document or an address there is nothing yet to approve. */
    private static function actOf(LegalFiling $filing): OutwardAct
    {
        $endpoint = self::endpointFor($filing);
        $document = FilingApproval::documentOf($filing);

        return new OutwardAct(
            operation: AutonomyCatalogue::SUBMIT_A_FILING,
            legalEntityId: (int) $filing->legal_entity_id,
            companyId: $filing->book()->companyId,
            subjectKind: self::ABOUT,
            subjectType: LegalFiling::class,
            subjectId: (int) $filing->id,
            subjectVersion: $document?->content_sha256,
            payload: $endpoint === null || $document === null ? null : self::payload($filing, $document, $endpoint),
            destination: $endpoint === null ? null : PublicUrl::hostOf((string) $endpoint->url),
        );
    }

    /** @return array<string, mixed> */
    private static function payload(LegalFiling $filing, LegalFilingArtifact $document, LegalFilingEndpoint $endpoint): array
    {
        $before = self::unanswered($filing)->first();

        return [
            ...FilingRegister::payloadFor($filing, $document),
            // Whoever says yes to a second sending is told of the first.
            ...($before === null ? [] : ['sent_without_an_answer_on' => $before->attempted_at->toDateString()]),
            'connector' => (string) $endpoint->connector,
            'address' => (string) $endpoint->url,
            'environment' => (string) $endpoint->environment,
        ];
    }
}
