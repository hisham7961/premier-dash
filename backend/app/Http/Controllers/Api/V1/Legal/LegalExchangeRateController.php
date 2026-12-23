<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Exchange\ExchangeRateWords;
use App\Domain\Legal\Exchange\RateLists;
use App\Domain\Legal\Exchange\RateListView;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\Jurisdiction;
use App\Models\LegalExchangeRateList;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The exchange rates the authority of a place publishes, apart from those that come from Odoo. */
final class LegalExchangeRateController extends Controller
{
    private const CATALOGUE = 'legal_exchange';

    private const NUMBER = ['required', 'numeric', 'decimal:0,10', 'gt:0', 'lt:10000000000'];

    private const CURRENCY = ['required', 'string', 'regex:/^[A-Za-z]{3}$/'];

    public function __construct(private readonly RateLists $lists) {}

    public function index(Request $request, Jurisdiction $jurisdiction): JsonResponse
    {
        $asked = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,50']]);
        $page = LegalExchangeRateList::query()->where('jurisdiction_id', $jurisdiction->id)
            ->orderByDesc('id')->paginate((int) ($asked['per_page'] ?? 20));

        return response()->json([
            'data' => $this->shown($page->getCollection()),
            'meta' => [
                'jurisdiction' => $jurisdiction->only(['id', 'code', 'level', 'name', 'name_ar']),
                'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'pages' => $page->lastPage(),
            ],
        ]);
    }

    public function store(Request $request, Jurisdiction $jurisdiction): JsonResponse
    {
        return $this->after($this->lists->record($jurisdiction, self::validated($request), $request->user()), 201);
    }

    /** Correct a list nobody decided on yet. */
    public function update(Request $request, Jurisdiction $jurisdiction, LegalExchangeRateList $list): JsonResponse
    {
        return self::isOf($jurisdiction, $list)
            ? $this->after($this->lists->record($jurisdiction, self::validated($request), $request->user(), $list))
            : Refusal::notFound(self::CATALOGUE);
    }

    public function approve(Request $request, Jurisdiction $jurisdiction, LegalExchangeRateList $list): JsonResponse
    {
        return self::isOf($jurisdiction, $list)
            ? $this->after($this->lists->approve($list, $request->user(), $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:1000']])['note'] ?? null))
            : Refusal::notFound(self::CATALOGUE);
    }

    public function refuse(Request $request, Jurisdiction $jurisdiction, LegalExchangeRateList $list): JsonResponse
    {
        return self::isOf($jurisdiction, $list)
            ? $this->after($this->lists->refuse($list, $request->user(), self::reason($request)))
            : Refusal::notFound(self::CATALOGUE);
    }

    public function withdraw(Request $request, Jurisdiction $jurisdiction, LegalExchangeRateList $list): JsonResponse
    {
        return self::isOf($jurisdiction, $list)
            ? $this->after($this->lists->withdraw($list, $request->user(), self::reason($request)))
            : Refusal::notFound(self::CATALOGUE);
    }

    private static function isOf(Jurisdiction $jurisdiction, LegalExchangeRateList $list): bool
    {
        return (int) $list->jurisdiction_id === (int) $jurisdiction->id;
    }

    private static function reason(Request $request): string
    {
        return (string) $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];
    }

    /** @return array<string, mixed> */
    private static function validated(Request $request): array
    {
        return $request->validate([
            'legal_source_version_id' => ['required', 'integer'],
            'source_locator' => ['sometimes', 'nullable', 'string', 'max:255'],
            'rates' => ['required', 'array', 'min:1', 'max:'.RateLists::MOST_RATES],
            'rates.*.of_amount' => self::NUMBER,
            'rates.*.of_currency' => self::CURRENCY,
            'rates.*.in_amount' => self::NUMBER,
            'rates.*.in_currency' => self::CURRENCY,
            'rates.*.holds_from' => ['required', 'date_format:Y-m-d'],
            'rates.*.holds_to' => ['required', 'date_format:Y-m-d'],
        ]);
    }

    /** @param  array{0: ?LegalExchangeRateList, 1: list<string>}  $outcome */
    private function after(array $outcome, int $status = 200): JsonResponse
    {
        [$list, $problems] = $outcome;

        if ($list instanceof LegalExchangeRateList) {
            return response()->json(['data' => $this->shown(new Collection([$list->refresh()]))[0]], $status);
        }

        // Its own sentences name the currencies and the day. The rest is what the approval was refused for.
        $said = ExchangeRateWords::problems($problems);

        return response()->json([
            'message' => __(self::CATALOGUE.'.not_saved', locale: 'en'),
            'message_ar' => __(self::CATALOGUE.'.not_saved', locale: 'ar'),
            'problems' => $problems,
            'details' => [...$said, ...Refusal::sentences(array_values(array_diff($problems, array_column($said, 'code'))), self::CATALOGUE)],
        ], in_array('not_permitted', $problems, true) ? 403 : 422);
    }

    /**
     * @param  Collection<int, LegalExchangeRateList>  $lists
     * @return list<array<string, mixed>>
     */
    private function shown(Collection $lists): array
    {
        return RateListView::all($lists, $this->lists->requestsOpenOn($lists));
    }
}
