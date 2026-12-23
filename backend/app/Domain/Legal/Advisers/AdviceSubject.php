<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Filings\FilingApproval;
use App\Domain\Legal\JurisdictionRegistry;
use App\Models\Jurisdiction;
use App\Models\LegalAdviceReview;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRuleVersion;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Something an adviser can be asked about, as it stands at this moment.
 *
 * The facts are what makes one version of it another: a new due date, a figure corrected, a file
 * made again. Their digest is what a verdict is bound to, so an answer given on one version is never
 * read as an answer on the next.
 */
final readonly class AdviceSubject
{
    public const OBLIGATION = 'obligation';

    public const FILING = 'filing';

    public const RULE_VERSION = 'rule_version';

    public const REPORT = 'report';

    /** @var array<string, string> what each kind is read under */
    public const AREA = [
        self::OBLIGATION => 'obligations',
        self::FILING => 'filings',
        self::RULE_VERSION => 'rules',
        self::REPORT => 'reports',
    ];

    /**
     * The kinds a profession is put to, by an approval of their own.
     *
     * @var array<string, string>
     */
    public const SIGNED = [
        self::RULE_VERSION => ApprovalOperation::ADVISER_RULE_SIGN_OFF,
        self::REPORT => ApprovalOperation::ADVISER_REPORT_APPROVAL,
    ];

    /** @param  array<string, mixed>  $facts */
    private function __construct(
        public string $kind,
        public Model $record,
        public array $facts,
        public string $digest,
        public string $title,
        public string $titleAr,
    ) {}

    /**
     * The record under this number, if this entity has it. The law belongs to nobody and is found
     * for anybody who may open the centre.
     */
    public static function find(string $kind, int $id, int $legalEntityId): ?self
    {
        return match ($kind) {
            self::OBLIGATION => self::obligation(LegalObligation::query()->with('rule')->where('legal_entity_id', $legalEntityId)->find($id)),
            self::FILING => self::filing(LegalFiling::query()->with('obligation.rule')->where('legal_entity_id', $legalEntityId)->find($id)),
            self::RULE_VERSION => self::ruleVersion(LegalRuleVersion::query()->with(['rule', 'packVersion.pack'])->find($id)),
            self::REPORT => self::report(ReportExport::query()->find($id), $legalEntityId),
            default => null,
        };
    }

    /** What a question was about, as it is now. Null where the record is gone. */
    public static function of(LegalAdviceReview $review): ?self
    {
        return self::find((string) $review->subject_kind, (int) $review->subject_id, (int) $review->legal_entity_id);
    }

    public function area(): string
    {
        return self::AREA[$this->kind];
    }

    public static function isSigned(string $kind): bool
    {
        return isset(self::SIGNED[$kind]);
    }

    /** Whether the person asking may put this forward: a report is its maker's until they do. */
    public function mayBeAskedAboutBy(User $by): bool
    {
        return ! $this->record instanceof ReportExport || (int) $this->record->user_id === (int) $by->id;
    }

    /**
     * Where a licence may come from for a name to stand under this: anywhere in the country whose
     * law it is, or where the business of a report is registered. A rule of a group of countries
     * takes one from any of them.
     *
     * @return list<int>
     */
    public function licensedFrom(): array
    {
        $place = $this->record instanceof LegalRuleVersion ? $this->record->packVersion?->pack?->jurisdiction : null;

        if ($place?->level === JurisdictionRegistry::BLOC) {
            return Jurisdiction::idsWithin((int) $place->id);
        }

        $country = $this->record instanceof ReportExport
            ? LegalEntity::query()->whereKey($this->record->legalEntityIds())->value('country_code')
            : $place?->country_code;

        // By its code, which every place in a country shares. A group of countries carries the code
        // of one of them and is no part of it.
        return Jurisdiction::query()
            ->where('country_code', $country)
            ->where('level', '<>', JurisdictionRegistry::BLOC)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private static function obligation(?LegalObligation $duty): ?self
    {
        if ($duty === null) {
            return null;
        }

        $called = $duty->called();

        return self::made(self::OBLIGATION, $duty, [
            'obligation_id' => (int) $duty->id,
            'rule_version_id' => $duty->determined_rule_version_id === null ? null : (int) $duty->determined_rule_version_id,
            'due_rule_version_id' => $duty->due_rule_version_id === null ? null : (int) $duty->due_rule_version_id,
            'period' => (string) $duty->period_key,
            'applicability' => (string) $duty->applicability,
            'compliance_status' => (string) $duty->compliance_status,
            'due_on' => $duty->due_on?->toDateString(),
            // Which proofs were on it and where each one stood. Their words are not copied here.
            'evidence' => LegalObligationEvidence::query()
                ->where('legal_entity_id', $duty->legal_entity_id)
                ->where('legal_obligation_id', $duty->id)
                ->orderBy('id')
                ->get(['id', 'review_state'])
                ->map(static fn (LegalObligationEvidence $proof): string => $proof->id.':'.$proof->review_state)
                ->all(),
        ], $called['en'], $called['ar']);
    }

    private static function filing(?LegalFiling $filing): ?self
    {
        if ($filing === null) {
            return null;
        }

        $document = FilingApproval::documentOf($filing);
        $called = $filing->obligation?->called() ?? ['en' => (string) $filing->form_code, 'ar' => (string) $filing->form_code];

        return self::made(self::FILING, $filing, [
            'filing_id' => (int) $filing->id,
            'version' => (int) $filing->version,
            'form_definition_id' => $filing->form_definition_id === null ? null : (int) $filing->form_definition_id,
            'period_from' => $filing->period_from?->toDateString(),
            'period_to' => $filing->period_to?->toDateString(),
            // By digest: what was typed into a return can name people.
            'answers_sha256' => ApprovalDigest::of(['answers' => json_encode($filing->answers ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]),
            'document_id' => $document === null ? null : (int) $document->id,
            'document_sha256' => $document === null ? null : (string) $document->content_sha256,
        ], $called['en'], $called['ar']);
    }

    private static function ruleVersion(?LegalRuleVersion $version): ?self
    {
        if ($version === null) {
            return null;
        }

        $title = (string) ($version->rule?->title ?? $version->version_label);

        // Not its status: putting the version in force changes nothing of what was read.
        return self::made(self::RULE_VERSION, $version, [
            'rule_version_id' => (int) $version->id,
            'rule_id' => (int) $version->legal_rule_id,
            'label' => (string) $version->version_label,
            'expression_sha256' => (string) $version->expression_digest,
            'outcome_sha256' => ApprovalDigest::of(['outcome' => json_encode($version->outcome, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]),
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
        ], $title, (string) ($version->rule?->title_ar ?: $title));
    }

    private static function report(?ReportExport $file, int $legalEntityId): ?self
    {
        // One about two entities would show the adviser of one the figures of the other.
        if ($file === null || $file->content_sha256 === null || $file->legalEntityIds() !== [$legalEntityId]) {
            return null;
        }

        return self::made(self::REPORT, $file, [
            'export_id' => (int) $file->id,
            'report' => (string) $file->report_key,
            'format' => (string) $file->format,
            'sha256' => (string) $file->content_sha256,
        ], (string) $file->report_key, (string) $file->report_key);
    }

    /** @param  array<string, mixed>  $facts */
    private static function made(string $kind, Model $record, array $facts, string $title, string $titleAr): self
    {
        return new self($kind, $record, $facts, ApprovalDigest::of($facts), $title, $titleAr);
    }
}
