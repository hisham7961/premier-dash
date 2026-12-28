<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Planning;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\Versions\HeldPeriod;
use App\Domain\Budgeting\Versions\OnTheBudgetsPage;
use App\Domain\Budgeting\Versions\Pieces;
use App\Domain\Budgeting\Versions\PlanBasis;
use App\Domain\Budgeting\Versions\PlansInForce;
use App\Domain\Budgeting\Versions\PlanSubject;
use App\Domain\Budgeting\Versions\Spread;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Planning\BudgetDesk;
use App\Domain\Enterprise\Planning\MembersOffered;
use App\Domain\Enterprise\Planning\YearOfACompany;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Planning\WriteBudgetRequest;
use App\Http\Support\Refusal;
use App\Models\Budget;
use App\Models\BudgetVersion;
use App\Models\BudgetVersionPeriod;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The versions of the budgets of one company: writing one, asking for it, and reading what stood before. */
final class BudgetsController extends Controller
{
    private const array PEOPLE = ['writtenBy:id,name', 'askedBy:id,name', 'decidedBy:id,name'];

    private const int MOST = 500;

    /** Refusals of something that was right when it was opened. */
    private const array MOVED = ['in_work_already', 'no_draft_any_more', 'changed_meanwhile', 'covered_already'];

    public function __construct(private readonly EnterpriseScope $scope, private readonly BudgetDesk $desk, private readonly MembersOffered $members, private readonly YearOfACompany $year) {}

    public function index(Request $request): JsonResponse
    {
        $company = $this->scope->company();
        $all = BudgetVersion::query()->where('legal_entity_id', $company->id)->with(self::PEOPLE)->orderByDesc('starts_on')->orderBy('measure')->orderBy('member_label')->orderByDesc('number')->limit(self::MOST)->get()->groupBy('series');
        $open = $all->filter(static fn ($its): bool => BudgetDesk::isReadBy($its->first(), $request->user()));
        // What stands on the page of budgets without a version can be taken up here too.
        $books = EntityBooks::verifiedCompanies($company);
        $from = $this->year->startOf($company)->subYear()->toDateString();
        $byHand = array_filter(PlansInForce::of([(int) $company->id => $books], $from, $this->year->startOf($company)->addYears(2)->toDateString()), static fn ($one): bool => $one->version === null);
        $mayRead = fn (PlanSubject $one): bool => PlansInForce::mayBeRead($one, fn (string $right): bool => CompanyAuthority::holdsForEntity($request->user(), $right, (int) $company->id));

        return response()->json(['data' => $open->map(fn ($its): array => self::told($its->first()) + [
            'versions' => $its->count(), 'holds' => ($held = $its->firstWhere('state', BudgetVersion::APPROVED)) === null ? null : ['id' => (int) $held->id, 'number' => $held->number, 'total' => (string) $held->total],
        ])->values()->all(), 'meta' => [
            'not_yours' => $all->count() - $open->count(), 'may_plan' => $this->mayPlan($request->user(), $company),
            'by_hand' => array_values(array_map(static fn ($one): array => [
                'key' => $one->key, 'figure' => self::figure($one->subject->measure), 'measure' => $one->subject->measure, 'scope' => ['value' => $one->subject->scope, 'title' => Said::of('enterprise_plan.scopes.'.$one->subject->scope)],
                'about' => ['measure' => $one->subject->measure, 'scope' => $one->subject->scope, 'books' => $one->subject->company, 'member' => $one->subject->scope === BudgetScope::COMPANY ? null : $one->subject->member, 'period_type' => $one->periodType, 'starts_on' => $one->startsOn, 'currency' => $one->currency],
                'label' => ['en' => $one->label, 'ar' => $one->labelAr ?? $one->label], 'books' => $one->subject->company, 'period_type' => ['value' => $one->periodType, 'title' => Said::of('enterprise_plan.period_types.'.$one->periodType)], 'starts_on' => $one->startsOn, 'currency' => $one->currency, 'decimals' => CurrencyPrecision::for($one->currency), 'total' => $one->total()->toDecimalString(),
                'amounts' => array_map(static fn (HeldPeriod $its): array => ['start' => $its->start, 'amount' => $its->amount], $one->periods),
            ], array_filter($byHand, static fn ($one): bool => $mayRead($one->subject)))),
        ]]);
    }

    /** What a budget can be set on: figures this reader may see, and for one of them its parts with their members. */
    public function choices(Request $request): JsonResponse
    {
        $company = $this->scope->company();
        $given = $request->validate(['measure' => ['nullable', 'string', 'max:48'], 'scope' => ['nullable', 'string', 'max:32'], 'dimension' => ['nullable', 'string', 'max:32'], 'books' => ['nullable', 'integer', 'min:1']]);
        $books = EntityBooks::verifiedCompanies($company);
        $said = isset($given['books']) && in_array((int) $given['books'], $books, true) ? (int) $given['books'] : null;
        // Until somebody says which books, what can be set in one of several is shown as it is for the first of them.
        $bookOf = static fn (string $figure): ?int => PlanSubject::bookOf($figure, $said ?? $books[0] ?? null, $books);
        $holds = static fn (string $right): bool => CompanyAuthority::holdsForEntity($request->user(), $right, (int) $company->id);
        $open = array_values(array_filter(PlanBasis::measures(), static fn (string $one): bool => array_all(BudgetMeasure::permissions($one), $holds) && (new PlanSubject((int) $company->id, $bookOf($one), $one, BudgetScope::COMPANY, PlanSubject::wholeKey($bookOf($one))))->problems() === []));
        $measure = in_array($given['measure'] ?? null, $open, true) ? $given['measure'] : null;
        $supports = static fn (string $figure, ?string $dimension): bool => $dimension !== null && BudgetMeasure::definition($figure)->supportsDimension($dimension);
        $parts = static fn (string $figure): array => array_values(array_filter(
            [...($bookOf($figure) === null ? [BudgetScope::COMPANY] : BudgetMeasure::scopesFor($figure)), ...array_keys(BudgetScope::OF_VERSIONS)],
            static fn (string $one): bool => in_array($one, BudgetScope::ALL, true) || (in_array($one, BudgetScope::MADE_OF_MEMBERS, true) ? array_any(BudgetScope::MEMBERS_OF, static fn (string $its): bool => $supports($figure, $its)) : $supports($figure, BudgetScope::OF_VERSIONS[$one])),
        ));
        $scope = $measure !== null && in_array($given['scope'] ?? null, $parts($measure), true) ? $given['scope'] : null;
        $dimension = in_array($given['dimension'] ?? null, BudgetScope::MEMBERS_OF, true) ? $given['dimension'] : null;
        $book = $measure === null ? null : PlanSubject::bookOf($measure, $said, $books);
        $members = match (true) {
            $scope === null || $scope === BudgetScope::COMPANY => [],
            in_array($scope, BudgetScope::MADE_OF_MEMBERS, true) => $dimension === null ? [] : $this->members->of($company, $book, (string) $measure, $dimension),
            in_array($scope, BudgetScope::ALL, true) => BudgetScope::members($scope, [(int) $book]),
            default => $this->members->of($company, $book, (string) $measure, (string) BudgetScope::OF_VERSIONS[$scope]),
        };

        return response()->json(['data' => [
            'measures' => array_map(static fn (string $one): array => [
                'value' => $one, 'title' => self::figure($one), 'direction' => BudgetMeasure::direction($one), 'basis' => Said::of('enterprise_plan.bases.'.PlanBasis::of($one)), 'tax' => self::tax(PlanBasis::withTax($one)),
                'pieces' => ($counts = Pieces::countedBy($one)) === null ? null : self::figure($counts),
                'asks_which_books' => count($books) > 1 && $bookOf($one) !== null, 'scopes' => $parts($one), 'dimensions' => array_values(array_filter(BudgetScope::MEMBERS_OF, static fn (string $its): bool => $supports($one, $its))),
            ], $open),
            'scopes' => array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('enterprise_plan.scopes.'.$one), 'is_made_of_members' => in_array($one, BudgetScope::MADE_OF_MEMBERS, true)], array_values(array_unique([...BudgetScope::ALL, ...array_keys(BudgetScope::OF_VERSIONS)]))),
            'dimensions' => array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('enterprise_plan.dimensions.'.$one)], BudgetScope::MEMBERS_OF),
            'members' => array_map(static fn (array $one): array => ['value' => $one['key'], 'title' => ['en' => $one['label'], 'ar' => $one['label_ar'] ?? $one['label']]], $members),
            'books' => array_map(static fn (Company $one): array => ['value' => (int) $one->id, 'title' => $one->displayName()], $this->members->books($company)),
            'period_types' => array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('enterprise_plan.period_types.'.$one)], Budget::PERIOD_TYPES),
            'spreads' => array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('enterprise_plan.spreads.'.$one)], Spread::ALL),
            'starts_on' => $this->year->startOf($company)->toDateString(), 'currency' => FigureNow::currencyOf($company),
        ]]);
    }

    public function show(Request $request, int $entity, BudgetVersion $version): JsonResponse
    {
        if (! BudgetDesk::isReadBy($version, $request->user())) {
            return Refusal::because(['not_yours_to_read'], 'enterprise_plan', 403);
        }

        $company = $this->scope->company();
        $its = BudgetVersion::query()->where('legal_entity_id', $company->id)->where('series', $version->series)->with([...self::PEOPLE, 'periods'])->orderBy('number')->get();
        $held = BudgetDesk::heldBy($version);
        // Before the first approval the rows of the page of budgets are what is measured against.
        $before = $held->periods ?? OnTheBudgetsPage::standing(PlanSubject::ofVersion($version), $version->period_type, $version->starts_on->toDateString(), $version->ends_on->toDateString())
            ->map(static fn (Budget $one): HeldPeriod => new HeldPeriod($one->period_start->toDateString(), $one->period_end->toDateString(), (string) $one->amount))->all();

        return response()->json(['data' => self::told($version->loadMissing(self::PEOPLE)) + [
            'covers' => $version->covers === null ? null : ['dimension' => Said::of('enterprise_plan.dimensions.'.$version->covers['dimension']), 'members' => array_map(static fn (array $one): array => ['en' => $one['label'], 'ar' => $one['label_ar'] ?? $one['label']], $version->covers['members'])],
            // What a revision of it is written with.
            'about' => ['measure' => $version->measure, 'scope' => $version->scope, 'books' => $version->company_id, 'member' => $version->scope === BudgetScope::COMPANY ? null : ($version->covers === null ? $version->member_key : $version->member_label), 'period_type' => $version->period_type, 'starts_on' => $version->starts_on->toDateString(), 'currency' => trim($version->currency_code)]
                + ($version->covers === null ? [] : ['dimension' => $version->covers['dimension'], 'members' => array_column($version->covers['members'], 'key')]),
            'ground' => $version->ground === [] ? null : $version->ground, 'rates' => array_map(CurrencyConverter::rateToRead(...), $version->rates), 'counts' => $version->counted_by === null ? null : self::figure($version->counted_by),
            'may_count' => ($counts = Pieces::countedBy($version->measure)) === null ? null : self::figure($counts),
            'periods' => self::periods($version, array_column($before, null, 'start')),
            'versions' => $its->map(static fn (BudgetVersion $one): array => self::told($one) + ['periods' => $one->periods->map(static fn (BudgetVersionPeriod $its): array => ['start' => $its->period_start->toDateString(), 'amount' => (string) $its->amount])->all()])->all(),
        ], 'meta' => ['may_plan' => $this->mayPlan($request->user(), $company)]]);
    }

    public function store(WriteBudgetRequest $request): JsonResponse
    {
        return $this->unlessNotSettled(fn (): BudgetVersion => $this->desk->draft($this->scope->company(), $request->said(), $request->user()), 201);
    }

    public function update(WriteBudgetRequest $request, int $entity, BudgetVersion $version): JsonResponse
    {
        return $this->unlessNotSettled(fn (): BudgetVersion => $this->desk->change($this->scope->company(), $version, $request->said(), $request->user()));
    }

    public function destroy(Request $request, int $entity, BudgetVersion $version): JsonResponse
    {
        $seen = (int) $request->validate(['lock_version' => ['required', 'integer', 'min:1']])['lock_version'];

        return $this->unlessNotSettled(function () use ($version, $seen, $request): JsonResponse {
            BudgetDesk::isReadBy($version, $request->user()) || throw new NotSettled(['not_yours_to_read']);
            $this->desk->throwAway($version, $seen, $request->user());

            return response()->json(['data' => ['id' => (int) $version->id]]);
        });
    }

    public function ask(Request $request, int $entity, BudgetVersion $version): JsonResponse
    {
        $seen = (int) $request->validate(['lock_version' => ['required', 'integer', 'min:1']])['lock_version'];

        return $this->unlessNotSettled(function () use ($version, $seen, $request): BudgetVersion {
            BudgetDesk::isReadBy($version, $request->user()) || throw new NotSettled(['not_yours_to_read']);

            return $this->desk->ask($version, $seen, $request->user());
        });
    }

    private function unlessNotSettled(Closure $does, int $status = 200): JsonResponse
    {
        try {
            $done = $does();

            return $done instanceof JsonResponse ? $done : response()->json(['data' => self::told($done->refresh()->load(self::PEOPLE))], $status);
        } catch (NotSettled $not) {
            return Refusal::because($not->problems, 'enterprise_plan', match (true) {
                in_array('not_yours_to_read', $not->problems, true) => 403,
                array_intersect($not->problems, self::MOVED) !== [] => 409,
                default => 422,
            });
        }
    }

    private function mayPlan(User $reader, LegalEntity $company): bool
    {
        return CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_PLAN_BUDGETS, (int) $company->id);
    }

    /** @return array<string, mixed> */
    private static function told(BudgetVersion $one): array
    {
        return [
            'id' => (int) $one->id, 'number' => $one->number, 'measure' => $one->measure, 'figure' => self::figure($one->measure), 'direction' => BudgetMeasure::has($one->measure) ? BudgetMeasure::direction($one->measure) : null,
            'scope' => ['value' => $one->scope, 'title' => Said::of('enterprise_plan.scopes.'.$one->scope)], 'member' => $one->member_key, 'label' => ['en' => $one->member_label, 'ar' => $one->member_label_ar ?? $one->member_label], 'books' => $one->company_id,
            'period_type' => ['value' => $one->period_type, 'title' => Said::of('enterprise_plan.period_types.'.$one->period_type)], 'starts_on' => $one->starts_on->toDateString(), 'ends_on' => $one->ends_on->toDateString(),
            'spread' => ['value' => $one->spread, 'title' => Said::of('enterprise_plan.spreads.'.$one->spread)], 'currency' => trim($one->currency_code), 'decimals' => CurrencyPrecision::for(trim($one->currency_code)), 'basis' => ['value' => $one->basis, 'title' => Said::of('enterprise_plan.bases.'.$one->basis)], 'tax' => self::tax($one->with_tax),
            'total' => (string) $one->total, 'alert_at_percent' => $one->alert_at_percent, 'minds_the_pace' => $one->minds_the_pace, 'why' => $one->why, 'state' => ['value' => $one->state, 'title' => Said::of('enterprise_plan.states.'.$one->state)],
            'was_there' => $one->origin === BudgetVersion::WAS_THERE, 'written_by' => $one->writtenBy?->name, 'asked_by' => $one->askedBy?->name, 'asked_at' => $one->asked_at?->toIso8601String(), 'decided_by' => $one->decidedBy?->name, 'decided_at' => $one->decided_at?->toIso8601String(),
            'last_answer' => $one->last_answer === null ? null : ['value' => $one->last_answer, 'title' => Said::of('enterprise_plan.last_answers.'.$one->last_answer)], 'holds_from' => $one->holds_from?->toDateString(), 'replaced_at' => $one->replaced_at?->toIso8601String(),
            'approval_id' => $one->state === BudgetVersion::ASKED ? $one->approval_id : null, 'lock_version' => $one->lock_version,
        ];
    }

    /**
     * @param  array<string, HeldPeriod>  $before
     * @return list<array<string, mixed>>
     */
    private static function periods(BudgetVersion $one, array $before): array
    {
        return $one->periods->map(static fn (BudgetVersionPeriod $its): array => [
            'start' => $start = $its->period_start->toDateString(), 'end' => $its->period_end->toDateString(), 'amount' => (string) $its->amount, 'pieces' => $its->pieces,
            'holds' => isset($before[$start]) ? ['amount' => $before[$start]->amount, 'version' => $before[$start]->version] : null,
        ])->all();
    }

    /** @return array{en: string, ar: string} */
    private static function figure(string $id): array
    {
        $one = MetricRegistry::has($id) ? MetricRegistry::get($id) : null;

        return ['en' => $one->label ?? $id, 'ar' => $one->labelAr ?? $id];
    }

    private static function tax(?bool $isIn): Said
    {
        return Said::of('enterprise_plan.tax.'.match ($isIn) {
            true => 'with',
            false => 'without',
            null => 'not_said',
        });
    }
}
