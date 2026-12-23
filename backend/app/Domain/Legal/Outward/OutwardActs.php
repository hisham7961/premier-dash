<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Registry\LegalRecords;
use App\Domain\Legal\StatedAmount;
use App\Models\Approval;
use App\Models\ComplianceRecord;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * What somebody wants done outside, put together from the record it is about.
 *
 * A letter goes in the words it has now and a contract in the version that is filed now. What is typed
 * is only what no record holds: how much, to whom, until when. The result is the same for the same
 * record and the same words, which is what lets an approval be compared with it later.
 */
final class OutwardActs
{
    /** The kinds of record each act can be about. */
    private const ABOUT = [
        AutonomyCatalogue::SEND_A_LETTER => ['letter'],
        AutonomyCatalogue::SIGN_A_CONTRACT => ['record'],
        AutonomyCatalogue::SHARE_A_DOCUMENT => ['document'],
        AutonomyCatalogue::PAY => ['duty', 'filing', 'letter', 'entity'],
        AutonomyCatalogue::ACT_FOR_THE_COMPANY => ['entity', 'duty', 'record', 'letter'],
    ];

    public function __construct(
        private readonly CorrespondenceThread $letters,
        private readonly CompanyContext $companies,
    ) {}

    /** @return array<string, list<string>> which records each act may name */
    public static function about(): array
    {
        return self::ABOUT;
    }

    /**
     * @param  array<string, mixed>  $given  `subject_kind`, `subject_id`, and what the act needs besides
     * @return array{0: ?OutwardAct, 1: list<string>}
     */
    public function compose(string $operation, LegalEntity $entity, array $given): array
    {
        // A name nobody listed, the books, and a filing are all answered at the door, by name.
        if (! isset(self::ABOUT[$operation])) {
            return [new OutwardAct($operation, (int) $entity->id), []];
        }

        $kind = (string) ($given['subject_kind'] ?? (in_array('entity', self::ABOUT[$operation], true) ? 'entity' : ''));

        if (! in_array($kind, self::ABOUT[$operation], true)) {
            return [null, ['name_what_it_is_about']];
        }

        $record = $kind === 'entity' ? $entity : $this->recordOf($kind, (int) ($given['subject_id'] ?? 0), $entity);

        if ($record === null) {
            return [null, ['unknown:record']];
        }

        [$payload, $problems, $version, $recipient] = match ($operation) {
            AutonomyCatalogue::SEND_A_LETTER => $this->letter($record),
            AutonomyCatalogue::SIGN_A_CONTRACT => $this->contract($record),
            AutonomyCatalogue::SHARE_A_DOCUMENT => $this->share($record, $given),
            AutonomyCatalogue::PAY => $this->payment($given),
            AutonomyCatalogue::ACT_FOR_THE_COMPANY => $this->procedure($given),
        };

        if ($problems !== []) {
            return [null, $problems];
        }

        return [new OutwardAct(
            operation: $operation,
            legalEntityId: (int) $entity->id,
            companyId: self::companyOf($record),
            subjectKind: $kind,
            subjectType: $record::class,
            subjectId: (int) $record->getKey(),
            subjectVersion: $version,
            payload: $operation === AutonomyCatalogue::SEND_A_LETTER ? $payload : [
                'operation' => $operation,
                'legal_entity_id' => (int) $entity->id,
                'subject_kind' => $kind,
                'subject_id' => (int) $record->getKey(),
                ...$payload,
            ],
            recipient: $recipient,
        ), []];
    }

    /**
     * The act an approval was given for, put together again from what is stored now.
     *
     * Where the two differ, what was approved is not what would be done any more.
     *
     * @return array{0: ?OutwardAct, 1: list<string>}
     */
    public function again(string $operation, LegalEntity $entity, Approval $approval): array
    {
        return $this->compose($operation, $entity, [
            ...(array) $approval->payload,
            'subject_kind' => $approval->subject_type === null ? null : LegalRecords::keyOf((string) $approval->subject_type),
            'subject_id' => $approval->subject_id,
        ]);
    }

    /** One of this entity's own records, under the reader's own scope. */
    private function recordOf(string $kind, int $id, LegalEntity $entity): ?Model
    {
        $model = match ($kind) {
            'letter' => LegalCorrespondence::class,
            'document' => LegalDocument::class,
            'record' => ComplianceRecord::class,
            'duty' => LegalObligation::class,
            'filing' => LegalFiling::class,
            default => null,
        };

        $record = $model === null ? null : $model::query()->whereKey($id)->where('legal_entity_id', '=', $entity->id)->first();

        // A letter can have come under more companies than the one it names, and is asked where the letters are.
        if ($record instanceof LegalCorrespondence) {
            return $this->letters->reaches($record) ? $record : null;
        }

        $companyId = self::companyOf($record);

        return $companyId === null || $this->companies->isGranted($companyId) ? $record : null;
    }

    /** The company a record is of. A paper, a contract and a duty are of the legal person and name none. */
    private static function companyOf(?Model $record): ?int
    {
        $company = $record?->getAttributes()['company_id'] ?? null;

        return $company === null ? null : (int) $company;
    }

    /** @return array{0: array<string, mixed>, 1: list<string>, 2: ?string, 3: ?string} */
    private function letter(Model $letter): array
    {
        if (! $letter instanceof LegalCorrespondence || $letter->direction !== CorrespondenceVocabulary::OUTGOING) {
            return [[], ['letter_is_not_ours_to_send'], null, null];
        }

        return [$this->letters->payloadFor($letter), [], null, $letter->authority?->name];
    }

    /** @return array{0: array<string, mixed>, 1: list<string>, 2: ?string, 3: ?string} */
    private function contract(Model $record): array
    {
        if (! $record instanceof ComplianceRecord || $record->kind !== 'contract') {
            return [[], ['not_a_contract'], null, null];
        }

        $paper = $record->legal_document_id === null ? null : $this->paper((int) $record->legal_document_id, (int) $record->legal_entity_id);

        if ($paper === null) {
            return [[], ['contract_has_no_paper'], null, null];
        }

        // Signing binds to the paper itself: another version of it is another contract.
        return [[
            'record_version' => (int) $record->version,
            ...self::paperOf($paper),
        ], [], (string) $paper->attachment?->sha256, null];
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array{0: array<string, mixed>, 1: list<string>, 2: ?string, 3: ?string}
     */
    private function share(Model $document, array $given): array
    {
        $paper = $document instanceof LegalDocument ? $this->paper((int) $document->id, (int) $document->legal_entity_id) : null;
        $recipient = self::words($given['recipient'] ?? null, 200);
        $purpose = self::words($given['purpose'] ?? null, 500);
        $until = self::day($given['until'] ?? null);
        $problems = array_values(array_filter([
            $paper === null ? 'document_is_not_here' : null,
            // It may waive the privilege, so nobody does it by picking a whole file.
            $paper !== null && $paper->privileged_at !== null && ($given['as_privileged'] ?? false) !== true ? 'document_is_privileged' : null,
            $recipient === null ? 'say_who_it_goes_to' : null,
            $purpose === null ? 'say_what_it_is_for' : null,
            $until === null ? 'say_until_when' : null,
        ]));

        return $problems !== [] || $paper === null ? [[], $problems, null, null] : [[
            ...self::paperOf($paper),
            'recipient' => $recipient,
            'purpose' => $purpose,
            'until' => $until,
            'as_privileged' => $paper->privileged_at !== null,
        ], [], (string) $paper->attachment?->sha256, $recipient];
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array{0: array<string, mixed>, 1: list<string>, 2: ?string, 3: ?string}
     */
    private function payment(array $given): array
    {
        $amount = StatedAmount::of($given['amount'] ?? null);
        $currency = strtoupper(trim((string) ($given['currency'] ?? '')));
        $payTo = self::words($given['pay_to'] ?? null, 200);
        $problems = array_values(array_filter([
            $amount === null || $amount->isZero() ? 'say_how_much' : null,
            preg_match('/^[A-Z]{3}$/', $currency) === 1 ? null : 'say_in_which_currency',
            $payTo === null ? 'say_who_is_paid' : null,
        ]));

        return $problems !== [] || $amount === null ? [[], $problems, null, null] : [[
            'amount' => (string) $amount->strippedOfTrailingZeros(),
            'currency' => $currency,
            'pay_to' => $payTo,
            'reference' => self::words($given['reference'] ?? null, 160),
            'due_on' => self::day($given['due_on'] ?? null),
        ], [], null, $payTo];
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array{0: array<string, mixed>, 1: list<string>, 2: ?string, 3: ?string}
     */
    private function procedure(array $given): array
    {
        $what = self::words($given['what'] ?? null, 500);
        $where = self::words($given['with_whom'] ?? null, 200);
        $problems = array_values(array_filter([
            $what === null ? 'say_what_is_done' : null,
            $where === null ? 'say_with_whom' : null,
        ]));

        return $problems !== [] ? [[], $problems, null, null] : [[
            'what' => $what,
            'with_whom' => $where,
            'due_on' => self::day($given['due_on'] ?? null),
        ], [], null, $where];
    }

    /** A paper of this entity whose file is here and which this reader may read. */
    private function paper(int $id, int $entityId): ?LegalDocument
    {
        $paper = LegalDocument::query()->whereKey($id)->where('legal_entity_id', '=', $entityId)->with('attachment')->first();

        return $paper !== null && $paper->attachment?->sha256 !== null && ! $paper->bytesAreGone()
            // What is signed is the contract itself. Its draft says "draft" on every page.
            && $paper->state !== LegalDocument::RETIRED && ! $paper->isADraft()
            && $paper->attachment->stillReadableBy($this->companies->grantedIds()) ? $paper : null;
    }

    /** @return array{document_id: int, document_version: int, document_sha256: string} */
    private static function paperOf(LegalDocument $paper): array
    {
        return [
            'document_id' => (int) $paper->id,
            'document_version' => (int) $paper->version,
            'document_sha256' => (string) $paper->attachment?->sha256,
        ];
    }

    private static function words(mixed $value, int $most): ?string
    {
        $text = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        return $text === '' ? null : mb_substr($text, 0, $most);
    }

    private static function day(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value)->toDateString() === $value ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }
}
