<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Products\ProductOutlook;
use App\Domain\Legal\Products\ProductsToSeeTo;
use App\Domain\Legal\Tower\RestsOn;
use App\Domain\Support\KeptAnswer;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\Company;
use App\Models\InventoryThreshold;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\ProductClassification;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The products whose missing registration or licence matters first, and why each stands where it does.
 *
 * Asked for on its own: the sales of a year are ranked and orders are sized for it, and the rest of the
 * page does not wait for that.
 */
final class LegalProductPriorityController extends Controller
{
    private const CATALOGUE = 'legal_products';

    /** What a page shows before somebody asks for more. */
    private const SHOWN = 5;

    /** What the list rests on besides the law, the companies and their books: the files of the products and the stock rules. */
    public const BESIDES = [
        'of_a_company' => [ProductComplianceProfile::class, ProductComplianceRecord::class, ProductClassification::class],
        'of_everybody' => [InventoryThreshold::class],
    ];

    public function index(Request $request, CompanyContext $scope, LegalEntityContext $entities, ProductsToSeeTo $first, RestsOn $rests): JsonResponse
    {
        $data = $request->validate([
            'legal_entity_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.ProductsToSeeTo::MOST],
        ]);

        $entity = isset($data['legal_entity_id']) ? LegalEntity::query()->find((int) $data['legal_entity_id']) : null;

        if (isset($data['legal_entity_id']) && $entity === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        $companies = $scope->companies();
        $asOf = LegalProductController::asOf($data, $entity);

        $limit = (int) ($data['limit'] ?? self::SHOWN);
        $of = $entity === null ? $companies : $companies->whereIn('id', EntityBooks::verifiedCompanies($entity));

        // A year of sales, the stock and what each market asks for are behind it, so it is kept until any of them changes.
        [$answer, $at] = KeptAnswer::of('products-to-see-to', implode('|', [
            $rests->behind(
                $of->map(static fn (Company $one): int => (int) $one->id)->values()->all(), $request->user(), self::BESIDES,
                $entity === null ? $entities->ids() : [(int) $entity->id],
            ),
            $entity?->id, $data['jurisdiction_id'] ?? '', $data['as_of'] ?? '', $asOf->toDateString(), BusinessTime::today()->toDateString(), $limit,
        ]), static fn (): string => json_encode(array_map(self::account(...), $first->of(
            $of,
            $entity,
            isset($data['jurisdiction_id']) ? Jurisdiction::idsWithin((int) $data['jurisdiction_id']) : null,
            isset($data['as_of']) ? $asOf : null,
            $limit,
        )), JSON_THROW_ON_ERROR));

        return response()->json([
            'data' => json_decode($answer, flags: JSON_THROW_ON_ERROR),
            'meta' => ['as_of' => $asOf->toDateString(), 'most' => ProductsToSeeTo::MOST, 'worked_out_at' => $at],
        ]);
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private static function account(array $one): array
    {
        /** @var Company $any */
        $any = $one['companies']->first();
        $names = $one['companies']->pluck('name', 'id');
        $listed = static fn (?array $list): ?array => $list === null ? null : [
            'total' => $list['total'],
            'rows' => array_map(static fn (array $row): array => [
                ...LegalProductController::product($row['product']),
                'sales' => $row['sales'],
                'running_low' => $row['running_low'],
                'outlook' => array_map(static fn (ProductOutlook $line): array => [
                    'company_id' => $line->company,
                    'company' => $names[$line->company] ?? null,
                    'per_day' => $line->perDay,
                    'unit' => $line->unit,
                    'order' => $line->order,
                    'order_by' => $line->orderBy,
                    'runs_out_on' => $line->runsOut,
                ], $row['outlook']),
                'lacks' => $row['lacks'],
            ], $list['rows']),
        ];

        return [
            'id' => (int) $any->odoo_connection_id,
            'name' => $any->connection?->name,
            'companies' => $names->values()->all(),
            'sales' => [
                'from' => $one['sales']->from,
                'to' => $one['sales']->to,
                'ranked' => $one['sales']->ranked,
                'read_from' => $one['sales']->readFrom,
                'withheld' => $one['sales']->withheld,
            ],
            'purchases' => ['withheld' => $one['purchases_withheld']],
            'on_file' => $listed($one['on_file']),
            'without_a_file' => $listed($one['without_a_file']),
        ];
    }
}
