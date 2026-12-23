<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Domain\Consolidation\Holding;
use App\Domain\Consolidation\Matching\LeftAlone;
use App\Domain\Consolidation\Matching\MatchDesk;
use App\Domain\Consolidation\Matching\MatchFinder;
use App\Http\Support\Consolidation\CompaniesNamed;
use App\Http\Support\Consolidation\DecisionWords;
use App\Http\Support\Consolidation\MatchView;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Invoices and bills between companies of a group, two and two.
 *
 * What is proposed here changes no figure. A person says whether two documents are one dealing, and
 * only what they verified is taken out of a report.
 */
final class MatchController extends ConsolidationController
{
    private const PER_PAGE = 25;

    private const SPAN = ['from' => ['required', ...self::DAY], 'to' => ['required', ...self::DAY]];

    public function __construct(private readonly MatchDesk $desk, private readonly MatchView $view, private readonly Holding $holding) {}

    /** What waits for somebody comes first, and then the newest. */
    public function index(Request $request, ConsolidationGroup $group): JsonResponse
    {
        $asked = $request->validate([
            'state' => ['sometimes', 'string', Rule::in(ConsolidationMatch::STATES)],
            'company_id' => ['sometimes', 'integer', 'min:1'],
            'from' => ['sometimes', ...self::DAY],
            'to' => ['sometimes', ...self::DAY],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $company = isset($asked['company_id']) ? (int) $asked['company_id'] : null;

        if ($company !== null && ! in_array($company, $this->holding->of($group), true)) {
            return self::refused(['unknown:company']);
        }

        $of = ConsolidationMatch::query()->where('consolidation_group_id', $group->id);
        $counts = (clone $of)->toBase()->selectRaw('state, count(*) as many')->groupBy('state')->pluck('many', 'state');
        $sold = DB::table('invoices')->select('date')->whereColumn('invoices.id', 'consolidation_matches.seller_invoice_id');

        $page = $of
            ->when(isset($asked['state']), static fn (Builder $one): Builder => $one->where('state', $asked['state']))
            ->when($company !== null, static fn (Builder $one): Builder => $one->where(static fn (Builder $side): Builder => $side->where('seller_company_id', $company)->orWhere('buyer_company_id', $company)))
            ->when(isset($asked['from']), static fn (Builder $one): Builder => $one->where($sold, '>=', $asked['from']))
            ->when(isset($asked['to']), static fn (Builder $one): Builder => $one->where($sold, '<=', $asked['to']))
            ->with(MatchView::WITH)
            ->orderByRaw('case when state = ? then 0 else 1 end', [ConsolidationMatch::CANDIDATE])
            ->orderByDesc($sold)->orderByDesc('id')
            ->paginate((int) ($asked['per_page'] ?? self::PER_PAGE));

        return response()->json([
            'data' => $this->view->all($page->getCollection()),
            'meta' => self::pages($page) + [
                'counts' => array_combine(ConsolidationMatch::STATES, array_map(static fn (string $state): int => (int) ($counts[$state] ?? 0), ConsolidationMatch::STATES)),
            ],
        ]);
    }

    public function show(ConsolidationGroup $group, ConsolidationMatch $match): JsonResponse
    {
        return response()->json(['data' => $this->shown($match)]);
    }

    /** Documents between two companies of the group that stand beside nothing. */
    public function alone(Request $request, ConsolidationGroup $group, LeftAlone $alone): JsonResponse
    {
        $asked = $request->validate(self::SPAN);
        $problems = self::span($asked);

        if ($problems !== []) {
            return self::refused($problems);
        }

        $found = $alone->of($group, $asked['from'], $asked['to']);
        $companies = CompaniesNamed::of([
            ...array_column($found['documents'], 'company'), ...array_column($found['documents'], 'with'), ...array_merge(...array_column($found['documents'], 'may_be')),
        ]);

        return response()->json([
            'data' => array_map(static fn (array $one): array => MatchView::document($one, $companies) + [
                'with' => $companies[$one['with']] ?? null, 'may_be' => array_values(array_intersect_key($companies, array_flip($one['may_be']))),
            ], $found['documents']),
            'meta' => ['more' => $found['more'], 'most' => LeftAlone::MOST],
        ]);
    }

    /** Looks through the recorded documents of a span of days and proposes what goes together. */
    public function find(Request $request, ConsolidationGroup $group, MatchFinder $finder): JsonResponse
    {
        $asked = $request->validate(self::SPAN);
        $problems = $this->holding->stopsChanging($group) ?: self::span($asked);

        return $problems === []
            ? response()->json(['data' => $finder->find($group, $asked['from'], $asked['to'], self::reader($request))])
            : self::refused($problems);
    }

    /** Two documents somebody puts together by hand. Verifying them is still a decision of its own. */
    public function store(Request $request, ConsolidationGroup $group): JsonResponse
    {
        $asked = $request->validate(['sold_id' => ['required', 'integer', 'min:1'], 'bought_id' => ['required', 'integer', 'min:1', 'different:sold_id']]);

        [$match, $problems] = $this->desk->choose($group, self::reader($request), (int) $asked['sold_id'], (int) $asked['bought_id']);

        return $match === null ? self::refused($problems) : response()->json(['data' => $this->shown($match)], $match->wasRecentlyCreated ? 201 : 200);
    }

    /** Verifying takes the digest of the two as they were shown. */
    public function decide(Request $request, ConsolidationGroup $group, ConsolidationMatch $match): JsonResponse
    {
        $stops = $this->holding->stopsChanging($group);

        if ($stops !== []) {
            return self::refused($stops);
        }

        $asked = $request->validate(self::decision() + ['seen_digest' => [self::toVerify(), 'string', 'size:64']]);
        [$decided, $problems] = $this->desk->decide($match, self::reader($request), $asked['state'], $asked['note'] ?? null, $asked['seen_digest'] ?? null);

        return $decided === null ? self::refused($problems) : response()->json(['data' => $this->shown($decided)]);
    }

    /**
     * The same said of several at once, with what was shown of each under its number. One that cannot
     * be is left as it was, and says why.
     */
    public function decideMany(Request $request, ConsolidationGroup $group): JsonResponse
    {
        $stops = $this->holding->stopsChanging($group);

        if ($stops !== []) {
            return self::refused($stops);
        }

        $asked = $request->validate(self::decision() + [
            'ids' => ['required', 'array', 'min:1', 'max:'.MatchDesk::MOST_AT_ONCE],
            'ids.*' => ['integer', 'min:1', 'distinct'],
            'seen_digests' => [self::toVerify(), 'array', 'max:'.MatchDesk::MOST_AT_ONCE, 'required_array_keys:'.implode(',', array_filter((array) $request->input('ids'), is_scalar(...)))],
            'seen_digests.*' => ['string', 'size:64'],
        ]);
        $done = $this->desk->decideMany(
            $group, self::reader($request), array_map(intval(...), $asked['ids']), $asked['state'], $asked['note'] ?? null, $asked['seen_digests'] ?? [],
        );

        return response()->json(['data' => [
            'done' => $done['done'],
            'left' => array_map(static fn (array $one): array => ['id' => $one['id'], 'reasons' => DecisionWords::of($one['problems'])], $done['left']),
        ]]);
    }

    /** @return array<string, mixed> */
    private function shown(ConsolidationMatch $match): array
    {
        return $this->view->all(ConsolidationMatch::query()->whereKey($match->id)->with(MatchView::WITH)->get())[0];
    }

    private static function toVerify(): string
    {
        return 'required_if:state,'.ConsolidationMatch::VERIFIED;
    }

    /** @return array<string, list<mixed>> back to `candidate` takes a decision back */
    private static function decision(): array
    {
        return ['state' => ['required', 'string', Rule::in(ConsolidationMatch::STATES)], 'note' => ['sometimes', 'nullable', 'string', 'max:1000']];
    }

    /**
     * @param  array{from: string, to: string}  $asked
     * @return list<string>
     */
    private static function span(array $asked): array
    {
        return match (true) {
            $asked['from'] > $asked['to'] => ['ends_before_it_begins'],
            CarbonImmutable::parse($asked['from'])->diffInDays(CarbonImmutable::parse($asked['to'])) > MatchFinder::LONGEST_DAYS => ['longer_than_a_year'],
            default => [],
        };
    }
}
