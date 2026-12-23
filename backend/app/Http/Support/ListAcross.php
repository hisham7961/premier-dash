<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One list asked about several companies in one question.
 *
 * Each of them is answered by the code that answers at its own address, under the same permissions, and
 * the lines are put one under another with the company each is of. What is counted stays beside the
 * company it was counted for: the answer has no figure for all of them together, and no currency meets
 * another in it.
 */
final readonly class ListAcross
{
    public const PER_PAGE = 50;

    private const MOST = 200;

    private const CATALOGUE = 'legal_across';

    /** Which page of the lines, asked in the same words of every such list. */
    public const PAGE = [
        'page' => ['sometimes', 'integer', 'min:1'],
        'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MOST],
    ];

    public function __construct(private LegalEntityContext $entities) {}

    /**
     * The companies the question is about, and the question put to them alone.
     *
     * A kind of company named in `legal_form` leaves the others out of all that is read behind this.
     *
     * @param  Closure(list<LegalEntity>, int): JsonResponse  $work  given the companies, and how many of the reader's are left out because this part is turned off for them
     */
    public function over(Request $request, Closure $work): JsonResponse
    {
        $form = trim((string) ($request->validate(['legal_form' => ['sometimes', 'nullable', 'string', 'max:120']])['legal_form'] ?? ''));
        $companies = NamedEntities::asked($request);

        if ($companies === null) {
            // The same of a company that is not there and of one this reader may not open.
            return Refusal::because(['unknown:entities'], self::CATALOGUE);
        }

        $off = NamedEntities::all($request) ? count(array_diff($this->entities->grantedIds(), $this->entities->ids())) : 0;

        if ($form !== '') {
            $companies = LegalEntity::query()->whereKey(self::numbers($companies))->ofForm($form)->orderBy('name')->orderBy('id')->get()->all();
        }

        return $this->entities->runWithout(
            array_values(array_diff($this->entities->ids(), self::numbers($companies))),
            static fn (): JsonResponse => $work($companies, $off),
        );
    }

    /**
     * @param  Closure(LegalEntity): array{data: list<array<string, mixed>>, meta: array<string, mixed>}  $listOf  the list of one of them, as its own address answers it
     * @param  Closure(array<string, mixed>): list<mixed>  $order  what the lines stand in order by
     * @param  list<string>  $counts  what is counted for each, by the name its own answer gives it
     * @param  list<string>  $same  what every one of them is answered alike, and the page needs once
     * @param  list<string>  $joined  the lines its answer keeps beside the list, which are told of them all
     */
    public function answer(Request $request, Closure $listOf, Closure $order, array $counts, array $same = [], array $joined = []): JsonResponse
    {
        $asked = $request->validate(self::PAGE);

        return $this->over($request, static function (array $companies, int $off) use ($asked, $listOf, $order, $counts, $same, $joined): JsonResponse {
            [$lines, $each, $alike] = [[], [], []];
            $beside = array_fill_keys($joined, []);

            foreach ($companies as $company) {
                $own = $listOf($company);
                $named = self::named($company);
                $each[] = $named + ['counts' => array_intersect_key($own['meta'], array_flip($counts))];
                $alike = array_intersect_key($own['meta'], array_flip($same));

                foreach ($own['data'] as $line) {
                    $lines[] = $named + $line;
                }

                foreach ($joined as $kept) {
                    foreach ($own['meta'][$kept] ?? [] as $line) {
                        $beside[$kept][] = $named + $line;
                    }
                }
            }

            usort($lines, static fn (array $one, array $other): int => $order($one) <=> $order($other));
            [$page, $size] = self::page($asked);

            return response()->json([
                'data' => array_slice($lines, ($page - 1) * $size, $size),
                'meta' => [...$alike, ...$beside, ...self::pages(count($lines), $page, $size), ...self::about($each, $off)],
            ]);
        });
    }

    /**
     * Whose the answer is: each company with what was counted for it, and how many are left out.
     *
     * @param  list<array<string, mixed>>  $each
     * @return array{companies: list<array<string, mixed>>, turned_off_for: int}
     */
    public static function about(array $each, int $off): array
    {
        return ['companies' => $each, 'turned_off_for' => $off];
    }

    /**
     * The companies with what one query counted for each of them.
     *
     * @param  list<LegalEntity>  $companies
     * @param  array<int, array<string, mixed>>  $counted  by the number of the company, for every one of them
     * @return list<array<string, mixed>>
     */
    public static function counting(array $companies, array $counted): array
    {
        return array_map(static fn (LegalEntity $company): array => self::named($company) + ['counts' => $counted[(int) $company->id]], $companies);
    }

    /**
     * Lines read in one query, each with the name of the company its number stands for.
     *
     * @param  list<LegalEntity>  $companies
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    public static function naming(array $companies, array $lines): array
    {
        $names = array_combine(self::numbers($companies), array_map(self::named(...), $companies));

        return array_map(static fn (array $line): array => ($names[$line['legal_entity_id'] ?? 0] ?? []) + $line, $lines);
    }

    /** @return array{legal_entity_id: int, legal_entity: string, legal_entity_ar: string} */
    public static function named(LegalEntity $company): array
    {
        return [
            'legal_entity_id' => (int) $company->id,
            'legal_entity' => (string) $company->name,
            'legal_entity_ar' => (string) ($company->name_ar ?? $company->name),
        ];
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array{0: int, 1: int} the page, and how many lines there are on one
     */
    public static function page(array $asked): array
    {
        return [(int) ($asked['page'] ?? 1), (int) ($asked['per_page'] ?? self::PER_PAGE)];
    }

    /** @return array{total: int, per_page: int, current_page: int, last_page: int} */
    public static function pages(int $total, int $page, int $size): array
    {
        return ['total' => $total, 'per_page' => $size, 'current_page' => $page, 'last_page' => max(1, (int) ceil($total / $size))];
    }

    /**
     * @param  list<LegalEntity>  $companies
     * @return list<int>
     */
    public static function numbers(array $companies): array
    {
        return array_map(static fn (LegalEntity $company): int => (int) $company->id, $companies);
    }
}
