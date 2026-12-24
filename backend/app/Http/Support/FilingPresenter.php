<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Filings\FilingApproval;
use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Legal\Filings\FilingContent;
use App\Domain\Legal\Filings\FilingContents;
use App\Domain\Legal\Filings\FilingFacts;
use App\Domain\Legal\Filings\FilingLine;
use App\Domain\Legal\Filings\FilingReadiness;
use App\Domain\Legal\Filings\FilingSubmissions;
use App\Domain\Legal\Filings\FilingWords;
use App\Domain\Legal\Filings\SubmissionGate;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\PeriodName;
use App\Models\Approval;
use App\Models\LegalDocument;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingSubmission;
use App\Models\LegalFormLayout;
use App\Models\User;
use App\Providers\Legal\FilingDocuments;
use Carbon\CarbonInterface;

/**
 * A filing as one reader may see it.
 *
 * Its standing, its history and what keeps it back are for everybody who may open it. What it says
 * is for those who may read the reports its figures come from, and for anybody else it is said to
 * be withheld.
 */
final class FilingPresenter
{
    /** What a row of the register needs loaded with it. */
    public const RELATIONS = ['legalEntity', 'company', 'jurisdiction', 'authority', 'obligation.rule', 'form', 'amendment', 'creator', 'officerItem'];

    public function __construct(
        private readonly FilingContents $contents,
        private readonly FilingDocuments $documents,
        private readonly FilingReadiness $readiness,
        private readonly ApprovalGate $gate,
        private readonly TaxRegisterView $registers,
        private readonly SubmissionGate $sending,
    ) {}

    /** @return array<string, mixed> */
    public static function summary(LegalFiling $filing): array
    {
        $status = LegalFiling::describe((string) $filing->status);
        $form = $filing->form?->named();
        $duty = $filing->obligation?->called();

        return [
            'id' => (int) $filing->id,
            'version' => (int) $filing->version,
            'status' => (string) $filing->status,
            'status_label' => $status['en'],
            'status_label_ar' => $status['ar'],
            'legal_entity_id' => (int) $filing->legal_entity_id,
            'legal_entity' => $filing->legalEntity?->name,
            'legal_entity_ar' => $filing->legalEntity?->name_ar ?? $filing->legalEntity?->name,
            // None where the books are the entity's own, and then it is named in the company's place.
            'company_id' => $filing->book()->companyId,
            'company' => $filing->whose()->displayName(),
            'company_ar' => $filing->whose()->displayName('ar'),
            'jurisdiction' => $filing->jurisdiction?->code,
            'jurisdiction_name' => $filing->jurisdiction?->name,
            'jurisdiction_name_ar' => $filing->jurisdiction?->name_ar ?? $filing->jurisdiction?->name,
            'authority_id' => (int) $filing->authority_id,
            'authority' => $filing->authority?->name,
            'authority_ar' => $filing->authority?->name_ar ?? $filing->authority?->name,
            'legal_obligation_id' => (int) $filing->legal_obligation_id,
            'obligation' => $duty['en'] ?? null,
            'obligation_ar' => $duty['ar'] ?? null,
            // The duty's own date. None is shown where no approved rule gives one.
            'due_on' => $filing->obligation?->due_on?->toDateString(),
            'form_definition_id' => $filing->form_definition_id === null ? null : (int) $filing->form_definition_id,
            'form' => $form['en'] ?? null,
            'form_ar' => $form['ar'] ?? null,
            'form_code' => $filing->form_code,
            'period_from' => $filing->period_from->toDateString(),
            'period_to' => $filing->period_to->toDateString(),
            ...self::period($filing->period_from, $filing->period_to),
            'supersedes_id' => $filing->supersedes_id === null ? null : (int) $filing->supersedes_id,
            'amended_by_id' => $filing->amendment === null ? null : (int) $filing->amendment->id,
            'amendment_reason' => $filing->amendment_reason,
            // Nobody, where the legal officer opened it.
            'opened_by' => $filing->isTheOfficers() ? null : $filing->creator?->name,
            'opened_at' => $filing->created_at?->toIso8601String(),
        ];
    }

    /** @return array{period: ?string, period_ar: ?string} its months, as people call them */
    public static function period(?CarbonInterface $from, ?CarbonInterface $to): array
    {
        $said = static fn (string $locale): ?string => $from === null || $to === null ? null : PeriodName::between($from->toDateString(), $to->toDateString(), $locale);

        return ['period' => $said('en'), 'period_ar' => $said('ar')];
    }

    /** @return array<string, mixed> */
    public function whole(LegalFiling $filing, User $reader): array
    {
        $filing->loadMissing(self::RELATIONS);
        $content = $this->contents->of($filing);
        $readiness = $this->readiness->of($filing, $reader, $content);
        $reads = $this->documents->mayRead($content, $reader);
        $withheld = $reads ? null : self::withheld($this->documents->whatReadingLacks($content, $reader), $reader);
        $lacks = $this->documents->whatAFileLacks($filing, $reader);
        $documents = LegalFilingArtifact::query()
            ->where('legal_filing_id', '=', $filing->id)
            ->with(['export', 'taxonomy', 'layout', 'maker', 'figures'])
            ->orderByDesc('id')
            ->get();
        $last = $documents->firstWhere('id', FilingApproval::documentOf($filing)?->id);
        $approved = FilingApproval::approvedDocuments($filing)->modelKeys();
        $waiting = FilingApproval::waiting($filing);
        // A register that is off keeps its returns, and each of them says so.
        $register = $filing->legalEntity === null ? null : $this->registers->state($filing->legalEntity, CapabilityRegister::FILINGS);
        $rests = ($register['on'] ?? true) === false;

        return [
            ...self::summary($filing),
            'register' => $rests ? $register : null,
            'readiness' => $withheld === null ? $readiness : self::withoutTheFigures($readiness, $content, $withheld),
            'lines' => $reads ? self::lines($filing, $content, $last, RegistrationDisclosure::visibleTo($reader)) : null,
            'lines_are' => $filing->isFiled() ? 'as_filed' : 'as_they_are_now',
            'withheld' => $withheld,
            'currency' => $content->currency,
            'documents' => $documents
                ->map(static fn (LegalFilingArtifact $document): array => [
                    ...self::document($document, $reader),
                    // Whether the filing stands on this one, and whether its figures are today's.
                    'is_current' => (int) $document->id === (int) $last?->id && ! $readiness['figures_moved'],
                    // Whether it may be recorded as handed in.
                    'is_approved' => in_array((int) $document->id, $approved, true),
                ])
                ->all(),
            'requests' => $this->requests($filing, $last),
            'waiting' => $waiting === null ? null : [
                'id' => (int) $waiting->id,
                'operation' => (string) $waiting->operation,
                'label' => self::operation((string) $waiting->operation),
                'digest' => (string) $waiting->payload_digest,
                'requested_by' => $waiting->requester?->name,
                'requested_at' => $waiting->requested_at?->toIso8601String(),
                // Whoever is not shown its figures is told so above, and is not asked to answer for them.
                'may_decide' => $reads && ! $rests && $this->gate->mayAnswer($reader, $waiting),
                'you_prepared_it' => $this->gate->prepared($reader, $waiting),
            ],
            'submissions' => LegalFilingSubmission::query()
                ->where('legal_filing_id', '=', $filing->id)
                ->with(['submitter', 'outcomeRecorder', 'receipt', 'outcomeDocument', 'asker'])
                ->orderByDesc('id')
                ->get()
                ->map(fn (LegalFilingSubmission $row): array => [
                    ...self::submission($row, $filing, $reader),
                    'asking' => $this->asking($row->setRelation('filing', $filing), $rests, $reader),
                ])
                ->all(),
            'versions' => self::versions($filing),
            'may' => self::may($filing, $readiness, $reads && $lacks === null, $approved !== [], $rests, $reader),
            // Named where the reader could make one but for a permission, so that they know what to ask for.
            'document_needs' => ! $rests && $reader->hasPermission(Permissions::TAX_PREPARE_RETURNS) ? MissingPermission::field($lacks, $reader) : null,
            'from_the_officer' => OfficerTrace::of('filing', (int) $filing->id),
        ];
    }

    /** @return array<string, mixed> */
    public static function document(LegalFilingArtifact $document, User $reader): array
    {
        $export = $document->export;
        $carries = $document->made_from['carries'] ?? [];
        $may = ReportPackages::permits(ReportPackages::FILING, $reader, $carries);
        $lacks = $may ? null : ReportPackages::whatIsMissing(ReportPackages::FILING, $reader, $carries);
        $reads = ReportPackages::mayBeRead(ReportPackages::FILING, $reader, $carries);
        $outcome = FilingChecks::describe((string) $document->validation['outcome']);
        $class = ArtifactClass::label((string) $export?->artifact_class);
        $taxonomy = $document->taxonomy?->named();
        $layout = $document->layout?->named();
        $schema = isset($document->validation['schema']) ? FilingChecks::describeSchema((string) $document->validation['schema']) : null;

        return [
            'id' => (int) $document->id,
            'legal_filing_id' => (int) $document->legal_filing_id,
            'kind' => (string) $document->kind,
            'format' => (string) $document->format,
            'language' => (string) $document->language,
            'class' => $export?->artifact_class,
            'class_label' => $class['en'] ?? null,
            'class_label_ar' => $class['ar'] ?? null,
            'taxonomy' => $taxonomy['en'] ?? null,
            'taxonomy_ar' => $taxonomy['ar'] ?? null,
            // The authority's own layout, where the file is in one.
            'layout' => $layout['en'] ?? null,
            'layout_ar' => $layout['ar'] ?? null,
            'made_by' => $document->maker?->name,
            'made_at' => $document->created_at?->toIso8601String(),
            'sha256' => (string) $document->content_sha256,
            'bytes' => $export?->file_size === null ? null : (int) $export->file_size,
            'validation' => [
                'outcome' => (string) $document->validation['outcome'],
                'outcome_label' => $outcome['en'],
                'outcome_label_ar' => $outcome['ar'],
                // Made on a form or in a taxonomy that was made up to try the software.
                'invented' => ($document->validation['invented'] ?? false) === true,
                'checked_by' => $document->validation['validator'].' '.$document->validation['validator_version'],
                // A finding can quote an amount.
                'findings' => $reads ? $document->validation['findings'] : null,
                // The lines a document in a taxonomy or in the authority's own layout does not report, and why not.
                'left_out' => $reads ? ($document->validation['left_out'] ?? []) : null,
                // Of a file in the authority's own layout: whether it was held against the authority's schema.
                'schema' => $schema === null ? null : (string) $document->validation['schema'],
                'schema_label' => $schema['en'] ?? null,
                'schema_label_ar' => $schema['ar'] ?? null,
            ],
            'download_url' => $may && $export?->isDownloadable() === true
                && (! $reader->isFromOutside() || app(AdviserAssignments::class)->mayTakeACopyOf($reader, 'filing', (int) $document->legal_filing_id))
                ? '/api/v1/legal/filings/documents/'.$document->id.'/download'
                : null,
            'withheld' => ! $may,
            'withheld_because' => MissingPermission::field($lacks, $reader),
        ];
    }

    /**
     * That the figures are kept back, and the permission that would show them.
     *
     * @return array{en: string, ar: string}
     */
    public static function withheld(?string $lacks, User $reader): array
    {
        $needs = MissingPermission::field($lacks, $reader) ?? ['en' => '', 'ar' => ''];

        return [
            'en' => trim('Your role does not include the figures in this filing. '.$needs['en']),
            'ar' => trim('لا يتضمن دورك الأرقام الواردة في هذا الإقرار. '.$needs['ar']),
        ];
    }

    /**
     * The lines, and beside any that differs, what the last document says.
     *
     * Once it has been handed in the lines are the document's own. What the books say today is then
     * the difference, and no longer the filing.
     *
     * A number a tax authority gave the entity is a line of its own, for whoever may see its registrations.
     *
     * @return list<array<string, mixed>>
     */
    private static function lines(LegalFiling $filing, FilingContent $content, ?LegalFilingArtifact $last, RegistrationDisclosure $taxes): array
    {
        $now = array_column(array_map(static fn (FilingLine $line): array => $line->toArray(), $content->all()), null, 'key');
        /** @var array<string, array<string, mixed>> $made */
        $made = array_column($last?->figures?->answer()['lines'] ?? [], null, 'key');
        [$shown, $other] = $filing->isFiled() && $made !== [] ? [$made, $now] : [$now, $made];

        $why = $taxes->why((int) $filing->legal_entity_id);
        $asks = array_map(static fn (FilingLine $line): string => $line->key, $content->asks);

        return array_values(array_map(static function (array $line) use ($other, $why, $asks): array {
            if ($why !== null && FilingFacts::isATaxNumber($line['from'] ?? null)) {
                return [
                    ...array_diff_key($line, ['from' => true, 'first_day' => true, 'last_day' => true]), 'value' => null, 'required' => false, 'state' => 'withheld',
                    'state_label' => 'Kept back', 'state_label_ar' => 'محجوب', 'why' => $why['en'], 'why_ar' => $why['ar'], 'differs_from' => null,
                ];
            }

            $beside = $other[$line['key']] ?? null;
            $differs = $beside !== null && [$beside['state'], $beside['value'], $beside['currency']] !== [$line['state'], $line['value'], $line['currency']];
            $standing = FilingLine::describe((string) $line['state']);

            $days = static fn (string $locale): ?string => ($line['first_day'] ?? null) === null
                ? null
                : PeriodName::between((string) $line['first_day'], (string) $line['last_day'], $locale, within: true);

            return [
                ...array_diff_key($line, ['from' => true, 'first_day' => true, 'last_day' => true]),
                // Which days it is of, where they are not the filing's own: the year before, or the day before the first.
                'days' => $days('en'),
                'days_ar' => $days('ar'),
                // Not a field of the form: whoever answers it is owed what it is about.
                'explains' => in_array($line['key'], $asks, true),
                'state_label' => $standing['en'] ?? null,
                'state_label_ar' => $standing['ar'] ?? null,
                'differs_from' => $differs ? ['state' => $beside['state'], 'value' => $beside['value'], 'currency' => $beside['currency']] : null,
            ];
        }, $shown));
    }

    /**
     * Which fields keep it back, without the words a figure's own reason is in. Those can say what
     * the figure would have been.
     *
     * @param  array<string, mixed>  $readiness
     * @param  array{en: string, ar: string}  $withheld
     * @return array<string, mixed>
     */
    private static function withoutTheFigures(array $readiness, FilingContent $content, array $withheld): array
    {
        $labels = [];

        foreach ($content->all() as $line) {
            $labels[$line->state.':'.$line->key] = ['message' => $line->label, 'message_ar' => $line->labelAr];
        }

        foreach ($readiness['checks'] as &$check) {
            if ($check['key'] === FilingReadiness::FIELDS) {
                $check['reasons'] = array_map(static fn (array $reason): array => ['code' => $reason['code'], ...$labels[$reason['code']]], $check['reasons']);
            } elseif ($check['key'] === FilingReadiness::VALIDATION && ! $check['met']) {
                $check['reasons'] = [['code' => 'withheld', 'message' => $withheld['en'], 'message_ar' => $withheld['ar']]];
            }
        }

        return $readiness;
    }

    /**
     * Every request made about the filing, and which of them stands on the document it has now.
     *
     * @return list<array<string, mixed>>
     */
    private function requests(LegalFiling $filing, ?LegalFilingArtifact $last): array
    {
        $standing = array_filter(array_map(
            static fn (string $stage): ?int => FilingApproval::standing($filing, $stage, $last)?->id,
            FilingApproval::STAGES,
        ));

        return Approval::query()
            ->whereIn('operation', [...FilingApproval::STAGES, ApprovalOperation::FILING_SUBMIT_EXTERNAL])
            ->forSubject(LegalFiling::class, (int) $filing->id)
            ->with(['requester', 'decider'])
            ->orderByDesc('id')
            ->get()
            ->map(static fn (Approval $row): array => [
                'id' => (int) $row->id,
                'operation' => (string) $row->operation,
                'label' => self::operation((string) $row->operation),
                'status' => (string) $row->status,
                'document_id' => isset($row->payload['document_id']) ? (int) $row->payload['document_id'] : null,
                'requested_by' => $row->requester?->name,
                'requested_at' => $row->requested_at?->toIso8601String(),
                'decided_by' => $row->decider?->name,
                'decided_at' => $row->decided_at?->toIso8601String(),
                'qualification' => $row->decider_qualification,
                'note' => $row->decision_note,
                'stands' => in_array((int) $row->id, $standing, true),
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    private static function submission(LegalFilingSubmission $row, LegalFiling $filing, User $reader): array
    {
        $papers = DocumentDisclosure::visibleTo($reader);
        $named = static function (?LegalDocument $paper) use ($papers): ?array {
            if ($paper === null) {
                return null;
            }

            $shown = $papers->payload($paper);

            return ['id' => $shown['id'], 'title' => $shown['title'], 'title_ar' => $shown['title_ar']];
        };

        return [
            'id' => (int) $row->id,
            'document_id' => (int) $row->artifact_id,
            'channel' => (string) $row->channel,
            'submitted_at' => $row->submitted_at->toIso8601String(),
            'submitted_on' => FilingSubmissions::handedInOn($row, $filing),
            'submitted_by' => $row->submitter?->name,
            'reference' => $row->submission_reference,
            'receipt' => $named($row->receipt),
            // What was said on the day it was recorded. A receipt that came later stands beside it.
            'nothing_to_show' => (bool) $row->said_nothing_to_show,
            'note' => $row->note,
            'outcome' => $row->outcome,
            'outcome_on' => $row->outcome_on?->toDateString(),
            'outcome_reason' => $row->outcome_reason,
            // Whether the authority's own paper is on record, or somebody typed what they were told.
            'outcome_source' => $row->outcome_source,
            'outcome_paper' => $named($row->outcomeDocument),
            'outcome_recorded_by' => $row->outcomeRecorder?->name,
            'outcome_recorded_at' => $row->outcome_recorded_at?->toIso8601String(),
        ];
    }

    /**
     * How asking the authority's system about it stands, for one that was sent from here and has no
     * decision on record.
     *
     * Nothing where there is no connection to ask through. What was heard before a connection went is
     * still told, because it is on record.
     *
     * @return array<string, mixed>|null
     */
    private function asking(LegalFilingSubmission $row, bool $rests, User $reader): ?array
    {
        $connected = $this->sending->whyNotAsked($row) === [];

        if ($row->outcome !== null || (! $connected && $row->asked_at === null)) {
            return null;
        }

        $came = $row->asked_came_to === null ? null : LegalFilingSubmission::describeAsking((string) $row->asked_came_to);
        // An answer that could be taken for a decision is the outcome. What is left is for a person to read.
        $heard = $row->lastHeard();

        return [
            'may_ask' => $connected && $this->sending->whyNotAsked($row, $reader) === [],
            'asked_at' => $row->asked_at?->toIso8601String(),
            // Nobody, where this platform asked by itself.
            'asked_by' => $row->asker?->name,
            'came_to' => $row->asked_came_to,
            'came_to_label' => $came['en'] ?? null,
            'came_to_label_ar' => $came['ar'] ?? null,
            // The platform asks by itself while the register is on and there is somebody to ask.
            'ask_again_at' => $connected && ! $rests ? $row->ask_again_at?->toIso8601String() : null,
            'heard' => $heard === null ? null : [
                'at' => $heard['at'] ?? null,
                // The word the authority's system used, the day it gave and the reason, as they came.
                'said' => self::asItCame($heard['outcome'] ?? null, 200),
                'dated' => self::asItCame($heard['on'] ?? null, 200),
                'reason' => self::asItCame($heard['reason'] ?? null, 4000),
                'not_recorded_because' => FilingWords::say($heard['why'] ?? []),
            ],
        ];
    }

    private static function asItCame(mixed $said, int $most): ?string
    {
        $said = is_scalar($said) ? trim((string) $said) : '';

        return $said === '' ? null : mb_substr($said, 0, $most);
    }

    /**
     * The original and every amendment of it, first to last.
     *
     * @return list<array<string, mixed>>
     */
    private static function versions(LegalFiling $filing): array
    {
        return $filing->book()->narrow(LegalFiling::query())
            ->where('legal_obligation_id', '=', $filing->legal_obligation_id)
            ->whereDate('period_from', $filing->period_from->toDateString())
            ->whereDate('period_to', $filing->period_to->toDateString())
            ->orderBy('version')
            ->get()
            ->map(static fn (LegalFiling $row): array => [
                'id' => (int) $row->id,
                'version' => (int) $row->version,
                'status' => (string) $row->status,
                'status_label' => LegalFiling::describe((string) $row->status)['en'],
                'status_label_ar' => LegalFiling::describe((string) $row->status)['ar'],
                'supersedes_id' => $row->supersedes_id === null ? null : (int) $row->supersedes_id,
                'reason' => $row->amendment_reason,
                'opened_at' => $row->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * What this reader may do to it as it is. The server asks again when they do.
     *
     * While its register is off nothing is begun and nothing is changed. That a return was handed in and
     * what the authority said to it is written down all the same.
     *
     * @param  array<string, mixed>  $readiness
     * @return array<string, mixed>
     */
    private static function may(LegalFiling $filing, array $readiness, bool $takesAFile, bool $approved, bool $rests, User $reader): array
    {
        $prepares = $reader->hasPermission(Permissions::TAX_PREPARE_RETURNS);
        $manages = $prepares && ! $rests;
        $open = ! $filing->isFiled();

        return [
            'change' => $manages && $open,
            'make_document' => $manages && $open && $takesAFile,
            'formats' => FilingDocuments::formats(),
            'taxonomy_formats' => ReportDefinition::TAXONOMY_FORMATS,
            'layouts' => $manages && $open && $takesAFile ? self::layoutsFor($filing) : [],
            'request_review' => $manages && in_array(FilingApproval::REVIEW, $readiness['may_ask'], true),
            'request_approval' => $manages && in_array(FilingApproval::APPROVE, $readiness['may_ask'], true),
            'record_submission' => $prepares && $open && $approved,
            'record_outcome' => $prepares && $filing->status === LegalFiling::SUBMITTED,
            'amend' => $manages && ! $open && $filing->amendment === null,
        ];
    }

    /**
     * The ways its authority wants a file of this form laid out, as they were approved here for its period.
     *
     * @return list<array<string, mixed>>
     */
    private static function layoutsFor(LegalFiling $filing): array
    {
        return $filing->form_definition_id === null ? [] : LegalFormLayout::query()
            ->approved()
            ->where('form_definition_id', '=', $filing->form_definition_id)
            ->orderBy('code')->orderByDesc('effective_from')->orderByDesc('id')
            ->get()
            ->filter(static fn (LegalFormLayout $layout): bool => $layout->isFor($filing->period_to))
            ->map(static fn (LegalFormLayout $layout): array => [
                'id' => (int) $layout->id,
                'title' => $layout->named()['en'],
                'title_ar' => $layout->named()['ar'],
                'format' => $layout->format(),
                'test_only' => $layout->isInvented(),
            ])
            ->values()->all();
    }

    private static function operation(string $operation): string
    {
        $labels = __('legal.approval_operation');

        return is_array($labels) && is_string($labels[$operation] ?? null) ? $labels[$operation] : $operation;
    }
}
