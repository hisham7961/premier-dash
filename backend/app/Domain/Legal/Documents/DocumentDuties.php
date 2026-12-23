<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turning what a document says into a duty with a date, when a person decides that it is one.
 *
 * Two doors and the same lock on each. A clause has to have been confirmed, and an expiry date has
 * to be one a person stands behind. An extracted value that nobody has checked is refused by name,
 * because a date read off a blurred scan would otherwise sit in a calendar looking like every other
 * date there.
 *
 * The date is the one the person gives. Where the passage states a single date the screen offers it;
 * nothing here works one out from "ninety days before the end of the term", which needs a reading of
 * the contract and not arithmetic.
 */
final class DocumentDuties
{
    /** What a duty that came from a contract is filed under. */
    public const CONTRACT_TOPIC = 'contracts';

    public const RENEWAL_KEY = 'document:renewal';

    /** What the end of a paper is filed under where the paper is no licence. */
    private const SUBJECT_OF = [
        DocumentCategory::CONTRACT => self::CONTRACT_TOPIC,
        DocumentCategory::BANK_DOCUMENT => self::CONTRACT_TOPIC,
        DocumentCategory::SHAREHOLDER_DOCUMENT => self::CONTRACT_TOPIC,
        DocumentCategory::INCORPORATION_DOCUMENT => 'company_formation',
    ];

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly ObligationRegistry $obligations,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** @return array{0: LegalObligation|null, 1: list<string>} */
    public function fromClause(LegalDocumentFinding $finding, string $dueOn, User $by): array
    {
        if (! $this->entities->isGranted((int) $finding->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if (! $finding->found) {
            return [null, ['nothing_found:clause']];
        }

        if ($finding->review_state !== LegalDocumentFinding::CONFIRMED) {
            return [null, ['unconfirmed:clause']];
        }

        if ($finding->legal_obligation_id !== null) {
            return [null, ['already_recorded:obligation']];
        }

        $document = $finding->document()->first();

        if (! $document instanceof LegalDocument) {
            return [null, ['unknown:document']];
        }

        $place = self::place($finding->cited_section, $finding->cited_page, $finding->cited_line);

        return DB::transaction(function () use ($finding, $document, $dueOn, $place, $by): array {
            [$obligation, $problems] = $this->record($document, [
                'obligation_key' => 'contract:'.$finding->clause,
                'topic' => self::CONTRACT_TOPIC,
                'trigger_key' => 'document:'.$document->id.':clause:'.$finding->id,
                'due_basis' => $finding->stated_on?->toDateString() === $dueOn
                    ? 'The date stated in the clause.'
                    : 'Set by the person who recorded this duty.',
                'manual_provenance' => sprintf(
                    '%s of document %d, version %d. Clause confirmed and duty recorded by %s.',
                    ucfirst($place), $document->id, $document->version, $by->name,
                ),
            ], $dueOn, $by);

            if ($obligation !== null) {
                $finding->forceFill(['legal_obligation_id' => $obligation->id])->save();
            }

            return [$obligation, $problems];
        });
    }

    /** @return array{0: LegalObligation|null, 1: list<string>} */
    public function fromExpiry(LegalDocument $document, string $dueOn, User $by): array
    {
        if (! $this->entities->isGranted((int) $document->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($document->expires_on === null) {
            return [null, ['required:expires_on']];
        }

        if (! $document->expiryIsAuthoritative()) {
            return [null, ['unconfirmed:expires_on']];
        }

        if ($document->state !== LegalDocument::ACTIVE) {
            return [null, ['not_active:document']];
        }

        return DB::transaction(fn (): array => $this->record($document, [
            'obligation_key' => self::RENEWAL_KEY,
            'topic' => self::SUBJECT_OF[(string) $document->classification] ?? 'licensing',
            'trigger_key' => self::expiryTrigger($document),
            'due_basis' => 'Set by the person who recorded this duty.',
            'manual_provenance' => sprintf(
                'Renewal of document %d, version %d, which ends on %s. Recorded by %s.',
                $document->id, $document->version, $document->expires_on?->toDateString(), $by->name,
            ),
        ], $dueOn, $by));
    }

    /**
     * The duty somebody already recorded for the date this document ends on now.
     *
     * Tied to the date and not only to the document: one recorded for a date since corrected is not
     * a renewal of what the paper says today.
     */
    public function renewalOf(LegalDocument $document): ?LegalObligation
    {
        return $document->expires_on === null ? null : LegalObligation::query()
            ->where('legal_entity_id', $document->legal_entity_id)
            ->where('due_document_id', $document->id)
            ->where('trigger_key', self::expiryTrigger($document))
            ->orderByDesc('id')
            ->first();
    }

    private static function expiryTrigger(LegalDocument $document): string
    {
        return 'document:'.$document->id.':expiry:'.$document->expires_on?->toDateString();
    }

    /**
     * What a duty recorded from a paper rests on, for its own page.
     *
     * @return array{en: string, ar: string}
     */
    public static function source(string $trigger, int $documentId): array
    {
        // One somebody added, whose day this paper states.
        if (str_starts_with($trigger, 'due:')) {
            return [
                'en' => "Its date is stated in document {$documentId}.",
                'ar' => "موعده مذكور في المستند رقم {$documentId}.",
            ];
        }

        if (preg_match('/:expiry:(\d{4}-\d{2}-\d{2})$/', $trigger, $ends) !== 1) {
            return [
                'en' => "It rests on a clause of document {$documentId} that a person confirmed.",
                'ar' => "يستند إلى بند في المستند رقم {$documentId} أكّده شخص.",
            ];
        }

        $on = CarbonImmutable::parse($ends[1]);

        return [
            'en' => "It rests on document {$documentId}, which ends on {$on->locale('en')->isoFormat('D MMMM YYYY')}.",
            'ar' => "يستند إلى المستند رقم {$documentId}، وآخر يوم فيه {$on->locale('ar')->isoFormat('D MMMM YYYY')}.",
        ];
    }

    /** "clause 7.2", or the line where the paper numbers nothing. */
    public static function place(?string $section, ?int $page, ?int $line): string
    {
        return ($section === null ? 'line '.$line : 'clause '.$section).($page === null ? '' : ' on page '.$page);
    }

    /**
     * @param  array<string, string>  $duty
     * @return array{0: LegalObligation|null, 1: list<string>}
     */
    private function record(LegalDocument $document, array $duty, string $dueOn, User $by): array
    {
        // Under the law the document names, and under the company's own where it names none. A duty
        // has to be owed somewhere, so without either the person is asked for it.
        $jurisdiction = $document->jurisdiction_id
            ?? LegalEntity::query()->whereKey($document->legal_entity_id)->value('jurisdiction_id');

        if ($jurisdiction === null) {
            return [null, ['required:jurisdiction']];
        }

        [$obligation, $problems] = $this->obligations->recordManual([
            ...$duty,
            'legal_entity_id' => (int) $document->legal_entity_id,
            'jurisdiction_id' => (int) $jurisdiction,
            'due_on' => $dueOn,
            'due_timezone' => BusinessTime::zone(),
            'due_document_id' => (int) $document->id,
        ], $by);

        if ($obligation === null) {
            return [null, $problems];
        }

        $this->audit->log('legal.obligation.recorded_from_document', $obligation, [], [
            'legal_entity_id' => (int) $document->legal_entity_id,
            'legal_document_id' => (int) $document->id,
            'obligation_key' => $duty['obligation_key'],
            'due_on' => $dueOn,
        ], $by);

        return [$obligation, []];
    }
}
