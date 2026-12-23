<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Products\ProductOutlook;
use App\Domain\Legal\Products\ProductsToSeeTo;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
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

    public function index(Request $request, CompanyContext $scope, ProductsToSeeTo $first): JsonResponse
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

        $accounts = $first->of(
            $entity === null ? $companies : $companies->whereIn('id', EntityBooks::verifiedCompanies($entity)),
            $entity,
            isset($data['jurisdiction_id']) ? Jurisdiction::idsWithin((int) $data['jurisdiction_id']) : null,
            isset($data['as_of']) ? $asOf : null,
            (int) ($data['limit'] ?? self::SHOWN),
        );

        return response()->json([
            'data' => array_map(self::account(...), $accounts),
            'meta' => ['as_of' => $asOf->toDateString(), 'most' => ProductsToSeeTo::MOST],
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
