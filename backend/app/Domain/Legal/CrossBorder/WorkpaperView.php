<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Money\Money;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * A transfer pricing workpaper as one reader sees it.
 *
 * It was drawn up on the whole entity's books. A reader who may not open one of its companies is
 * shown the argument and the rows of the companies they hold, and how many rows were left out.
 */
final readonly class WorkpaperView
{
    public function __construct(private Workpapers $workpapers, private RelatedParties $parties, private ReadableBooks $books) {}

    /**
     * @param  Collection<int, TransferPricingWorkpaper>  $rows  with `party` and `arrangement`
     * @return list<array<string, mixed>>
     */
    public function many(Collection $rows, User $reader): array
    {
        $people = User::query()->whereKey($rows->flatMap(static fn (TransferPricingWorkpaper $row): array => [$row->drafted_by, $row->approved_by])->filter()->unique())
            ->pluck('name', 'id')->all();

        return $rows->map(fn (TransferPricingWorkpaper $row): array => $this->brief($row, $people, $reader))->values()->all();
    }

    /** @return array<string, mixed> */
    public function one(LegalEntity $entity, TransferPricingWorkpaper $row, User $reader): array
    {
        ['rows' => $shown] = $this->shown($entity, $row);
        $mayRead = static fn (array $one): bool => $reader->hasPermission(self::permissionFor($one));
        $readable = array_filter($shown, $mayRead);
        $leftOut = count($row->tested_transactions) - count($shown);
        $benchmark = $row->benchmark_document_id === null ? null : LegalDocument::query()->find($row->benchmark_document_id);

        return [
            ...$this->many(collect([$row]), $reader)[0],
            'method_reason' => $row->method_reason,
            'benchmark_source' => $row->benchmark_source,
            'benchmark_document' => $benchmark === null ? null : array_intersect_key(
                DocumentDisclosure::visibleTo($reader)->payload($benchmark), array_flip(['id', 'title', 'title_ar', 'issued_on', 'masked']),
            ),
            'transactions' => array_map(static fn (array $one): array => [
                ...$one, 'amount' => $mayRead($one) ? Money::of($one['amount'], $one['currency'])->jsonSerialize() : null,
            ], $shown),
            'transactions_left_out' => $leftOut,
            // A total of the rows somebody may see, offered as the total of the paper, is a wrong one.
            'totals' => $leftOut > 0 || ($shown !== [] && $readable === []) ? null : self::totals($readable),
            'amounts_withheld' => ! $reader->hasPermission(Permissions::FINANCE_VIEW),
            'estimates_withheld' => array_filter($shown, static fn (array $one): bool => self::isWorkedOut($one) && ! $mayRead($one)) !== [],
            'rules' => LegalRuleVersion::query()->with('rule')->whereKey($row->rule_version_ids)->orderBy('id')->get()
                ->map(static fn (LegalRuleVersion $version): array => [
                    'rule_version_id' => (int) $version->id,
                    'title' => $version->rule?->title,
                    'title_ar' => $version->rule?->title_ar,
                    'version_label' => $version->version_label,
                    'says' => $version->outcome['answer'] ?? null,
                    'names' => $version->outcome['names'] ?? null,
                ])->all(),
            'jurisdiction' => DeterminationView::place($entity->jurisdiction_id === null ? null : Jurisdiction::query()->find($entity->jurisdiction_id)),
            'has_drifted' => $row->state === CrossBorderVocabulary::WORKPAPER_SUPERSEDED ? null : $this->workpapers->hasDrifted($entity, $row),
            'versions' => TransferPricingWorkpaper::query()->where('legal_entity_id', $entity->id)
                ->where('related_party_id', $row->related_party_id)->where('category', $row->category)
                ->where('intercompany_arrangement_id', $row->intercompany_arrangement_id)
                ->whereDate('period_from', $row->period_from->toDateString())->whereDate('period_to', $row->period_to->toDateString())
                ->orderByDesc('version')->get(['id', 'version', 'state'])
                ->map(static fn (TransferPricingWorkpaper $one): array => ['id' => (int) $one->id, 'version' => (int) $one->version, 'state' => $one->state])->all(),
        ];
    }

    /**
     * What is asked again of whoever downloads this paper as a file: that they may still read the
     * companies, the names and the estimates that are in it.
     *
     * @return array{companies: list<int>, relies_on: list<string>}
     */
    public function restsOn(LegalEntity $entity, TransferPricingWorkpaper $row, User $reader): array
    {
        ['rows' => $shown, 'companies' => $companies] = $this->shown($entity, $row);

        return ['companies' => $companies, 'relies_on' => array_values(array_filter(
            [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, ...array_unique(array_map(self::permissionFor(...), $shown))],
            $reader->hasPermission(...),
        ))];
    }

    /**
     * The rows of a paper that are out of companies this reader holds, and which companies those are.
     *
     * @return array{rows: list<array<string, mixed>>, companies: list<int>}
     */
    private function shown(LegalEntity $entity, TransferPricingWorkpaper $row): array
    {
        $companies = Invoice::query()->withoutCompanyScope()->withRemoved()
            ->whereKey(array_column(array_filter($row->tested_transactions, static fn (array $one): bool => $one['what'] === 'document'), 'id'))
            ->whereIn('company_id', $this->books->of($entity))
            ->pluck('company_id', 'id');

        return [
            'rows' => array_values(array_filter($row->tested_transactions, static fn (array $one): bool => $one['what'] !== 'document' || $companies->has($one['id']))),
            'companies' => $companies->map(static fn (int|string $id): int => (int) $id)->unique()->sort()->values()->all(),
        ];
    }

    /**
     * @param  array<int, string>  $people
     * @return array<string, mixed>
     */
    private function brief(TransferPricingWorkpaper $row, array $people, User $reader): array
    {
        $isTitled = $row->arrangement !== null && $this->parties->mayTitle($row->arrangement, $reader);

        return [
            'id' => (int) $row->id,
            'version' => (int) $row->version,
            'state' => $row->state,
            'category' => $row->category,
            'party' => ['id' => (int) $row->related_party_id, 'name' => $row->party !== null && $this->parties->mayName($row->party, $reader) ? $row->party->name : null],
            'arrangement' => $row->arrangement === null ? null : [
                'id' => (int) $row->arrangement->id, 'title' => $isTitled ? $row->arrangement->title : null, 'title_withheld' => ! $isTitled,
            ],
            'period_from' => $row->period_from->toDateString(),
            'period_to' => $row->period_to->toDateString(),
            'method' => $row->method,
            'tested_party' => $row->tested_party,
            'range_unit' => $row->range_unit,
            'range_low' => $row->range_low,
            'range_high' => $row->range_high,
            'tested_result' => $row->tested_result,
            'conclusion' => $row->conclusion,
            'rule_version_ids' => $row->rule_version_ids,
            'drafted_by' => $people[$row->drafted_by] ?? null,
            'drafted_at' => $row->created_at?->toIso8601String(),
            'approved_by' => $people[$row->approved_by] ?? null,
            'approved_at' => $row->approved_at?->toIso8601String(),
        ];
    }

    /** @param  array<string, mixed>  $one */
    private static function isWorkedOut(array $one): bool
    {
        return $one['what'] === 'worked_out';
    }

    /**
     * A row out of the books costs what the books cost, and a figure of ours what every estimate does.
     *
     * @param  array<string, mixed>  $one
     */
    private static function permissionFor(array $one): string
    {
        return self::isWorkedOut($one) ? Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE : Permissions::FINANCE_VIEW;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array{flow: string, currency: string, count: int, amount: Money}>
     */
    private static function totals(array $rows): array
    {
        $totals = [];

        foreach ($rows as $row) {
            $key = $row['flow'].':'.$row['currency'];
            $totals[$key] ??= ['flow' => $row['flow'], 'currency' => $row['currency'], 'count' => 0, 'amount' => Money::zero($row['currency'])];
            $totals[$key]['count']++;
            $totals[$key]['amount'] = $totals[$key]['amount']->plus(Money::of($row['amount'], $row['currency']));
        }

        ksort($totals);

        return array_values($totals);
    }
}
