<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\ChangeLog;
use App\Domain\Legal\Profile\FactRegister;
use App\Domain\Legal\Profile\Statement;
use App\Models\Jurisdiction;
use App\Models\LegalBankOpening;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityFact;
use App\Models\LegalGovernanceAct;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Asking a bank for an account, and what the bank answered.
 *
 * Only an answer that opens one puts an account on the company's record, and it goes there as the
 * protected fact every other account is. A refusal keeps its reason and leaves no account behind.
 */
final class BankOpenings
{
    /** What each state can turn into. An answer is final: asking again is another request. */
    private const NEXT = [
        LegalBankOpening::REQUESTED => [LegalBankOpening::IN_REVIEW, LegalBankOpening::OPENED, LegalBankOpening::REFUSED, LegalBankOpening::WITHDRAWN],
        LegalBankOpening::IN_REVIEW => [LegalBankOpening::OPENED, LegalBankOpening::REFUSED, LegalBankOpening::WITHDRAWN],
    ];

    /** More papers than this is a mistake in the form and not a bank's list. */
    private const LONGEST_LIST = 60;

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly FactRegister $facts,
        private readonly ChangeLog $changes = new ChangeLog,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalBankOpening, 1: list<string>}
     */
    public function request(int $entityId, array $input, User $by): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($input, $by): array {
            $given = ['requested_on' => (new EntityClock)->today($entity)->toDateString(), 'checklist' => [], ...self::tidy($input)];
            $problems = [
                ...$this->problemsWith($entity, $given, whole: true),
                ...($entity->status === 'dissolved' ? ['this_company_is_already_dissolved:status'] : []),
            ];

            if ($problems !== []) {
                return [null, $problems];
            }

            /** @var LegalBankOpening $opening */
            $opening = LegalBankOpening::query()->create([
                ...$given, 'legal_entity_id' => $entity->id, 'status' => LegalBankOpening::REQUESTED, 'created_by' => $by->id,
            ]);
            $this->remember($entity, $opening, null, (string) $given['requested_on'], null, $by);

            return [$opening->refresh(), []];
        });
    }

    /**
     * What the request says, while the bank has not answered it.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalBankOpening, 1: list<string>}
     */
    public function change(int $entityId, int $openingId, array $input, User $by): array
    {
        return $this->onOpening($entityId, $openingId, function (LegalEntity $entity, LegalBankOpening $opening) use ($input): array {
            $given = self::tidy($input);
            $problems = $this->problemsWith($entity, $given, whole: false, existing: $opening);

            if ($problems !== []) {
                return [null, $problems];
            }

            $opening->fill($given)->save();

            return [$opening->refresh(), []];
        });
    }

    /**
     * Where the request has got to.
     *
     * @param  array<string, mixed>  $input  status, on, reason, and `account` where the bank opened one
     * @return array{0: ?LegalBankOpening, 1: list<string>}
     */
    public function move(int $entityId, int $openingId, array $input, User $by): array
    {
        return $this->onOpening($entityId, $openingId, function (LegalEntity $entity, LegalBankOpening $opening) use ($input, $by): array {
            $to = is_string($input['status'] ?? null) ? $input['status'] : '';
            $on = is_string($input['on'] ?? null) && trim($input['on']) !== '' ? trim($input['on']) : (new EntityClock)->today($entity)->toDateString();
            $reason = is_string($input['reason'] ?? null) && trim($input['reason']) !== '' ? trim($input['reason']) : null;
            $since = ($opening->review_started_on ?? $opening->requested_on)->toDateString();
            $problems = array_values(array_filter([
                in_array($to, LegalBankOpening::STATUSES, true) ? null : 'unknown:status',
                in_array($to, self::NEXT[$opening->status] ?? [], true) || ! in_array($to, LegalBankOpening::STATUSES, true) ? null : 'not_the_next_state:status',
                ! Statement::isDate($on) ? 'not_a_date:on' : null,
                Statement::isDate($on) && (new EntityClock)->isYetToCome($entity, $on) ? 'not_yet:on' : null,
                Statement::isDate($on) && $on < $since ? 'out_of_order:on' : null,
                in_array($to, [LegalBankOpening::REFUSED, LegalBankOpening::WITHDRAWN], true) && $reason === null ? 'missing:reason' : null,
                // The request keeps why it ended. What is said here before that would be kept nowhere.
                $to === LegalBankOpening::IN_REVIEW && $reason !== null ? 'nothing_is_decided_yet:reason' : null,
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $account = null;

            if ($to === LegalBankOpening::OPENED) {
                [$account, $problems] = $this->accountFrom($entity, $opening, $input, $on, $by);

                if ($account === null) {
                    return [null, $problems];
                }
            }

            $before = (string) $opening->status;
            $opening->forceFill([
                'status' => $to,
                ...($to === LegalBankOpening::IN_REVIEW ? ['review_started_on' => $on] : ['decided_on' => $on, 'decision_reason' => $reason]),
                'legal_entity_fact_id' => $account?->id,
            ])->save();
            $this->remember($entity, $opening, $before, $on, $reason, $by);

            return [$opening->refresh(), []];
        });
    }

    /**
     * The account the bank opened, written where every account is.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalEntityFact, 1: list<string>}
     */
    private function accountFrom(LegalEntity $entity, LegalBankOpening $opening, array $input, string $on, User $by): array
    {
        $value = is_array($input['account'] ?? null) ? $input['account'] : [];
        $value += array_filter(['bank_name' => $opening->bank_name, 'currency' => $opening->currency], static fn (mixed $said): bool => $said !== null);

        [$fact, $problems] = $this->facts->record((int) $entity->id, LegalFactKey::BANK_ACCOUNT, $value, new Statement(
            effectiveOn: $on,
            sourceNote: is_string($input['source_note'] ?? null) && trim($input['source_note']) !== '' ? trim($input['source_note']) : null,
            evidenceDocumentId: is_numeric($input['evidence_document_id'] ?? null) ? (int) $input['evidence_document_id'] : null,
            causedByActId: $opening->caused_by_act_id === null ? null : (int) $opening->caused_by_act_id,
            dateField: 'on',
        ), $by);

        return [$fact, $problems];
    }

    /**
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private function problemsWith(LegalEntity $entity, array $given, bool $whole, ?LegalBankOpening $existing = null): array
    {
        $problems = [];

        foreach (['bank_name', 'jurisdiction_id', 'requested_on'] as $field) {
            if (($whole || array_key_exists($field, $given)) && ($given[$field] ?? null) === null) {
                $problems[] = 'missing:'.$field;
            }
        }

        if (($given['jurisdiction_id'] ?? null) !== null && ! Jurisdiction::query()->whereKey($given['jurisdiction_id'])->exists()) {
            $problems[] = 'unknown:jurisdiction_id';
        }

        if (($given['currency'] ?? null) !== null && preg_match('/^[A-Z]{3}$/D', (string) $given['currency']) !== 1) {
            $problems[] = 'malformed:currency';
        }

        $asked = $given['requested_on'] ?? null;

        if ($asked !== null) {
            $problems = [...$problems, ...match (true) {
                ! Statement::isDate((string) $asked) => ['not_a_date:requested_on'],
                (new EntityClock)->isYetToCome($entity, (string) $asked) => ['not_yet:requested_on'],
                $existing?->review_started_on !== null && $asked > $existing->review_started_on->toDateString() => ['out_of_order:requested_on'],
                default => [],
            }];
        }

        if (($given['caused_by_act_id'] ?? null) !== null) {
            $act = LegalGovernanceAct::query()->where('legal_entity_id', $entity->id)->whereKey($given['caused_by_act_id'])->first();
            $problems = [...$problems, ...match (true) {
                $act === null => ['unknown:caused_by_act_id'],
                $act->kind !== GovernanceActKind::BANK_ACCOUNT_OPENING => ['that_decision_cannot_cause_this:caused_by_act_id'],
                $act->record_state !== LegalGovernanceAct::RECORDED => ['act_is_not_recorded:caused_by_act_id'],
                default => [],
            }];
        }

        return [...$problems, ...(array_key_exists('checklist', $given) ? $this->listProblems($entity, $given['checklist'], (array) $existing?->checklist) : [])];
    }

    /**
     * What the bank asked to see. Each line is what the bank called it, and our paper where we have it.
     *
     * @param  array<int, mixed>  $before  the list as it stands. It is sent back whole, whichever line was changed.
     * @return list<string>
     */
    private function listProblems(LegalEntity $entity, mixed $list, array $before): array
    {
        if (! is_array($list) || ! array_is_list($list)) {
            return ['not_a_list:checklist'];
        }

        if (count($list) > self::LONGEST_LIST) {
            return ['too_many:checklist'];
        }

        $papers = [];

        foreach ($list as $line) {
            $what = is_array($line) ? ($line['what'] ?? null) : null;
            $sent = is_array($line) ? ($line['sent_on'] ?? null) : null;

            if (! is_string($what) || trim($what) === '' || mb_strlen($what) > 200
                || ($sent !== null && (! is_string($sent) || ! Statement::isDate($sent)))
                || array_diff(array_keys($line), ['what', 'document_id', 'sent_on']) !== []) {
                return ['a_row_is_not_whole:checklist'];
            }

            if (($line['document_id'] ?? null) !== null) {
                $papers[] = is_numeric($line['document_id']) ? (int) $line['document_id'] : 0;
            }
        }

        $papers = array_unique($papers);

        return $papers === [] || LegalDocument::query()->openToWhoeverAsks(array_column($before, 'document_id'))
            ->where('legal_entity_id', $entity->id)->whereIn('id', $papers)->count() === count($papers)
            ? []
            : ['unknown:checklist'];
    }

    private function remember(LegalEntity $entity, LegalBankOpening $opening, ?string $before, string $on, ?string $reason, User $by): void
    {
        $this->changes->write(
            // Which bank is in the row and not here: a history anybody may read says that a request
            // moved, and not whose door it was at.
            $entity, LegalEntityChange::BANK_OPENING, (int) $opening->id, null,
            $before === null ? LegalEntityChange::RECORDED : LegalEntityChange::CHANGED,
            new Statement($on, sourceNote: $reason, causedByActId: $opening->caused_by_act_id === null ? null : (int) $opening->caused_by_act_id),
            $by, material: false,
            before: $before === null ? [] : ['status' => $before],
            after: ['status' => (string) $opening->status],
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function tidy(array $input): array
    {
        $given = [];

        foreach (['bank_name', 'purpose', 'currency', 'requested_on'] as $field) {
            if (array_key_exists($field, $input)) {
                $text = is_string($input[$field]) ? trim($input[$field]) : '';
                $given[$field] = $text === '' ? null : ($field === 'currency' ? mb_strtoupper($text) : $text);
            }
        }

        foreach (['jurisdiction_id', 'caused_by_act_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $given[$field] = match (true) {
                    $input[$field] === null, $input[$field] === '' => null,
                    // A word names nothing, and the writer is told so.
                    default => is_numeric($input[$field]) ? (int) $input[$field] : 0,
                };
            }
        }

        if (array_key_exists('checklist', $input)) {
            $given['checklist'] = $input['checklist'] ?? [];
        }

        return $given;
    }

    /**
     * @param  Closure(LegalEntity): array{0: ?LegalBankOpening, 1: list<string>}  $work
     * @return array{0: ?LegalBankOpening, 1: list<string>}
     */
    private function onEntity(int $entityId, Closure $work): array
    {
        if (! $this->entities->allows($entityId)) {
            return [null, ['unknown:legal_entity']];
        }

        return DB::transaction(static function () use ($entityId, $work): array {
            $entity = LegalEntity::query()->whereKey($entityId)->lockForUpdate()->first();

            return $entity instanceof LegalEntity ? $work($entity) : [null, ['unknown:legal_entity']];
        });
    }

    /**
     * @param  Closure(LegalEntity, LegalBankOpening): array{0: ?LegalBankOpening, 1: list<string>}  $work
     * @return array{0: ?LegalBankOpening, 1: list<string>}
     */
    private function onOpening(int $entityId, int $openingId, Closure $work): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($openingId, $work): array {
            $opening = LegalBankOpening::query()->where('legal_entity_id', $entity->id)->whereKey($openingId)->first();

            return match (true) {
                $opening === null => [null, ['unknown:record']],
                $opening->isAnswered() => [null, ['the_bank_has_answered:status']],
                default => $work($entity, $opening),
            };
        });
    }
}
