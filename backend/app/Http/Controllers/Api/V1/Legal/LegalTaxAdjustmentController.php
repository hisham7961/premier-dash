<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Book;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\ProblemSentences;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Tax\PlaceMeasure;
use App\Domain\Legal\Tax\PlacesOfAProfit;
use App\Domain\Legal\Tax\TaxAdjustments;
use App\Domain\Support\PeriodName;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalTaxAdjustment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What stands between the profit in the books and the taxable one, as somebody recorded it.
 *
 * Reading costs what the other modelled tax figures cost. A write answers with the row's id and no
 * figure, because the grant to record is not the grant to read.
 */
class LegalTaxAdjustmentController extends Controller
{
    /** The widest figure `numeric(20,6)` holds. */
    private const WIDEST = '99999999999999.999999';

    private const PROBLEMS = [
        'not_these_books' => [
            'These books are not verified as belonging to this legal entity.',
            'لم يُتحقَّق من أن هذه الدفاتر تعود إلى هذا الكيان القانوني.',
        ],
        'currency_not_said' => [
            'Nothing says which currency this company keeps its books in. Record it on the company\'s page first.',
            'لا شيء يبيّن العملة التي تمسك بها هذه الشركة دفاترها. سجّلها في صفحة الشركة أولاً.',
        ],
        'no_jurisdiction' => [
            'The legal entity names no country or place, so no tax rule applies to it.',
            'لا يحدّد الكيان القانوني دولةً أو مكاناً، فلا تنطبق عليه قاعدة ضريبية.',
        ],
        'more_decimals_than_the_currency_has' => [
            'The amount has more decimal places than the currency of these books.',
            'للمبلغ منازل عشرية أكثر مما لعملة هذه الدفاتر.',
        ],
        'not_an_approved_rule_for_this' => [
            'That is not an approved rule for this adjustment on the last day of this period.',
            'هذه ليست قاعدة معتمدة لهذا التعديل في آخر يوم من هذه الفترة.',
        ],
    ];

    public function __construct(
        private readonly TaxAdjustments $adjustments,
        private readonly ReadableBooks $books,
        private readonly PlacesOfAProfit $places,
    ) {}

    /** The adjustments of one period, the approved rules one may be made under, and how the profit is divided. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $whose = $this->books->chosen($entity, $asked['company_id'] ?? null);

        abort_if($whose === null, 404);

        $book = Book::of($whose);

        $rules = [];

        foreach (LegalTaxAdjustment::DIRECTIONS as $direction) {
            $rules[$direction] = array_map(static fn (array $rule): array => [
                ...self::whyNotSettled($rule),
                'key' => $rule['key'], 'title' => $rule['title'], 'title_ar' => $rule['title_ar'], 'rate' => $rule['rate'],
                // A country and a state in it may each make an adjustment of its own.
                'jurisdiction_id' => $rule['jurisdiction_id'], 'place' => $rule['place'], 'place_ar' => $rule['place_ar'],
            ], $this->adjustments->rulesFor($entity, $direction, $asked['to']));
        }

        return response()->json(['data' => [
            'period' => self::named($asked['from'], $asked['to']),
            'elsewhere' => array_map(
                static fn (array $other): array => [...self::named($other['from'], $other['to']), 'count' => $other['count']],
                $this->adjustments->elsewhere($entity, $book, $asked['from'], $asked['to']),
            ),
            'adjustments' => $this->adjustments->standing($entity, $book, $asked['from'], $asked['to'])
                ->map(static fn (LegalTaxAdjustment $row): array => [
                    'id' => (int) $row->id,
                    'jurisdiction_id' => (int) $row->jurisdiction_id,
                    'direction' => $row->direction,
                    'name' => $row->name,
                    'rule_key' => $row->rule_key,
                    'amount' => $row->money()?->toResponseString(),
                    'currency' => $row->currency_code,
                    'basis' => $row->basis,
                    'recorded_by' => $row->recorder?->name,
                    'recorded_at' => $row->recorded_at->toIso8601String(),
                ])->all(),
            'rules' => $rules,
            // Where the profit is taxed in more than one place: what is asked and recorded for each.
            'places' => $this->places->of($entity, $book, $asked['from'], $asked['to']),
            'measures' => PlaceMeasure::offered(),
        ]]);
    }

    /** @return array{from: string, to: string, name: string, name_ar: string} */
    private static function named(string $from, string $to): array
    {
        return ['from' => $from, 'to' => $to, 'name' => PeriodName::between($from, $to, 'en'), 'name_ar' => PeriodName::between($from, $to, 'ar')];
    }

    /**
     * What keeps an approved rule from settling an adjustment to this entity's profit: a fact nobody
     * has recorded, or two versions that both claim the day. Nothing recorded under it counts till then.
     *
     * @param  array{key: string, version_id: int|null, verdict: string, missing: list<string>, clash: bool}  $rule
     * @return array{why: ?string, why_ar: ?string}
     */
    private static function whyNotSettled(array $rule): array
    {
        $why = $rule['verdict'] === RuleEvaluator::YES && $rule['version_id'] !== null ? null : RatesForEntity::notSettled($rule);

        return ['why' => $why?->detail, 'why_ar' => $why?->detailAr];
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $input = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'direction' => ['required', Rule::in(LegalTaxAdjustment::DIRECTIONS)],
            'name' => ['required', 'string', 'max:200'],
            // Both may be left out: that an adjustment is wanted is worth recording before anybody
            // knows the rule or the amount. The tax is then unknown, and says so.
            'rule_key' => ['nullable', 'string', 'max:160'],
            'jurisdiction_id' => ['nullable', 'integer'],
            'amount' => ['nullable', 'decimal:0,6', 'min:0', 'max:'.self::WIDEST],
            'basis' => ['required', 'string', 'min:12', 'max:4000'],
        ]);

        [$row, $problems] = $this->books->chosen($entity, $input['company_id'] ?? null) === null
            ? [null, ['not_these_books']]
            : $this->adjustments->record($entity, $input, $request->user());

        if (! $row instanceof LegalTaxAdjustment) {
            $said = ProblemSentences::explain(self::PROBLEMS, ['This could not be recorded as it was given.', 'تعذّر تسجيل هذا بالصورة المذكورة.'], $problems);

            return response()->json([
                'message' => implode(' ', array_column($said, app()->getLocale() === 'ar' ? 'ar' : 'en')),
                'problems' => $problems,
                'details' => $said,
            ], 422);
        }

        return response()->json(['data' => ['id' => (int) $row->id]], 201);
    }

    /** Taken out of the working. The row stays, with who took it out and why. */
    public function destroy(Request $request, LegalTaxAdjustment $adjustment): JsonResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:12', 'max:2000']])['reason'];

        return $this->adjustments->remove($adjustment, $request->user(), $reason)
            ? response()->json(null, 204)
            : response()->json(['message' => app()->getLocale() === 'ar' ? 'أُخرج هذا التعديل من قبل.' : 'This adjustment was already taken out.'], 409);
    }
}
