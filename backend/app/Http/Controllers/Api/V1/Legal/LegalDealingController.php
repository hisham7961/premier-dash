<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\CrossBorder\TwoSides;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DealingLine;
use App\Domain\Legal\Derived\DealingsShown;
use App\Domain\Legal\EntityBooks;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\Refusal;
use App\Models\Company;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Whom an entity dealt with over a period: sales by country, by state and by whether the customer is a
 * business, payments by country, dealings with the owner's other entities, and the records behind each
 * line.
 *
 * Where the entity's books lie in more than one Odoo account nothing is added across them, and
 * `company` asks for one company's.
 */
final class LegalDealingController extends Controller
{
    private const CATALOGUE = LegalCrossingController::CATALOGUE;

    public function __construct(private readonly DealingsShown $dealings, private readonly ReadableBooks $books) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate(self::over());
        [$from, $to] = LegalCrossingController::period($entity, $data);
        $one = isset($data['company']) ? $this->books->one($entity, (int) $data['company']) : null;

        if (isset($data['company']) && $one === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        return response()->json([
            'data' => $this->dealings->over(
                $entity, $one === null ? EntityBooks::verifiedCompanies($entity) : [(int) $one->id], $from, $to, $request->user(),
            ),
            'meta' => [
                'from' => $from->toDateString(), 'to' => $to->toDateString(),
                'company_id' => $one === null ? null : (int) $one->id,
                'companies' => $this->books->companies($entity)
                    ->map(static fn (Company $company): array => ['id' => (int) $company->id, 'name' => $company->displayName()])->values()->all(),
                'note' => __(self::CATALOGUE.'.notes.a_country_as_odoo_has_it', locale: 'en'),
                'note_ar' => __(self::CATALOGUE.'.notes.a_country_as_odoo_has_it', locale: 'ar'),
            ],
        ]);
    }

    /** The documents or payments one of those lines was added up from. */
    public function records(Request $request, LegalEntity $entity, TwoSides $sides): JsonResponse
    {
        $data = $request->validate([
            ...self::over(),
            ...array_intersect_key(ListQuery::rules([]), array_flip(['per_page', 'page'])),
            'of' => ['required', 'string', 'in:'.implode(',', DealingLine::OF)],
            'side' => ['nullable', 'string', 'in:'.implode(',', DealingLine::SIDES), 'required_if:of,'.DealingFigure::FROM_PAYMENTS],
            'country' => ['sometimes', 'nullable', 'string', 'regex:/^([A-Z]{2}|'.DealingLine::NOWHERE.')$/'],
            // In Odoo's words for it, as the line it was opened from gives them.
            'state' => ['sometimes', 'nullable', 'string', 'max:255'],
            'customer' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', DealingFigure::CUSTOMERS)],
            'other' => ['nullable', 'integer', 'required_if:of,'.DealingFigure::FROM_OWN],
        ]);

        [$from, $to] = LegalCrossingController::period($entity, $data);
        $companies = $this->books->companies($entity);
        $asked = isset($data['company']) ? $companies->where('id', (int) $data['company'])->values() : $companies;
        $other = isset($data['other']) ? $sides->held((int) $data['other']) : null;

        if ((isset($data['company']) && $asked->isEmpty()) || (isset($data['other']) && $other === null)) {
            return Refusal::notFound(self::CATALOGUE);
        }

        $found = $this->dealings->behind(
            new DealingLine($data['of'], $data['side'] ?? null, $data['country'] ?? null, $other === null ? null : (int) $other->id, $data['state'] ?? null, $data['customer'] ?? null),
            $entity, $asked, $from, $to, $request->user(), (int) ($data['per_page'] ?? ListQuery::DEFAULT_PER_PAGE),
        );

        if ($found === null) {
            return Refusal::because(['this_part_of_the_books_is_not_open'], self::CATALOGUE, 403);
        }

        return response()->json([
            'data' => $found['rows'],
            'meta' => [
                'total' => $found['page']->total(), 'per_page' => $found['page']->perPage(),
                'current_page' => $found['page']->currentPage(), 'last_page' => $found['page']->lastPage(),
                'from' => $from->toDateString(), 'to' => $to->toDateString(),
                'entity' => $other === null ? null : ['id' => (int) $other->id, 'name' => $other->name, 'name_ar' => $other->name_ar],
                'books_are_whole' => $this->books->areWhole($entity),
                'names_withheld' => ! $request->user()->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
            ],
        ]);
    }

    /** @return array<string, mixed> over which days, and out of whose books */
    private static function over(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'company' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
