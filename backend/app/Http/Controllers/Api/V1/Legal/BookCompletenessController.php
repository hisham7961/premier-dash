<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Books\Completeness;
use App\Domain\Legal\Books\CompletenessDesk;
use App\Domain\Legal\Books\MonthStanding;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityClock;
use App\Http\Support\OwnBooksDoor;
use App\Http\Support\Words;
use App\Models\LegalBookAttestation;
use App\Models\LegalBookBalance;
use App\Models\LegalBookExpectation;
use App\Models\LegalBookGap;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * How far the books a company keeps here are known to be complete, month by month, and what people put on
 * record about it.
 *
 * Whoever prepares notes what a paper shows and what is missing, whoever reviews puts a month forward, and
 * whoever approves says that it is complete. What an account holds is told to whoever may read these books.
 */
final class BookCompletenessController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_books';

    public function __construct(AuditLogger $audit, private readonly CompletenessDesk $desk, private readonly ApprovalGate $gate)
    {
        parent::__construct($audit);
    }

    /** One year of them, with what is expected and what the earlier months would suggest. */
    public function index(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        $reader = $this->actor($request);
        OwnBooksDoor::demandAny($reader, $entity);
        $rights = OwnBooksDoor::rights($reader, $entity);

        // That a month holds nothing or falls short is a fact about the books. Whoever only writes is told of
        // what they enter, and not how the whole stands.
        if (! self::seesTheState($reader, $owner)) {
            OwnBooksDoor::demand($reader, Permissions::BOOKS_VIEW_STATEMENTS, $entity);
        }

        $today = (new EntityClock)->date($owner);
        $years = OwnBooks::years($owner, $today);
        $asked = $request->integer('year');
        $year = in_array($asked, $years, true) ? $asked : $years[0];
        $names = $this->namesFor($reader, $entity);
        $end = min($year.'-12-31', $today->endOfMonth()->toDateString());
        $months = $year.'-01-01' > $end || ($owner->isPlanned() && ! OwnBooks::areKept($owner)) ? [] : Completeness::of($owner, $year.'-01-01', $end);
        $words = LegalBookAttestation::query()->with(['askedBy', 'approvedBy', 'approval'])->where('legal_entity_id', $entity)->whereNull('withdrawn_at')->whereYear('month', $year)->orderBy('id')->get()
            ->keyBy(static fn (LegalBookAttestation $one): string => $one->month->format('Y-m'));

        return response()->json([
            'data' => array_map(static fn (MonthStanding $one): array => self::month($one, $words->get($one->month), $rights, $names), array_reverse($months)),
            'meta' => [
                'year' => $year, 'years' => $years,
                'together' => self::state(Completeness::together($months)),
                'states' => array_map(self::state(...), MonthStanding::STATES),
                'rights' => $rights,
                'expected' => LegalBookExpectation::query()->with('saidBy')->where('legal_entity_id', $entity)->whereNull('ended_at')->orderBy('account_name')->get()
                    ->filter(static fn (LegalBookExpectation $one): bool => $names($one->account_code, $one->account_name))
                    ->map(self::expectation(...))->values()->all(),
                'proposed' => ! $rights['prepare'] && ! $rights['review'] ? [] : array_values(array_filter(
                    Completeness::proposed($owner, $today), static fn (array $one): bool => $names($one['code'], $one['name']),
                )),
                'currency' => OwnBooks::currencyOf($owner),
                ...EntityEntriesController::accountsFor($reader, $owner),
            ],
        ]);
    }

    /** What one month rests on, and what it is short of. */
    public function show(Request $request, int $entity, string $month): JsonResponse
    {
        $owner = $this->reach($entity);
        $stands = $owner === null ? null : CompletenessDesk::standing($owner, $month);

        if ($owner === null || $stands === null) {
            return $this->notFound();
        }

        $reader = $this->actor($request);
        OwnBooksDoor::demandAny($reader, $entity);
        $rights = OwnBooksDoor::rights($reader, $entity);
        $seesState = self::seesTheState($reader, $owner);
        $seesAmounts = OwnBooksDoor::whyNotTheEntries($reader, $owner) === null || $rights['review'] || $rights['approve'];
        $names = $this->namesFor($reader, $entity);
        $records = $this->records($request);
        $today = (new EntityClock)->date($owner)->toDateString();
        $first = CarbonImmutable::parse($month.'-01');

        $balances = LegalBookBalance::query()->with(['enteredBy', 'evidenceDocument.'.LegalDocument::FILED_UNDER])->where('legal_entity_id', $entity)->whereNull('withdrawn_at')
            ->whereDate('on_day', $first->endOfMonth()->toDateString())->orderBy('account_name')->get()
            ->filter(static fn (LegalBookBalance $one): bool => $names($one->account_code, $one->account_name)
                && ($seesAmounts || (int) $one->entered_by === (int) $reader->id));
        $gaps = LegalBookGap::query()->with(['openedBy', 'settledBy', 'acceptedBy'])->where('legal_entity_id', $entity)->whereDate('month', $first->toDateString())->orderBy('id')->get()
            ->filter(static fn (LegalBookGap $gap): bool => $seesState || (int) $gap->opened_by === (int) $reader->id);
        $word = LegalBookAttestation::query()->with(['askedBy', 'approvedBy', 'approval'])->where('legal_entity_id', $entity)->whereDate('month', $first->toDateString())->whereNull('withdrawn_at')->orderByDesc('id')->first();
        $found = collect($stands->items)->where('what', 'shown')->keyBy('id');

        return response()->json(['data' => [
            ...($seesState ? self::month($stands, $word, $rights, $names, $reader) : ['month' => $month, 'state' => null]),
            'items' => ! $seesState ? [] : array_values(array_map(static fn (array $item): array => array_diff_key($item, ['account' => 1, 'off' => 1]), array_filter(
                $stands->items, static fn (array $item): bool => $item['what'] !== 'shown' && $names($item['code'], $item['name']),
            ))),
            'balances' => $balances->map(static fn (LegalBookBalance $one): array => [
                'id' => (int) $one->id, 'code' => $one->account_code, 'name' => $one->account_name, 'on' => $one->on_day->toDateString(),
                'amount' => (string) BigDecimal::of((string) $one->amount)->abs(), 'side' => BigDecimal::of((string) $one->amount)->isNegative() ? 'credit' : 'debit', 'currency' => $one->currency,
                'agrees' => $seesAmounts ? $found[$one->id]['met'] ?? null : null,
                // How far off it is tells what the books hold, so it is told with them.
                'off_by' => $seesAmounts && ($found[$one->id]['met'] ?? true) === false ? (string) BigDecimal::of((string) $found[$one->id]['off'])->abs() : null,
                'entered_by' => $one->enteredBy?->name, 'document' => $records->paper($one->evidenceDocument),
            ])->values()->all(),
            'gaps' => $gaps->map(static fn (LegalBookGap $gap): array => self::gap($gap, $today))->values()->all(),
            'sees_amounts' => $seesAmounts,
        ]]);
    }

    public function expect(Request $request, int $entity): JsonResponse
    {
        return $this->doing($request, $entity, Permissions::BOOKS_REVIEW, 'legal.books.expectation_said',
            fn (User $by): array => $this->desk->expect($entity, $request->all(), $by), static fn (LegalBookExpectation $one): array => self::expectation($one->load('saidBy')), 201);
    }

    public function expectNoLonger(Request $request, int $entity, int $expectation): JsonResponse
    {
        return $this->onRow(LegalBookExpectation::class, $request, $entity, $expectation, Permissions::BOOKS_REVIEW, 'legal.books.expectation_ended',
            fn (User $by): array => $this->desk->expectNoLonger($entity, $expectation, $request->input('last_month'), $request->input('reason'), $by), static fn (LegalBookExpectation $one): array => self::expectation($one->load('saidBy')));
    }

    public function showBalance(Request $request, int $entity): JsonResponse
    {
        return $this->doing($request, $entity, Permissions::BOOKS_PREPARE, 'legal.books.balance_shown',
            fn (User $by): array => $this->desk->show($entity, $request->all(), $by), static fn (LegalBookBalance $one): array => ['id' => (int) $one->id, 'month' => $one->on_day->format('Y-m')], 201);
    }

    public function takeBackBalance(Request $request, int $entity, int $balance): JsonResponse
    {
        return $this->onRow(LegalBookBalance::class, $request, $entity, $balance, Permissions::BOOKS_PREPARE, 'legal.books.balance_taken_back',
            fn (User $by): array => $this->desk->takeBack($entity, $balance, $request->input('reason'), $by), static fn (LegalBookBalance $one): array => ['id' => (int) $one->id, 'month' => $one->on_day->format('Y-m')]);
    }

    public function openGap(Request $request, int $entity): JsonResponse
    {
        $actor = $this->actor($request);
        // Whoever finds it notes it, on either side of the work.
        $permission = OwnBooksDoor::may($actor, Permissions::BOOKS_REVIEW, $entity) ? Permissions::BOOKS_REVIEW : Permissions::BOOKS_PREPARE;

        return $this->doing($request, $entity, $permission, 'legal.books.gap_named',
            fn (User $by): array => $this->desk->openGap($entity, $request->all(), $by), $this->gapShown($entity), 201);
    }

    public function settleGap(Request $request, int $entity, int $gap): JsonResponse
    {
        return $this->onRow(LegalBookGap::class, $request, $entity, $gap, Permissions::BOOKS_REVIEW, 'legal.books.gap_settled',
            fn (User $by): array => $this->desk->settleGap($entity, $gap, $request->input('how'), $by), $this->gapShown($entity));
    }

    public function acceptGap(Request $request, int $entity, int $gap): JsonResponse
    {
        return $this->onRow(LegalBookGap::class, $request, $entity, $gap, Permissions::BOOKS_APPROVE, 'legal.books.gap_accepted',
            fn (User $by): array => $this->desk->acceptGap($entity, $gap, $request->input('reason'), $request->input('until'), $by), $this->gapShown($entity));
    }

    /** Put a month to whoever approves. */
    public function put(Request $request, int $entity, string $month): JsonResponse
    {
        return $this->doing($request, $entity, Permissions::BOOKS_REVIEW, 'legal.books.month_put_forward',
            fn (User $by): array => $this->desk->put($entity, $month, $by), $this->wordShown($request, $entity));
    }

    /** Say that a month is complete, on what the page showed. */
    public function approve(Request $request, int $entity, string $month): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        $actor = $this->actor($request);
        OwnBooksDoor::demand($actor, Permissions::BOOKS_APPROVE, $entity);
        $word = self::waiting($entity, $month);

        if ($word === null) {
            return $this->refused(['nobody_put_it:month']);
        }

        [$given, $problems] = $this->gate->approve((int) $word->approval_id, $actor, $request->string('seen_digest')->value(), $request->string('note')->trim()->value() ?: null);

        if ($given === null) {
            return $this->refused(array_map(static fn (string $one): string => str_contains($one, ':') ? $one : $one.':month', $problems));
        }

        $this->written($request, $word, 'legal.books.month_approved');

        return response()->json(['data' => $this->wordShown($request, $entity)($word->refresh())]);
    }

    public function takeBackTheWord(Request $request, int $entity, string $month): JsonResponse
    {
        return $this->doing($request, $entity, Permissions::BOOKS_APPROVE, 'legal.books.month_taken_back',
            fn (User $by): array => $this->desk->takeBackTheWord($entity, $month, $request->input('reason'), $by), $this->wordShown($request, $entity));
    }

    /** The word on a month that waits for a yes. */
    public static function waiting(int $entity, string $month): ?LegalBookAttestation
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) !== 1 ? null
            : LegalBookAttestation::query()->with('approval')->where('legal_entity_id', $entity)->whereDate('month', $month.'-01')
                ->whereNull('approved_at')->whereNull('withdrawn_at')->whereNotNull('approval_id')->orderByDesc('id')->first();
    }

    /**
     * @param  \Closure(User): array{0: ?Model, 1: list<string>}  $work
     * @param  \Closure(Model): array<string, mixed>  $shown
     */
    private function doing(Request $request, int $entity, string $permission, string $action, \Closure $work, \Closure $shown, int $status = 200): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        $actor = $this->actor($request);
        OwnBooksDoor::demand($actor, $permission, $entity);
        [$done, $problems] = $work($actor);

        if ($done === null) {
            return $this->refused($problems);
        }

        $this->written($request, $done, $action);

        return response()->json(['data' => $shown($done)], $status);
    }

    /**
     * The same about one row of this company, looked up before anything else is asked.
     *
     * @param  class-string<Model>  $class
     */
    private function onRow(string $class, Request $request, int $entity, int $id, string $permission, string $action, \Closure $work, \Closure $shown): JsonResponse
    {
        $row = $this->reach($entity) === null ? null : $class::query()->where('legal_entity_id', $entity)->find($id);

        // The name of an account that is closed to somebody is not told by its row either.
        return $row === null || (! $row instanceof LegalBookGap && ! $this->namesFor($this->actor($request), $entity)($row->account_code, $row->account_name))
            ? $this->notFound()
            : $this->doing($request, $entity, $permission, $action, $work, $shown);
    }

    /** The trail says that it was done and for which month. The rest stays with the books. */
    private function written(Request $request, Model $done, string $action): void
    {
        $month = $done->month ?? $done->on_day ?? $done->first_month;
        $this->audit->log($action, $done, [], ['legal_entity_id' => (int) $done->legal_entity_id, 'month' => $month?->format('Y-m')], $this->actor($request));
    }

    private static function seesTheState(User $reader, LegalEntity $owner): bool
    {
        $entity = (int) $owner->id;

        return OwnBooksDoor::whyNotTheIncome($reader, $owner, '9999-01-01', '9999-01-01') === null
            || OwnBooksDoor::may($reader, Permissions::BOOKS_REVIEW, $entity) || OwnBooksDoor::may($reader, Permissions::BOOKS_APPROVE, $entity);
    }

    /** @return \Closure(?string, ?string): bool whether an account may be named to this reader */
    private function namesFor(User $reader, int $entity): \Closure
    {
        $closed = OwnBooksDoor::seesTheClosed($reader, $entity) ? [] : AccountsClosed::of($entity);

        return static fn (?string $code, ?string $name): bool => ! in_array(AccountsClosed::nameOf($code, $name), $closed, true);
    }

    /**
     * @param  array<string, bool>  $rights
     * @param  \Closure(?string, ?string): bool  $names
     * @return array<string, mixed>
     */
    private static function month(MonthStanding $one, ?LegalBookAttestation $word, array $rights, \Closure $names, ?User $reader = null): array
    {
        $waits = $word !== null && $word->approved_at === null && $word->approval?->isPending() === true;
        $isApproved = $one->state === MonthStanding::APPROVED;

        return [
            'month' => $one->month,
            'state' => $one->state,
            'state_name' => Words::name('legal_books.completeness.states.'.$one->state),
            'reasons' => array_map(static fn (array $why): array => [...$why, ...Words::name('legal_books.completeness.reasons.'.$why['code'])], $one->reasons),
            'evidence' => $one->evidence,
            'is_closed' => $one->isClosed,
            'put_by' => $waits ? $word->askedBy?->name : null,
            'approved_by' => $isApproved && $one->attestationId !== null ? $word?->approvedBy?->name : null,
            'approved_at' => $isApproved && $one->attestationId !== null ? $word?->approved_at?->toIso8601String() : null,
            // A yes that no longer fits what the month rests on is said to be over, and not left out.
            'word_is_over' => $word?->approved_at !== null && $one->attestationId === null && ! $one->isClosed,
            'digest' => $waits && $rights['approve'] ? $word->approval?->payload_digest : null,
            'may' => [
                'put' => $rights['review'] && $one->mayBePut() && ! $waits,
                'approve' => $waits && $rights['approve'] && ($reader === null || ! in_array((int) $reader->id, CompletenessDesk::behind($word), true)),
                'take_back' => $isApproved && $one->attestationId !== null && $rights['approve'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function state(string $state): array
    {
        return ['key' => $state, ...Words::name('legal_books.completeness.states.'.$state)];
    }

    /** @return array<string, mixed> */
    private static function expectation(LegalBookExpectation $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'code' => $one->account_code, 'name' => $one->account_name,
            'every_months' => $one->every_months, 'from' => $one->first_month->format('Y-m'), 'until' => $one->last_month?->format('Y-m'),
            'said_by' => $one->saidBy?->name, 'said_at' => $one->said_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private static function gap(LegalBookGap $gap, string $today): array
    {
        $state = $gap->standing($today);

        return [
            'id' => (int) $gap->id, 'month' => $gap->month->format('Y-m'), 'what' => $gap->what,
            'state' => $state, 'state_name' => Words::name('legal_books.completeness.gaps.'.$state),
            'expectation_id' => $gap->expectation_id, 'balance_id' => $gap->balance_id,
            'opened_by' => $gap->openedBy?->name, 'settled_by' => $gap->settledBy?->name, 'settled_how' => $gap->settled_how,
            'accepted_by' => $gap->acceptedBy?->name, 'accepted_because' => $gap->accepted_because, 'accepted_until' => $gap->accepted_until?->toDateString(),
        ];
    }

    /** @return \Closure(LegalBookGap): array<string, mixed> */
    private function gapShown(int $entity): \Closure
    {
        return fn (LegalBookGap $gap): array => self::gap($gap->load(['openedBy', 'settledBy', 'acceptedBy']), (new EntityClock)->date($this->reach($entity) ?? new LegalEntity)->toDateString());
    }

    /** @return \Closure(LegalBookAttestation): array<string, mixed> */
    private function wordShown(Request $request, int $entity): \Closure
    {
        return function (LegalBookAttestation $word) use ($request, $entity): array {
            $reader = $this->actor($request);
            $owner = LegalEntity::query()->findOrFail($entity);
            $stands = CompletenessDesk::standing($owner, $word->month->format('Y-m'));

            return $stands === null ? [] : self::month(
                $stands, $word->withdrawn_at === null ? $word->load(['askedBy', 'approvedBy', 'approval']) : null,
                OwnBooksDoor::rights($reader, $entity), $this->namesFor($reader, $entity), $reader,
            );
        };
    }
}
