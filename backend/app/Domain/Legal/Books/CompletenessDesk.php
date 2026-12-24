<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Derived\OwnBooks;
use App\Models\Approval;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalBookAttestation;
use App\Models\LegalBookBalance;
use App\Models\LegalBookExpectation;
use App\Models\LegalBookGap;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * What people put on record about whether the books kept here are complete: what to expect, what a paper
 * says an account held, what is missing, and that a month is all there.
 *
 * Nothing of it changes an entry or a figure. What it comes to is worked out by {@see Completeness}.
 */
final class CompletenessDesk
{
    use WritesToOneEntity;

    public function __construct(private readonly LegalEntityContext $entities, private readonly ApprovalGate $gate) {}

    /**
     * @param  array<string, mixed>  $input  kind, code, name, every_months, from (as `2026-03`)
     * @return array{0: ?LegalBookExpectation, 1: list<string>}
     */
    public function expect(int $entityId, array $input, User $by): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($input, $by): array {
            [$code, $name] = self::account($entity, $input);
            $from = self::month($input['from'] ?? null);
            $every = is_numeric($input['every_months'] ?? null) ? (int) $input['every_months'] : 1;
            $kind = $input['kind'] ?? null;

            $problems = array_values(array_filter([
                in_array($kind, LegalBookExpectation::KINDS, true) ? null : 'missing:kind',
                $name === null ? 'missing:name' : null,
                $from === null ? 'not_a_month:from' : null,
                $every < 1 || $every > 12 ? 'between_one_and_twelve:every_months' : null,
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $stands = LegalBookExpectation::query()->where('legal_entity_id', $entity->id)->where('kind', $kind)->whereNull('ended_at')->get()
                ->contains(static fn (LegalBookExpectation $one): bool => AccountsClosed::nameOf($one->account_code, $one->account_name) === AccountsClosed::nameOf($code, $name));

            return $stands ? [null, ['expected_already:name']] : [LegalBookExpectation::query()->create([
                'legal_entity_id' => $entity->id, 'kind' => $kind, 'account_code' => $code, 'account_name' => $name, 'every_months' => $every,
                'first_month' => $from->toDateString(), 'said_by' => $by->id, 'said_at' => now(),
            ]), []];
        });
    }

    /**
     * Expect it no longer after a month, or not at all where it was a mistake. Why stays on record.
     *
     * @return array{0: ?LegalBookExpectation, 1: list<string>}
     */
    public function expectNoLonger(int $entityId, int $id, mixed $lastMonth, ?string $because, User $by): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($id, $lastMonth, $because, $by): array {
            $one = LegalBookExpectation::query()->where('legal_entity_id', $entity->id)->find($id);
            $last = self::month($lastMonth);
            $problem = match (true) {
                $one === null => 'unknown:record',
                $one->ended_at !== null => 'already_ended:last_month',
                self::isBlank($because) => 'missing:reason',
                ! self::isBlank($lastMonth) && $last === null => 'not_a_month:last_month',
                $last !== null && $last->lessThan($one->first_month) => 'before_it_began:last_month',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            $one->forceFill(['last_month' => $last?->toDateString(), 'ended_by' => $by->id, 'ended_at' => now(), 'ended_because' => trim((string) $because)])->save();

            return [$one, []];
        });
    }

    /**
     * What a paper says an account held at the end of a month.
     *
     * @param  array<string, mixed>  $input  code, name, month, amount, side, currency, evidence_document_id
     * @return array{0: ?LegalBookBalance, 1: list<string>}
     */
    public function show(int $entityId, array $input, User $by): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($input, $by): array {
            [$code, $name] = self::account($entity, $input);
            $month = self::month($input['month'] ?? null);
            $end = $month?->endOfMonth();
            $currency = strtoupper(trim((string) ($input['currency'] ?? OwnBooks::currencyOf($entity) ?? '')));
            $amount = self::amount($input['amount'] ?? null);
            $side = $input['side'] ?? 'debit';
            $paper = is_numeric($input['evidence_document_id'] ?? null) ? (int) $input['evidence_document_id'] : null;

            $problems = array_values(array_filter([
                $name === null ? 'missing:name' : null,
                match (true) {
                    $month === null => 'not_a_month:month',
                    $end->toDateString() >= (new EntityClock)->date($entity)->toDateString() => 'that_month_is_not_over:month',
                    default => null,
                },
                preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? null : 'missing:currency',
                $amount === null ? 'not_an_amount:amount' : null,
                in_array($side, ['debit', 'credit'], true) ? null : 'missing:side',
                match (true) {
                    $paper === null => 'missing:evidence_document_id',
                    ! LegalDocument::query()->openToWhoeverAsks()->where('legal_entity_id', $entity->id)->whereKey($paper)->exists() => 'unknown:evidence_document_id',
                    default => null,
                },
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $stands = LegalBookBalance::query()->where('legal_entity_id', $entity->id)->whereNull('withdrawn_at')->whereDate('on_day', $end->toDateString())->get()
                ->contains(static fn (LegalBookBalance $one): bool => AccountsClosed::nameOf($one->account_code, $one->account_name) === AccountsClosed::nameOf($code, $name));

            return $stands ? [null, ['shown_already:month']] : [LegalBookBalance::query()->create([
                'legal_entity_id' => $entity->id, 'account_code' => $code, 'account_name' => $name, 'on_day' => $end->toDateString(),
                'amount' => (string) ($side === 'credit' ? $amount->negated() : $amount), 'currency' => $currency,
                'evidence_document_id' => $paper, 'entered_by' => $by->id, 'entered_at' => now(),
            ]), []];
        });
    }

    /** @return array{0: ?LegalBookBalance, 1: list<string>} */
    public function takeBack(int $entityId, int $id, ?string $because, User $by): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($id, $because, $by): array {
            $one = LegalBookBalance::query()->where('legal_entity_id', $entity->id)->find($id);
            $problem = match (true) {
                $one === null => 'unknown:record',
                $one->withdrawn_at !== null => 'already_ended:reason',
                self::isBlank($because) => 'missing:reason',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            $one->forceFill(['withdrawn_by' => $by->id, 'withdrawn_at' => now(), 'withdrawn_because' => trim((string) $because)])->save();

            return [$one, []];
        });
    }

    /**
     * Name something a month is short of.
     *
     * @param  array<string, mixed>  $input  month, what, expectation_id or balance_id where it answers one
     * @return array{0: ?LegalBookGap, 1: list<string>}
     */
    public function openGap(int $entityId, array $input, User $by): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($input, $by): array {
            $month = self::month($input['month'] ?? null);
            $what = is_string($input['what'] ?? null) ? trim($input['what']) : '';
            $expectation = is_numeric($input['expectation_id'] ?? null) ? (int) $input['expectation_id'] : null;
            $balance = is_numeric($input['balance_id'] ?? null) ? (int) $input['balance_id'] : null;

            $problems = array_values(array_filter([
                $month === null ? 'not_a_month:month' : null,
                $what === '' ? 'missing:what' : null,
                $expectation !== null && ! LegalBookExpectation::query()->where('legal_entity_id', $entity->id)->whereKey($expectation)->exists() ? 'unknown:expectation_id' : null,
                $balance !== null && ! LegalBookBalance::query()->where('legal_entity_id', $entity->id)->whereKey($balance)->whereNull('withdrawn_at')->exists() ? 'unknown:balance_id' : null,
            ]));

            return $problems !== [] ? [null, $problems] : [LegalBookGap::query()->create([
                'legal_entity_id' => $entity->id, 'month' => $month->toDateString(), 'what' => $what, 'expectation_id' => $expectation, 'balance_id' => $balance,
                'opened_by' => $by->id, 'opened_at' => now(),
            ]), []];
        });
    }

    /** @return array{0: ?LegalBookGap, 1: list<string>} */
    public function settleGap(int $entityId, int $id, ?string $how, User $by): array
    {
        return $this->onGap($entityId, $id, static fn (LegalBookGap $gap): array => self::isBlank($how) ? ['missing:how']
            : ['settled_by' => $by->id, 'settled_at' => now(), 'settled_how' => trim((string) $how)]);
    }

    /**
     * Take a gap on: the month is known to be short of it and stands all the same. By somebody else than
     * whoever named it, with why, and to a day where it is only for a while.
     *
     * @return array{0: ?LegalBookGap, 1: list<string>}
     */
    public function acceptGap(int $entityId, int $id, ?string $because, ?string $until, User $by): array
    {
        $day = $until === null || trim($until) === '' ? null : self::day($until);

        return $this->onGap($entityId, $id, static fn (LegalBookGap $gap): array => match (true) {
            (int) $gap->opened_by === (int) $by->id => ['you_named_it:reason'],
            self::isBlank($because) => ['missing:reason'],
            ! self::isBlank($until) && $day === null => ['not_a_date:until'],
            $day !== null && $day->lessThan(CarbonImmutable::today()) => ['end_has_passed:until'],
            default => ['accepted_by' => $by->id, 'accepted_at' => now(), 'accepted_because' => trim((string) $because), 'accepted_until' => $day?->toDateString()],
        });
    }

    /**
     * Put a month to somebody who says that it is complete.
     *
     * @return array{0: ?LegalBookAttestation, 1: list<string>}
     */
    public function put(int $entityId, string $month, User $by): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($month, $by): array {
            $stands = self::standing($entity, $month);

            $problem = match (true) {
                $stands === null => 'not_a_month:month',
                $stands->state === MonthStanding::APPROVED => 'approved_already:month',
                ! $stands->mayBePut() => 'not_all_there:month',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            foreach (LegalBookAttestation::query()->where('legal_entity_id', $entity->id)->whereDate('month', $month.'-01')->whereNull('approved_at')->whereNull('withdrawn_at')->get() as $earlier) {
                if ($earlier->evidence_digest === $stands->digest && $earlier->approval?->status === Approval::PENDING) {
                    return [null, ['put_already:month']];
                }

                if ($earlier->approval_id !== null) {
                    $this->gate->supersede((int) $earlier->approval_id, $by);
                }

                $earlier->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $by->id])->save();
            }

            $word = LegalBookAttestation::query()->create([
                'legal_entity_id' => $entity->id, 'month' => $month.'-01', 'evidence_digest' => $stands->digest, 'asked_by' => $by->id, 'asked_at' => now(),
            ]);
            [$asked, $wrong] = $this->gate->request(
                ApprovalOperation::OWN_BOOKS_COMPLETE, $by,
                [
                    'attestation_id' => (int) $word->id, 'legal_entity_id' => (int) $entity->id,
                    'month_from' => $month.'-01', 'month_to' => CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString(),
                    'evidence_digest' => $stands->digest, 'gaps' => $stands->evidence['gaps_accepted'],
                    // What is taken on by saying yes is part of what is asked.
                    'taken_on' => array_column($stands->reasons, 'count', 'code'),
                ],
                legalEntityId: (int) $entity->id, subjectType: LegalBookAttestation::class, subjectId: (int) $word->id, subjectVersion: $stands->digest,
            );

            if ($asked === null) {
                throw new LogicException('The approval could not be asked for: '.implode(', ', $wrong));
            }

            $word->forceFill(['approval_id' => $asked->id])->save();

            return [$word->refresh(), []];
        });
    }

    /** @return list<string> why a yes to it cannot be given as things are now */
    public static function objections(LegalBookAttestation $word): array
    {
        $entity = LegalEntity::query()->findOrFail($word->legal_entity_id);
        $stands = self::standing($entity, $word->month->format('Y-m'));

        return match (true) {
            $word->withdrawn_at !== null || $word->approved_at !== null => ['not_the_next_state:month'],
            $stands === null || ! $stands->mayBePut() => ['not_all_there:month'],
            ! hash_equals($word->evidence_digest, $stands->digest) => ['changed_since_it_was_put:month'],
            default => [],
        };
    }

    public function decided(LegalBookAttestation $word, Approval $decision, User $by): void
    {
        if (! $decision->isApproved()) {
            $word->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'withdrawn_because' => $decision->decision_note])->save();

            return;
        }

        $this->gate->consume(ApprovalOperation::OWN_BOOKS_COMPLETE, (int) $decision->id, $by, (array) $decision->payload, sprintf('own_books_month:%d', $word->id));
        $word->forceFill(['approved_by' => $by->id, 'approved_at' => now()])->save();
    }

    /**
     * Take back a month that was said to be complete.
     *
     * @return array{0: ?LegalBookAttestation, 1: list<string>}
     */
    public function takeBackTheWord(int $entityId, string $month, ?string $because, User $by): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($month, $because, $by): array {
            $word = LegalBookAttestation::query()->where('legal_entity_id', $entity->id)->whereDate('month', $month.'-01')->whereNotNull('approved_at')->whereNull('withdrawn_at')->orderByDesc('id')->first();
            $problem = $word === null ? 'nobody_said_it:month' : (self::isBlank($because) ? 'missing:reason' : null);

            if ($problem !== null) {
                return [null, [$problem]];
            }

            $word->forceFill(['withdrawn_by' => $by->id, 'withdrawn_at' => now(), 'withdrawn_because' => trim((string) $because)])->save();

            return [$word, []];
        });
    }

    /**
     * Everybody who had a hand in what a month rests on: who wrote its entries, showed its balances and
     * asked for the yes.
     *
     * @return list<int>
     */
    public static function behind(LegalBookAttestation $word): array
    {
        $entityId = (int) $word->legal_entity_id;
        [$from, $to] = [$word->month->toDateString(), $word->month->endOfMonth()->toDateString()];
        $people = [(int) $word->asked_by];

        $records = LegalAccountingImport::query()->where('legal_entity_id', $entityId)->counts()->where(static fn ($some) => $some
            ->whereIn('id', LegalAccountingEntry::query()->where('legal_entity_id', $entityId)->whereBetween('entry_date', [$from, $to])->select('legal_accounting_import_id'))
            ->orWhere(static fn ($quiet) => $quiet->where('kind', LegalAccountingImport::NOTHING_BOOKED)->whereDate('covers_from', '<=', $to)->whereDate('covers_to', '>=', $from)))
            // Who prepared what was there before the rule is as it was recorded then, and they are kept from it too.
            ->get(['id', 'read_by', 'prepared_by', 'worked_on_by']);

        foreach ($records as $record) {
            $people = [...$people, ...$record->workers()];
        }

        $shown = LegalBookBalance::query()->where('legal_entity_id', $entityId)->whereNull('withdrawn_at')->whereDate('on_day', $to)->pluck('entered_by')->all();

        return array_values(array_unique(array_map(intval(...), array_filter([...$people, ...$shown]))));
    }

    public static function standing(LegalEntity $entity, string $month): ?MonthStanding
    {
        $first = self::month($month);

        return $first === null ? null : Completeness::of($entity, $first->toDateString(), $first->endOfMonth()->toDateString())[0] ?? null;
    }

    /**
     * The account somebody named, spelled as the books have it where it is in them already.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?string, 1: ?string}
     */
    private static function account(LegalEntity $entity, array $input): array
    {
        $code = self::isBlank($input['code'] ?? null) ? null : trim((string) $input['code']);
        $name = self::isBlank($input['name'] ?? null) ? null : trim((string) $input['name']);

        $here = LegalAccountingEntry::query()->accepted()->where('legal_accounting_entries.legal_entity_id', $entity->id)
            ->when($code !== null, static fn ($some) => $some->where('account_code', $code), static fn ($some) => $some->whereNull('account_code')->where(DB::raw('lower(account_name)'), mb_strtolower((string) $name)))
            ->orderByDesc('legal_accounting_entries.id')->value('account_name');

        return [$code, $here ?? $name];
    }

    private static function month(mixed $said): ?CarbonImmutable
    {
        return is_string($said) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $said) === 1 ? CarbonImmutable::parse($said.'-01') : null;
    }

    private static function day(string $said): ?CarbonImmutable
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', trim($said), $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? CarbonImmutable::parse(trim($said)) : null;
    }

    /** An account can hold nothing, and that is a balance too. */
    private static function amount(mixed $said): ?BigDecimal
    {
        $said = is_scalar($said) ? trim((string) $said) : '';

        return $said === '' ? null : (preg_match('/^-?0+(\.0+)?$/D', $said) === 1 ? BigDecimal::zero() : EntriesFile::amount($said));
    }

    private static function isBlank(mixed $said): bool
    {
        return ! is_scalar($said) || trim((string) $said) === '';
    }

    /**
     * @param  \Closure(LegalBookGap): array<int|string, mixed>  $change  what to write, or a list of what is wrong
     * @return array{0: ?LegalBookGap, 1: list<string>}
     */
    private function onGap(int $entityId, int $id, \Closure $change): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($id, $change): array {
            $gap = LegalBookGap::query()->where('legal_entity_id', $entity->id)->find($id);

            if ($gap === null || $gap->settled_at !== null) {
                return [null, [$gap === null ? 'unknown:record' : 'already_ended:reason']];
            }

            $with = $change($gap);

            if (array_is_list($with)) {
                return [null, $with];
            }

            $gap->forceFill($with)->save();

            return [$gap, []];
        });
    }
}
