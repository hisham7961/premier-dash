<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Business\ExpenseKinds\ExpenseKind;
use App\Domain\Business\ExpenseKinds\KindsSaid;
use App\Domain\Business\ExpenseKinds\UnknownKinds;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Api\V1\Legal\LegalApprovalController;
use App\Http\Controllers\Controller;
use App\Http\Support\GateWords;
use App\Http\Support\Refusal;
use App\Http\Support\Requests\Said;
use App\Http\Support\WaitingChanges;
use App\Http\Support\Words;
use App\Models\Approval;
use App\Models\Company;
use App\Models\ExpenseKindClassification;
use App\Models\User;
use App\Providers\Intelligence\ExpenseKindDecisions;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The expense accounts Odoo gives no kind for: how much stands on them, and what two people say they are for. */
final class AccountKindController extends Controller
{
    private const WORDS = 'account_kinds';

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly UnknownKinds $unknown,
        private readonly ExpenseKindDecisions $decisions,
        private readonly WaitingChanges $changes,
        private readonly LegalApprovalController $approvals,
        private readonly ReadableBooks $books,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $ids = array_values(array_filter($this->companies->ids(), static fn (int $one): bool => CompanyAuthority::holds($reader, Permissions::FINANCE_VIEW_EXPENSES, $one)));
        $companies = Company::query()->whereIn('id', $ids)->orderBy('name')->get()->keyBy('id');
        $coverage = $this->unknown->coverage($ids, $reader);
        $closed = array_combine($ids, array_map(static fn (int $one): array => ExpenseKindDecisions::closedDays($one)->all(), $ids));
        $history = $this->unknown->history($ids);
        $waiting = $this->books->opened(null, fn (): array => array_column($this->changes->of($this->decisions->waitingAt($ids), $reader, inWords: false), null, 'subject_id'));

        return response()->json([
            'data' => [
                'companies' => $companies->map(static fn (Company $one): array => [
                    'id' => (int) $one->id,
                    'name' => $one->displayName(),
                    'expenses' => array_map(self::covered(...), $coverage[$one->id] ?? []),
                    'closed' => array_slice($closed[$one->id], 0, 24),
                    'may_propose' => CompanyAuthority::holds($reader, Permissions::FINANCE_CLASSIFY_ACCOUNTS, (int) $one->id),
                ])->values()->all(),
                'accounts' => array_map(static fn (array $one): array => [
                    ...$one,
                    'company_name' => $companies[$one['company_id']]?->displayName(),
                    'amount' => self::money($one['amount'], $one['currency']),
                    'unknown_amount' => self::money($one['unknown_amount'], $one['currency']),
                    // From this day on nothing is closed, so a kind can be said without an end.
                    'open_from' => max((string) $one['first_on'], isset($closed[$one['company_id']][0]) ? CarbonImmutable::parse($closed[$one['company_id']][0]['to'])->addDay()->toDateString() : '') ?: null,
                    'said' => array_map(static fn (ExpenseKindClassification $said): array => self::present($said, $waiting[$said->id] ?? null), $history[$one['company_id'].':'.$one['account_id']] ?? []),
                    // An approved kind stands somewhere, so there is one that can be taken back.
                    'has_a_kind' => array_filter(
                        $history[$one['company_id'].':'.$one['account_id']] ?? [],
                        static fn (ExpenseKindClassification $said): bool => $said->state === ExpenseKindClassification::APPROVED && $said->kind !== ExpenseKind::NOT_KNOWN,
                    ) !== [],
                ], $this->unknown->accounts($ids, $reader)),
                'kinds' => ExpenseKind::catalogue(),
            ],
            'meta' => ['note' => Words::text(self::WORDS.'.note')],
        ]);
    }

    public function store(Request $request, int $company): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $account = $this->companies->isGranted($company) ? KindsSaid::account($company, (int) $request->input('account_id')) : null;

        // One of salaries is not there for somebody who may not see what is paid.
        if ($account === null || UnknownKinds::isKeptFrom($by, (int) $account->id)) {
            return Refusal::notFound(self::WORDS);
        }

        $data = $request->validate([
            'account_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in(ExpenseKind::all())],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'reason' => ['required', 'string', 'max:2000'],
            'evidence' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$asked, $problems] = $this->books->opened(null, fn (): array => $this->decisions->ask(
            $company, (int) $account->id, $data['kind'], $data['valid_from'], $data['valid_to'] ?? null, trim($data['reason']), $data['evidence'] ?? null, $by,
        ));

        if ($asked === null) {
            return GateWords::refusal($problems, self::WORDS);
        }

        $said = KindsSaid::ofCompany($company, (int) $asked->subject_id)?->load(['proposer:id,name']);

        return response()->json([
            'data' => self::present($said, $this->books->opened(null, fn (): array => $this->changes->of([$asked], $by, inWords: false))[0]),
            'meta' => ['waits' => Words::text(self::WORDS.'.waits')],
        ], 201);
    }

    public function approve(Request $request, int $company, int $classification): JsonResponse
    {
        return $this->on($request, $company, $classification, fn (Approval $asked): JsonResponse => $this->approvals->approve($request, $asked));
    }

    public function refuse(Request $request, int $company, int $classification): JsonResponse
    {
        return $this->on($request, $company, $classification, fn (Approval $asked): JsonResponse => $this->approvals->reject($request, $asked));
    }

    public function withdraw(Request $request, int $company, int $classification): JsonResponse
    {
        return $this->on($request, $company, $classification, fn (Approval $asked): JsonResponse => $this->approvals->withdraw($request, $asked));
    }

    /** The request behind one proposal of one company, whichever companies are in view. */
    public static function behind(int $company, int $classification): ?Approval
    {
        return Approval::query()->forOperation(ApprovalOperation::EXPENSE_KIND_APPROVE)
            ->where('company_id', $company)->where('subject_id', $classification)->first();
    }

    /** @param  Closure(Approval): JsonResponse  $answer */
    private function on(Request $request, int $company, int $classification, Closure $answer): JsonResponse
    {
        return $this->books->opened(null, static function () use ($request, $company, $classification, $answer): JsonResponse {
            $asked = self::behind($company, $classification);

            if ($asked === null) {
                return Refusal::notFound(self::WORDS);
            }

            // A refusal is put in the words of what was being decided, which it reads from the address.
            $request->route()?->setParameter('approval', $asked);

            return $answer($asked);
        });
    }

    /**
     * @param  array<string, mixed>|null  $waiting
     * @return array<string, mixed>
     */
    private static function present(?ExpenseKindClassification $said, ?array $waiting): array
    {
        return $said === null ? [] : [
            'id' => (int) $said->id,
            'kind' => ExpenseKind::named((string) $said->kind),
            'valid_from' => $said->valid_from->toDateString(),
            'valid_to' => $said->valid_to?->toDateString(),
            'reason' => $said->reason,
            'evidence' => $said->evidence,
            'state' => ['code' => $said->state, ...Said::listed(self::WORDS.'.state', (string) $said->state)],
            'replaced_because' => $said->replaced_because === null ? null
                : ['code' => $said->replaced_because, ...Said::listed(self::WORDS.'.replaced_because', (string) $said->replaced_because)],
            'carried_from' => $said->carried_from_id === null ? null : (int) $said->carried_from_id,
            'proposed_by' => $said->proposer?->name,
            'proposed_at' => $said->created_at?->toIso8601String(),
            'decided_by' => $said->decider?->name,
            'decided_at' => $said->decided_at?->toIso8601String(),
            // Approved, and not on its postings yet: every figure still has them as of unknown kind.
            'is_applied' => $said->applied_at !== null,
            'waiting' => $waiting,
        ];
    }

    /**
     * @param  array{currency: string, postings: int, accounts: int, without_an_account: int, amount: string, all: string, classified: string}  $one
     * @return array<string, mixed>
     */
    private static function covered(array $one): array
    {
        $all = BigDecimal::of($one['all']);

        return [
            'currency' => $one['currency'],
            'postings' => $one['postings'],
            'accounts' => $one['accounts'],
            // Their account has not come from Odoo, so nothing can be said of it here yet.
            'without_an_account' => $one['without_an_account'],
            'unknown' => self::money($one['amount'], $one['currency']),
            'classified_here' => self::money($one['classified'], $one['currency']),
            'all' => self::money($one['all'], $one['currency']),
            // Of an amount that is nought or less there is no share.
            'share_percent' => $all->isPositive()
                ? (string) BigDecimal::of($one['amount'])->multipliedBy(100)->dividedBy($all, 1, RoundingMode::HalfUp) : null,
        ];
    }

    /** @return array{amount: string, currency: string, decimals: int}|null */
    private static function money(string $amount, ?string $currency): ?array
    {
        if ($currency === null) {
            return null;
        }

        $decimals = CurrencyPrecision::for($currency);

        return ['amount' => (string) BigDecimal::of($amount)->toScale($decimals, RoundingMode::HalfUp), 'currency' => $currency, 'decimals' => $decimals];
    }
}
