<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyPrecision;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFormDefinition;
use App\Models\LegalObligation;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Opening a filing, filling it in, asking for its two signatures, and replacing it.
 *
 * Whatever changes what a filing says takes it back to a draft and closes whatever was being asked
 * about it, in the same transaction. Once it has been handed in nothing here changes it.
 */
final class FilingRegister
{
    public const OPENED = 'legal.filing_opened';

    public const ANSWERED = 'legal.filing_answered';

    public const FORM_CHANGED = 'legal.filing_form_changed';

    public const STAGE_REQUESTED = 'legal.filing_stage_requested';

    public const RETURNED = 'legal.filing_returned_to_draft';

    public const AMENDED = 'legal.filing_amended';

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly ApprovalGate $approvals,
        private readonly FilingReadiness $readiness,
        private readonly FilingContents $contents,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * With no company it is a return of the entity's one company, or of its own books where it has none on Odoo.
     *
     * @param  array{legal_obligation_id: int, authority_id: int, company_id?: ?int, form_definition_id?: ?int, form_code?: ?string, period_from?: ?string, period_to?: ?string}  $input
     * @return array{0: ?LegalFiling, 1: list<string>}
     */
    public function open(array $input, User $by): array
    {
        $obligation = LegalObligation::query()->with('legalEntity')->find($input['legal_obligation_id']);

        if (! $obligation instanceof LegalObligation) {
            return [null, ['unknown:obligation']];
        }

        /** @var LegalEntity $entity */
        $entity = $obligation->legalEntity;
        [$book, $problems] = $this->bookOf($entity, $input['company_id'] ?? null);

        if ($obligation->applicability === 'no') {
            $problems[] = 'obligation_does_not_apply';
        }

        $authority = FilingAuthorities::read()->one((int) $obligation->jurisdiction_id, (int) $input['authority_id']);

        if ($authority === null) {
            $problems[] = 'unknown:authority';
        }

        $stated = [$obligation->period_start?->toDateString(), $obligation->period_end?->toDateString()];
        $from = isset($input['period_from']) ? CarbonImmutable::parse((string) $input['period_from'])->toDateString() : $stated[0];
        $to = isset($input['period_to']) ? CarbonImmutable::parse((string) $input['period_to'])->toDateString() : $stated[1];

        $problems = [...$problems, ...array_filter([
            $from === null || $to === null ? 'period_not_stated' : null,
            $from !== null && $to !== null && $from > $to ? 'runs_backwards' : null,
            $stated[0] !== null && $stated[1] !== null && [$from, $to] !== $stated ? 'period_not_the_obligations' : null,
        ])];

        $form = $input['form_definition_id'] ?? null;

        if ($form !== null) {
            $form = LegalFormDefinition::query()->find((int) $form);
            $problems = [...$problems, ...($form === null
                ? ['unknown:form']
                : ($authority === null || $to === null ? [] : FilingWords::whyNotUsable($form, (int) $authority->id, $to)))];
        }

        if ($book === null || $problems !== []) {
            return [null, array_values($problems)];
        }

        $exists = $book->narrow(LegalFiling::query())
            ->where('legal_obligation_id', '=', $obligation->id)
            ->whereDate('period_from', $from)
            ->whereDate('period_to', $to)
            ->exists();

        if ($exists) {
            return [null, ['already_open']];
        }

        $open = fn (): LegalFiling => DB::transaction(function () use ($obligation, $entity, $book, $authority, $form, $input, $from, $to, $by): LegalFiling {
            $filing = LegalFiling::query()->create([
                'legal_entity_id' => $entity->id,
                'company_id' => $book->companyId,
                'jurisdiction_id' => $obligation->jurisdiction_id,
                'authority_id' => $authority->id,
                'legal_obligation_id' => $obligation->id,
                'form_definition_id' => $form?->id,
                'form_code' => $form?->code ?? self::textOrNull($input['form_code'] ?? null),
                'period_from' => $from,
                'period_to' => $to,
                'status' => LegalFiling::DRAFT,
                'version' => 1,
                'answers' => [],
                'created_by' => $by->id,
                'prepared_by' => [(int) $by->id],
            ]);

            $this->audit->log(self::OPENED, $filing, [
                'legal_obligation_id' => (int) $obligation->id,
                'authority_id' => (int) $authority->id,
                'period' => $from.' '.$to,
            ], actor: $by, companyId: $book->companyId);

            return $filing;
        });

        try {
            return [$open(), []];
        } catch (UniqueConstraintViolationException) {
            // Somebody opened it between the look and the writing.
            return [null, ['already_open']];
        }
    }

    /**
     * Fill the filing in on another version of a form, or on none.
     *
     * @return list<string>
     */
    public function useForm(LegalFiling $filing, ?LegalFormDefinition $form, User $by): array
    {
        $problems = [
            ...($filing->isFiled() ? ['already_filed'] : []),
            ...($form === null ? [] : FilingWords::whyNotUsable($form, (int) $filing->authority_id, $filing->period_to->toDateString())),
        ];

        if ($problems !== []) {
            return $problems;
        }

        return DB::transaction(function () use ($filing, $form, $by): array {
            FilingHeld::now($filing);

            if ($filing->isFiled()) {
                return ['already_filed'];
            }

            $was = $filing->form_definition_id;
            $filing->forceFill([
                'form_definition_id' => $form?->id,
                'form_code' => $form?->code ?? $filing->form_code,
                'prepared_by' => $filing->preparers($by),
            ])->save();
            $filing->setRelation('form', $form);

            $this->audit->log(self::FORM_CHANGED, $filing, [
                'from' => $was === null ? null : (int) $was,
                'to' => $form === null ? null : (int) $form->id,
                ...$this->backToDraft($filing, $by, 'form_changed'),
            ], actor: $by, companyId: $filing->book()->companyId);

            return [];
        });
    }

    /**
     * What a person types into the fields that nothing here can work out. An empty one is cleared.
     *
     * On a return of own books the figures their entries do not say are among them.
     *
     * @param  array<string, mixed>  $answers
     * @return list<string>
     */
    public function answer(LegalFiling $filing, array $answers, User $by): array
    {
        if ($filing->isFiled()) {
            return ['already_filed'];
        }

        $fields = [];

        foreach ($filing->form->fields ?? [] as $row) {
            $field = FormField::read($row);

            if ($field->source === FormField::ANSWER) {
                $fields[$field->key] = $field;
            }
        }

        foreach ($this->contents->of($filing)->asks as $line) {
            $fields[$line->key] = FormField::read(['key' => $line->key, 'type' => $line->type, 'source' => $line->source]);
        }

        $problems = [];
        // What was typed, a field each, null for one that was cleared.
        $typed = [];
        $figures = FilingContents::isOfOwnBooks($filing) ? array_column(array_filter(
            $this->contents->of($filing)->lines, static fn (FilingLine $line): bool => $line->source === FormField::FIGURE,
        ), null, 'key') : [];

        foreach ($answers as $key => $value) {
            $field = $fields[$key] ?? null;
            $figure = $figures[$key] ?? null;
            $said = is_scalar($value) ? trim((string) $value) : '';

            if ($field === null && $figure === null) {
                $problems[] = 'answer_unknown:'.$key;
            } elseif ($said === '') {
                $typed[$key] = null;
            } elseif ($field === null && $figure !== null && ($why = self::whyNotTyped($figure, $filing)) !== null) {
                $problems[] = $why;
            } elseif (($read = $field === null ? self::amount($said, (string) ($figure?->currency ?? FilingContents::currencyOf($filing))) : self::readable($field->type, $said)) === null) {
                $problems[] = 'answer_not_readable:'.$key;
            } else {
                $typed[$key] = $read;
            }
        }

        if ($problems !== []) {
            return $problems;
        }

        return DB::transaction(function () use ($filing, $typed, $answers, $by): array {
            FilingHeld::now($filing);

            if ($filing->isFiled()) {
                return ['already_filed'];
            }

            // Over the answers as they are now, so that a field somebody else filled in meanwhile keeps their word.
            $were = $filing->answers;
            $kept = array_filter(array_replace($were, $typed), static fn (mixed $said): bool => $said !== null);
            ksort($were);
            ksort($kept);

            if ($kept === $were) {
                return [];
            }

            $filing->forceFill(['answers' => $kept, 'prepared_by' => $filing->preparers($by)])->save();

            $this->audit->log(self::ANSWERED, $filing, [
                // Which ones. What was typed can be anybody's private business and is on the filing.
                'fields' => array_keys($answers),
                ...$this->backToDraft($filing, $by, 'answers_changed'),
            ], actor: $by, companyId: $filing->book()->companyId);

            return [];
        });
    }

    /**
     * Ask somebody to review the filing's document, or to approve it.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestStage(LegalFiling $filing, string $stage, User $by): array
    {
        if (! in_array($stage, FilingApproval::STAGES, true)) {
            throw new InvalidArgumentException("A filing has no stage called '{$stage}'.");
        }

        $problems = self::whyNotAsked($filing, $stage) ?: $this->readiness->problemsAsking($filing, $stage);

        if ($problems !== []) {
            return [null, $problems];
        }

        $document = FilingApproval::documentOf($filing);

        return DB::transaction(function () use ($filing, $stage, $document, $by): array {
            $moved = FilingHeld::now($filing);
            $problems = self::whyNotAsked($filing, $stage);
            $now = FilingApproval::documentOf($filing);

            // The books are read a second time only where somebody was quicker.
            if ($problems === [] && ($moved || $now?->id !== $document?->id)) {
                $problems = $this->readiness->problemsAsking($filing, $stage);
            }

            if ($problems !== [] || $now === null) {
                return [null, $problems ?: ['held_by_document']];
            }

            $document = $now;
            [$approval, $problems] = $this->approvals->request(
                operation: $stage,
                by: $by,
                payload: self::payloadFor($filing, $document),
                companyId: $filing->book()->companyId,
                legalEntityId: $filing->book()->entityId,
                subjectType: LegalFiling::class,
                subjectId: (int) $filing->id,
                subjectVersion: $document->content_sha256,
                idempotencyKey: 'filing:'.$filing->id.':'.$stage.':'.$document->id,
            );

            if ($approval === null) {
                return [null, $problems];
            }

            if ($stage === FilingApproval::REVIEW && $filing->status !== LegalFiling::IN_REVIEW) {
                $filing->forceFill(['status' => LegalFiling::IN_REVIEW])->save();
            }

            $this->audit->log(self::STAGE_REQUESTED, $filing, [
                'operation' => $stage,
                'approval_id' => (int) $approval->id,
                'document_id' => (int) $document->id,
                'status' => $filing->status,
            ], actor: $by, companyId: $filing->book()->companyId);

            return [$approval, []];
        });
    }

    /** @return list<string> */
    private static function whyNotAsked(LegalFiling $filing, string $stage): array
    {
        return array_values(array_filter([
            $filing->isFiled() ? 'already_filed' : null,
            FilingApproval::waiting($filing) !== null ? 'already_waiting' : null,
            $stage === FilingApproval::APPROVE && $filing->status !== LegalFiling::IN_REVIEW
                ? ($filing->status === LegalFiling::APPROVED ? 'already_approved' : 'not_in_review')
                : null,
        ]));
    }

    /**
     * Take a filing back to a draft because what it says has changed, or may no longer be relied on.
     *
     * @param  string  $because  one of a few fixed words, for the trail
     */
    public function sendBack(LegalFiling $filing, ?User $by, string $because): void
    {
        DB::transaction(function () use ($filing, $by, $because): void {
            FilingHeld::now($filing);
            $this->takeBack($filing, $by, $because);
        });
    }

    /**
     * Look again at a filing somebody reviewed or approved, and take it back to a draft where what
     * they looked at is no longer what the books say.
     *
     * Nobody is acting here, so a request that is waiting is left where it is: deciding it is
     * refused, and making another document closes it.
     */
    public function lapse(LegalFiling $filing): bool
    {
        if (! in_array($filing->status, [LegalFiling::IN_REVIEW, LegalFiling::APPROVED], true)) {
            return false;
        }

        $looked = FilingApproval::documentOf($filing)?->id;
        $holding = $this->readiness->of($filing)['holding'];

        if ($filing->status === LegalFiling::IN_REVIEW) {
            $holding = array_values(array_intersect($holding, FilingReadiness::BEFORE_REVIEW));
        }

        if ($holding === []) {
            return false;
        }

        return DB::transaction(function () use ($filing, $looked, $holding): bool {
            // What was looked at is not what stands there any more: the next look is of that.
            if (FilingHeld::now($filing) || FilingApproval::documentOf($filing)?->id !== $looked) {
                return false;
            }

            $this->takeBack($filing, null, 'held_by_'.$holding[0]);

            return true;
        });
    }

    /** Of a filing that is held. One that has been handed in stays as it is. */
    private function takeBack(LegalFiling $filing, ?User $by, string $because): void
    {
        $moved = $filing->isFiled() ? [] : $this->backToDraft($filing, $by, $because);

        if ($moved !== []) {
            $this->audit->log(self::RETURNED, $filing, [...$moved, 'because' => $because], actor: $by, companyId: $filing->book()->companyId);
        }
    }

    /**
     * Another version of a filing that has been handed in. The earlier one stays exactly as it is.
     *
     * @return array{0: ?LegalFiling, 1: list<string>}
     */
    public function amend(LegalFiling $filing, string $reason, User $by): array
    {
        return DB::transaction(function () use ($filing, $reason, $by): array {
            // Two who amend one filing meet here, and the second finds what the first opened.
            FilingHeld::now($filing);

            return $this->amendHeld($filing, $reason, $by);
        });
    }

    /** @return array{0: ?LegalFiling, 1: list<string>} */
    private function amendHeld(LegalFiling $filing, string $reason, User $by): array
    {
        $problems = array_values(array_filter([
            $filing->isFiled() ? null : 'not_filed_yet',
            $filing->amendment()->exists() ? 'already_amended' : null,
            trim($reason) === '' ? 'reason_not_given' : null,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        // A form that has been withdrawn since is not carried over. The amendment is made on one
        // that is in use, and which one is for a person to say.
        $form = $filing->form;
        $keeps = $form !== null && FilingWords::whyNotUsable($form, (int) $filing->authority_id, $filing->period_to->toDateString()) === [];

        $next = LegalFiling::query()->create([
            ...$filing->only(['legal_entity_id', 'company_id', 'jurisdiction_id', 'authority_id', 'legal_obligation_id', 'form_code', 'answers']),
            'form_definition_id' => $keeps ? $form->id : null,
            'period_from' => $filing->period_from->toDateString(),
            'period_to' => $filing->period_to->toDateString(),
            'status' => LegalFiling::DRAFT,
            'version' => $filing->version + 1,
            'supersedes_id' => $filing->id,
            'amendment_reason' => trim($reason),
            'created_by' => $by->id,
            'prepared_by' => [(int) $by->id],
        ]);

        $this->audit->log(self::AMENDED, $next, [
            'supersedes_id' => (int) $filing->id,
            'version' => (int) $next->version,
        ], actor: $by, companyId: $filing->book()->companyId);

        return [$next, []];
    }

    /**
     * What a signature on a filing is a signature on. No amounts: whoever may see the request and
     * not the figures learns none of them from it, and the document has them all.
     *
     * @return array<string, mixed>
     */
    public static function payloadFor(LegalFiling $filing, LegalFilingArtifact $document): array
    {
        return [
            'filing_id' => (int) $filing->id,
            'version' => (int) $filing->version,
            'authority_id' => (int) $filing->authority_id,
            'legal_entity_id' => (int) $filing->legal_entity_id,
            // None where the books are the entity's own.
            'company_id' => $filing->book()->companyId,
            'period_from' => $filing->period_from->toDateString(),
            'period_to' => $filing->period_to->toDateString(),
            'form' => $filing->form === null ? $filing->form_code : $filing->form->code.' '.$filing->form->version,
            'document_id' => (int) $document->id,
            'format' => (string) $document->format,
            'content_sha256' => (string) $document->content_sha256,
            'figures_digest' => (string) $document->figures_digest,
        ];
    }

    /** @return array{0: ?Book, 1: list<string>} */
    private function bookOf(LegalEntity $entity, ?int $named): array
    {
        if ($entity->isPlanned()) {
            return [null, ['entity_is_planned']];
        }

        $books = EntityBooks::verifiedCompanies($entity);

        // Not on Odoo: the return is of the books it keeps itself.
        if ($books === []) {
            return $named === null ? [Book::ofEntity($entity), []] : [null, ['unknown:company']];
        }

        $book = $named ?? $books[0];

        return match (true) {
            $named === null && count($books) > 1 => [null, ['name_the_books']],
            ! in_array($book, $books, true), ! $this->companies->isGranted($book) => [null, ['unknown:company']],
            // It would be opened out of sight of whoever opened it.
            ! in_array($book, $this->companies->ids(), true) => [null, ['company_not_chosen']],
            default => [Book::ofCompany($book), []],
        };
    }

    /**
     * Nothing asked about the filing as it was is still being asked, and it is a draft again.
     *
     * @return array<string, mixed> what to add to the entry in the trail
     */
    private function backToDraft(LegalFiling $filing, ?User $by, string $because): array
    {
        if ($by !== null) {
            FilingApproval::closeWaiting($filing, $this->approvals, $by, $because);
        }

        if ($filing->status === LegalFiling::DRAFT) {
            return [];
        }

        $was = $filing->status;
        $filing->forceFill(['status' => LegalFiling::DRAFT])->save();

        return ['status' => ['from' => $was, 'to' => LegalFiling::DRAFT]];
    }

    /** Why a figure of own books is not typed: their entries say it, or nobody said what the books are kept in. */
    private static function whyNotTyped(FilingLine $figure, LegalFiling $filing): ?string
    {
        return match (true) {
            ! $figure->mayBeTyped => 'not_typed_here:'.$figure->key,
            $figure->currency === null && FilingContents::currencyOf($filing) === null => 'currency_not_said',
            default => null,
        };
    }

    /** An amount as it is kept, or null where it is none or has more decimals than its currency. */
    private static function amount(string $value, string $currency): ?string
    {
        $read = self::readable(FormField::MONEY, $value);

        return $read !== null && BigDecimal::of($read)->strippedOfTrailingZeros()->getScale() <= CurrencyPrecision::for($currency) ? $read : null;
    }

    /** The answer as it is kept, or null where it is not of the field's kind. */
    private static function readable(string $type, string $value): ?string
    {
        if (mb_strlen($value) > 2000) {
            return null;
        }

        if ($type === 'date') {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d') ? $value : null;
        }

        if (! in_array($type, [FormField::MONEY, 'number'], true)) {
            return $value;
        }

        try {
            return preg_match('/^-?\d{1,18}(\.\d{1,6})?$/', $value) === 1 ? (string) BigDecimal::of($value) : null;
        } catch (MathException) {
            return null;
        }
    }

    private static function textOrNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
