<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Book;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\LiabilityHistory;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxEntriesOffered;
use App\Domain\Legal\Tax\TaxRecordKind;
use App\Domain\Legal\Tax\TaxSettlements;
use App\Domain\Legal\Tax\TaxSettlementWords;
use App\Http\Controllers\Controller;
use App\Http\Support\ListAcross;
use App\Http\Support\TaxRegisterView;
use App\Http\Support\TaxSettlementView;
use App\Models\LegalEntity;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;
use App\Models\LegalTaxRefundStep;
use App\Models\User;
use App\Providers\Legal\TaxBalances;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What is owed on each tax, what was paid to an authority, and what was asked back.
 *
 * Every write here is a person putting on record something that already happened. No route of this
 * controller pays, files or asks an authority for anything, and none could: there is nothing behind
 * them but this database.
 */
final class LegalTaxSettlementController extends Controller
{
    /** The widest figure `numeric(20,6)` holds. */
    private const WIDEST = '99999999999999.999999';

    public function __construct(private readonly TaxSettlements $register) {}

    /**
     * The balances of one set of books, with the register behind them.
     *
     * On an earlier day (`as_of`) they are what they were then: what happened later is left out, whether
     * the register was turned off in the meantime or not.
     */
    public function index(
        Request $request, LegalEntity $entity, TaxBalances $balances, ReadableBooks $books,
        LiabilityHistory $history, TaxRegisterView $registers, EntityClock $clock,
    ): JsonResponse {
        $asked = $request->validate([
            // None named, the books are the entity's own: it is not on Odoo.
            'company_id' => ['nullable', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'as_of' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $book = $books->chosen($entity, $asked['company_id'] ?? null);

        abort_if($book === null, 404);

        $kept = Book::of($book);
        $asOf = $asked['as_of'] ?? null;

        if ($asOf !== null && $clock->isYetToCome($entity, $asOf)) {
            return $this->refused(['as_of_in_the_future']);
        }

        // Today is not an earlier day, whatever word was used for it.
        $asOf = $asOf === $clock->today($entity)->toDateString() ? null : $asOf;
        $by = static fn (?string $day): bool => $asOf === null || ($day !== null && $day <= $asOf);
        $reader = $this->by($request);
        $rows = $balances->of($entity, $book, $asked['from'], $asked['to'], $reader, asOf: $asOf);
        // What an entry owes is among the payables, and costs what they do.
        $offered = $asOf === null && $kept->companyId !== null && $reader->hasPermission(Permissions::FINANCE_VIEW_PAYABLES)
            ? TaxEntriesOffered::in($kept->companyId) : null;
        $rows = array_map(static fn (array $row): array => [...$row, 'entries_offered' => $offered?->for($row) ?? []], $rows);

        return response()->json(['data' => [
            'company' => EntityBooks::told($book),
            'period' => ['from' => $asked['from'], 'to' => $asked['to']],
            'as_of' => $asOf === null ? null : [
                'day' => $asOf,
                'known_later' => array_filter($rows, static fn (array $row): bool => $row['known_later']) !== [],
                'note' => 'What was recorded is shown as it stood on that day. An estimate is worked out again from the books as they are now.',
                'note_ar' => 'يظهر المسجَّل كما كان في ذلك اليوم. أما التقدير فيُحتسب من جديد من الدفاتر كما هي الآن.',
            ],
            'register' => $registers->state($entity, asOf: $asOf),
            'balances' => $rows,
            'payments' => $this->register->payments($entity, $kept, $asked['from'], $asked['to'])->load('jurisdiction', 'authority')
                ->filter(static fn (LegalTaxPayment $row): bool => $by($row->paid_on->toDateString()))
                ->map(static fn (LegalTaxPayment $row): array => self::payment($row))->values()->all(),
            'claims' => $this->register->claims($entity, $kept, $asked['from'], $asked['to'])->load('jurisdiction', 'authority')
                ->each(static fn (LegalTaxRefundClaim $row) => $row->setRelation('steps', $row->steps->filter(static fn (LegalTaxRefundStep $step): bool => $by($step->happened_on->toDateString()))->values()))
                ->filter(static fn (LegalTaxRefundClaim $row): bool => $row->steps->isNotEmpty())
                ->map(static fn (LegalTaxRefundClaim $row): array => self::claim($row))->values()->all(),
            // Everything that changed what is owed without being a payment, the refused and the taken back among it.
            'events' => $history->of($entity, $kept, $asked['from'], $asked['to'])
                ->filter(static fn (LegalTaxLiabilityEvent $row): bool => $by($row->happened_on->toDateString()))
                ->map(static fn (LegalTaxLiabilityEvent $row): array => TaxSettlementView::event($row, $reader))->values()->all(),
            'taxes' => array_map(static fn (string $tax): array => [
                'key' => $tax, 'label' => TaxDomain::label($tax), 'label_ar' => TaxDomain::labelAr($tax),
            ], TaxDomain::CHARGED),
            'event_kinds' => array_map(static fn (string $kind): array => [
                'key' => $kind,
                'label' => LegalTaxLiabilityEvent::describe($kind)[0],
                'label_ar' => LegalTaxLiabilityEvent::describe($kind)[1],
                'takes_off' => in_array($kind, LegalTaxLiabilityEvent::EXITS, true),
                // A penalty only adds, so it counts at once and can be recorded before its paper is here.
                'needs_a_paper' => $kind !== LegalTaxLiabilityEvent::PENALTY,
                'needs_approval' => $kind !== LegalTaxLiabilityEvent::PENALTY,
            ], LegalTaxLiabilityEvent::KINDS),
            'kinds' => array_map(TaxRecordKind::named(...), [TaxRecordKind::RECORDED_LIABILITY, TaxRecordKind::ESTIMATED_OBLIGATION, TaxRecordKind::SETTLED_LIABILITY, TaxRecordKind::OWED_BACK]),
        ]]);
    }

    /**
     * What is owed on each tax by every company that was asked about, each set of books on its own.
     *
     * A line has the currency of its books and is owed to one authority. Nothing is added to it from
     * another line, and no sum of the lines is given.
     */
    public function across(
        Request $request, ListAcross $lists, TaxBalances $balances, ReadableBooks $books, TaxRegisterView $registers, EntityClock $clock,
    ): JsonResponse {
        $asked = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'as_of' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $reader = $this->by($request);

        return $books->opened(null, static fn (): JsonResponse => $lists->answer(
            $request,
            static function (LegalEntity $entity) use ($asked, $balances, $books, $registers, $clock, $reader): array {
                $today = $clock->today($entity)->toDateString();
                // Each company's own day. Where it is not past there yet, what stands now is the answer.
                $asOf = ($asked['as_of'] ?? null) !== null && $asked['as_of'] < $today ? $asked['as_of'] : null;
                $lines = [];

                foreach ($theirs = $books->withWhatWasKept($entity) as $book) {
                    foreach ($balances->of($entity, $book, $asked['from'], $asked['to'], $reader, asOf: $asOf) as $row) {
                        $lines[] = ['company' => EntityBooks::told($book)] + $row;
                    }
                }

                $owed = array_filter($lines, static fn (array $row): bool => TaxBalances::isOwed($row));

                return ['data' => $lines, 'meta' => [
                    'books' => count($theirs),
                    // Those this reader does not hold are not among the lines, and are only counted.
                    'books_closed' => count(array_diff(EntityBooks::verifiedCompanies($entity), $books->of($entity))),
                    'as_of' => $asOf,
                    'register_is_on' => $registers->state($entity, asOf: $asOf)['on'],
                    'owed' => count($owed),
                    'late' => count(array_filter($owed, static fn (array $row): bool => ($row['owed_on'] ?? $row['due_on']) !== null && ($row['owed_on'] ?? $row['due_on']) < ($asOf ?? $today))),
                    'not_known' => count(array_filter($lines, static fn (array $row): bool => ! $row['outstanding']->isAvailable())),
                ]];
            },
            static fn (array $row): array => [$row['owed_on'] ?? $row['due_on'] ?? '9999-12-31', $row['legal_entity'], $row['company']['id'], $row['place']['name'], $row['tax'], $row['period']['from']],
            counts: ['books', 'books_closed', 'as_of', 'register_is_on', 'owed', 'late', 'not_known'],
        ));
    }

    public function storePayment(Request $request, LegalEntity $entity): JsonResponse
    {
        [$row, $problems] = $this->register->recordPayment($entity, $request->validate([
            ...self::liabilityRules($entity),
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['required', 'string', 'max:160'],
            'document_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]), $this->by($request));

        return $row instanceof LegalTaxPayment
            ? response()->json(['data' => ['id' => (int) $row->id]], 201)
            : $this->refused($problems);
    }

    /** Taken off with a reason. The row stays, with who took it off. */
    public function withdrawPayment(Request $request, LegalTaxPayment $payment): JsonResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:12', 'max:2000']])['reason'];

        return $this->register->withdrawPayment($payment, $reason, $this->by($request))
            ? response()->json(null, 204)
            : response()->json(['message' => app()->getLocale() === 'ar' ? 'أُزيل هذا السداد من قبل.' : 'This payment was already taken off.'], 409);
    }

    public function addPaper(Request $request, LegalTaxPayment $payment): JsonResponse
    {
        $document = (int) $request->validate(['document_id' => ['required', 'integer']])['document_id'];
        $problems = $this->register->addPaper($payment, $document, $this->by($request));

        return $problems === [] ? response()->json(null, 204) : $this->refused($problems);
    }

    public function storeClaim(Request $request, LegalEntity $entity): JsonResponse
    {
        [$row, $problems] = $this->register->openClaim($entity, $request->validate([
            ...self::liabilityRules($entity),
            'basis' => ['required', 'string', 'min:12', 'max:4000'],
            'correspondence_id' => ['nullable', 'integer'],
        ]), $this->by($request));

        return $row instanceof LegalTaxRefundClaim
            ? response()->json(['data' => ['id' => (int) $row->id, 'state' => $row->state()]], 201)
            : $this->refused($problems);
    }

    public function storeStep(Request $request, LegalTaxRefundClaim $claim): JsonResponse
    {
        $step = $request->validate([
            'state' => ['required', Rule::in(LegalTaxRefundStep::STATES)],
            'happened_on' => ['required', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'decimal:0,6', 'min:0', 'max:'.self::WIDEST],
            'reference' => ['nullable', 'string', 'max:160'],
            'document_id' => ['nullable', 'integer'],
            'correspondence_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $problems = $this->register->recordStep($claim, $step, $this->by($request));

        return $problems === []
            // A claim stands where the last thing that happened left it, and that is this step.
            ? response()->json(['data' => ['id' => (int) $claim->id, 'state' => $step['state']]], 201)
            : $this->refused($problems);
    }

    /** @return array<string, list<mixed>> what every record of these registers says about the tax it is of */
    public static function liabilityRules(LegalEntity $entity): array
    {
        return [
            'company_id' => ['nullable', 'integer'],
            'jurisdiction_id' => ['required', 'integer', 'exists:jurisdictions,id'],
            'authority_id' => ['nullable', 'integer'],
            'tax' => ['required', Rule::in(TaxDomain::CHARGED)],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'amount' => ['required', 'decimal:0,6', 'min:0', 'max:'.self::WIDEST],
            'currency' => ['required', ...EntityBooks::currencyRules($entity)],
        ];
    }

    /** @return array<string, mixed> */
    private static function payment(LegalTaxPayment $row): array
    {
        return [
            ...TaxSettlementView::about($row),
            'paid_on' => $row->paid_on->toDateString(),
            'reference' => $row->reference,
            'paper' => TaxSettlementView::paper($row->document_id, $row->document),
            'note' => $row->note,
            // Without a document it is taken off nothing until one or the books show it.
            'counts' => $row->hasAPaper(),
        ];
    }

    /** @return array<string, mixed> */
    private static function claim(LegalTaxRefundClaim $row): array
    {
        $state = $row->state();

        return [
            ...TaxSettlementView::about($row),
            'basis' => $row->basis,
            'state' => $state,
            'state_label' => LegalTaxRefundStep::describe($state)['en'],
            'state_label_ar' => LegalTaxRefundStep::describe($state)['ar'],
            'may_become' => array_map(static fn (string $next): array => [
                'state' => $next,
                'label' => LegalTaxRefundStep::describe($next)['en'],
                'label_ar' => LegalTaxRefundStep::describe($next)['ar'],
                'needs_an_amount' => in_array($next, LegalTaxRefundStep::STATES_AN_AMOUNT, true),
                'needs_a_reason' => in_array($next, [LegalTaxRefundStep::REFUSED, LegalTaxRefundStep::DROPPED], true),
            ], LegalTaxRefundStep::TRANSITIONS[$state] ?? []),
            'correspondence' => TaxSettlementView::letter($row->correspondence_id, $row->correspondence),
            'steps' => $row->steps->map(static fn (LegalTaxRefundStep $step): array => [
                'state' => $step->state,
                'label' => LegalTaxRefundStep::describe($step->state)['en'],
                'label_ar' => LegalTaxRefundStep::describe($step->state)['ar'],
                'happened_on' => $step->happened_on->toDateString(),
                'amount' => $row->moneyIn($step)?->toResponseString(),
                'reference' => $step->reference,
                'paper' => TaxSettlementView::paper($step->document_id, $step->document),
                'note' => $step->note,
                'recorded_by' => $step->recorder?->signInLabel(),
            ])->all(),
        ];
    }

    private function by(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        $said = TaxSettlementWords::explain($problems);

        return response()->json([
            'message' => implode(' ', array_column($said, app()->getLocale() === 'ar' ? 'ar' : 'en')),
            'problems' => $problems,
            'details' => $said,
        ], 422);
    }
}
