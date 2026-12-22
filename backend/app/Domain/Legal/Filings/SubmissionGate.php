<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\PublicUrl;
use App\Models\Approval;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingEndpoint;
use App\Models\LegalFilingSubmission;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The one door through which a filing could leave this platform, and everything that keeps it shut.
 *
 * It is shut as shipped. Opening it takes a setting on the server, a permission, an address that
 * was confirmed to be the authority's own and allowed, a connection to it, a filing approved on the
 * document it has now, and an approval of this one act. Everything missing is named, and nothing is
 * attempted while anything is.
 */
final class SubmissionGate
{
    public const FAILED = 'legal.filing_sending_failed';

    public function __construct(
        private readonly FilingConnectors $connectors,
        private readonly FilingSubmissions $submissions,
        private readonly ApprovalGate $approvals,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** @return list<string> everything that is missing, in the order somebody would put it right */
    public function unmet(LegalFiling $filing, User $by): array
    {
        return array_values(array_filter([
            ...$this->unmetByTheConnection($filing, $by),
            ...$this->submissions->whyNotFinal($filing),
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
        $problems = [...$this->unmetByTheConnection($filing, $by), ...$this->submissions->whyNotFinal($filing)];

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
            companyId: (int) $filing->company_id,
            subjectType: LegalFiling::class,
            subjectId: (int) $filing->id,
            subjectVersion: $document->content_sha256,
            recipient: PublicUrl::hostOf((string) $endpoint->url),
            idempotencyKey: 'filing-send:'.$filing->id.':'.$document->id,
        );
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
        $unmet = $this->unmet($filing, $by);

        if ($unmet !== []) {
            return [null, $unmet];
        }

        $endpoint = self::endpointFor($filing);
        $document = FilingApproval::documentOf($filing);
        $payload = self::payload($filing, $document, $endpoint);
        $bytes = (string) Storage::disk((string) config('premier.exports.disk', 'local'))->get((string) $document->export?->file_path);

        // Of the bytes in hand, and not of the ones that were looked at a moment ago.
        if (hash('sha256', $bytes) !== $document->content_sha256) {
            return [null, ['file_not_as_approved']];
        }

        [$spent, $problems] = $this->approvals->consume((int) $this->approvalOf($filing)?->id, $by, $payload, 'filing:'.$filing->id);

        if ($spent === null) {
            return [null, $problems];
        }

        try {
            $answered = $this->connectors->get((string) $endpoint->connector)->send($endpoint, new FilingEnvelope(
                bytes: $bytes,
                format: (string) $document->format,
                sha256: (string) $document->content_sha256,
                about: $payload,
                idempotencyKey: hash('sha256', $filing->id.':'.$document->content_sha256),
            ));
        } catch (Throwable $e) {
            // Nobody knows whether it arrived, and the filing is not said to have been submitted.
            $this->audit->log(self::FAILED, $filing, [
                'document_id' => (int) $document->id, 'error_class' => $e::class,
            ], actor: $by, companyId: (int) $filing->company_id);

            return [null, ['no_answer']];
        }

        return [$this->submissions->recordSent($filing, $document, (string) $endpoint->connector, $answered, $by), []];
    }

    /**
     * Ask the authority's system what became of a filing it was handed.
     *
     * @return array{0: bool, 1: list<string>} whether it has decided
     */
    public function ask(LegalFilingSubmission $submission, User $by): array
    {
        /** @var LegalFiling $filing */
        $filing = $submission->filing;
        $unmet = [
            ...$this->unmetByTheConnection($filing, $by),
            ...($submission->channel === LegalFilingSubmission::CONNECTOR && $submission->submission_reference !== null ? [] : ['no_reference_to_ask_about']),
        ];

        if ($unmet !== []) {
            return [false, $unmet];
        }

        $endpoint = self::endpointFor($filing);

        try {
            $answer = $this->connectors->get((string) $endpoint->connector)->outcomeOf($endpoint, (string) $submission->submission_reference);
        } catch (Throwable) {
            return [false, ['no_answer']];
        }

        if ($answer === null) {
            return [false, []];
        }

        $problems = $this->submissions->recordHeard($submission, $answer, $by);

        return [$problems === [], $problems];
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

    /** @return list<string> */
    private function unmetByTheConnection(LegalFiling $filing, User $by): array
    {
        $endpoint = self::endpointFor($filing);

        return array_values(array_filter([
            self::isOpen() ? null : 'sending_is_off',
            $by->hasPermission(Permissions::LEGAL_APPROVE_ACTIONS) ? null : 'not_permitted',
            $endpoint === null ? 'no_endpoint' : null,
            $endpoint !== null && ! $endpoint->isVerified() ? 'endpoint_not_verified' : null,
            $endpoint !== null && ! $endpoint->hostIsApproved() ? 'host_not_approved' : null,
            $endpoint !== null && ! FilingEndpoints::isPublic((string) $endpoint->url) ? 'address_not_public' : null,
            $endpoint === null || ! $this->connectors->has((string) $endpoint->connector) ? 'no_connector' : null,
        ]));
    }

    private function approvalOf(LegalFiling $filing): ?Approval
    {
        $document = FilingApproval::documentOf($filing);
        $approval = $this->approvals->standingFor(ApprovalOperation::FILING_SUBMIT_EXTERNAL, LegalFiling::class, (int) $filing->id);

        return $approval !== null && $approval->subject_version === $document?->content_sha256 ? $approval : null;
    }

    /** @return array<string, mixed> */
    private static function payload(LegalFiling $filing, LegalFilingArtifact $document, LegalFilingEndpoint $endpoint): array
    {
        return [
            ...FilingRegister::payloadFor($filing, $document),
            'connector' => (string) $endpoint->connector,
            'address' => (string) $endpoint->url,
            'environment' => (string) $endpoint->environment,
        ];
    }
}
