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
        $mayReadAmounts = $reader->hasPermission(Permissions::FINANCE_VIEW);
        $readable = $this->books->of($entity);
        $companies = Invoice::query()->withoutCompanyScope()->withRemoved()
            ->whereKey(array_column(array_filter($row->tested_transactions, static fn (array $one): bool => $one['what'] === 'document'), 'id'))
            ->pluck('company_id', 'id');
        $shown = array_values(array_filter($row->tested_transactions, static fn (array $one): bool => $one['what'] !== 'document'
            || in_array((int) $companies->get($one['id']), $readable, true)));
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
                ...$one, 'amount' => $mayReadAmounts ? Money::of($one['amount'], $one['currency'])->jsonSerialize() : null,
            ], $shown),
            'transactions_left_out' => $leftOut,
            // A total of the rows somebody may see, offered as the total of the paper, is a wrong one.
            'totals' => $mayReadAmounts && $leftOut === 0 ? self::totals($shown) : null,
            'amounts_withheld' => ! $mayReadAmounts,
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
     * @param  array<int, string>  $people
     * @return array<string, mixed>
     */
    private function brief(TransferPricingWorkpaper $row, array $people, User $reader): array
    {
        return [
            'id' => (int) $row->id,
            'version' => (int) $row->version,
            'state' => $row->state,
            'category' => $row->category,
            'party' => ['id' => (int) $row->related_party_id, 'name' => $row->party !== null && $this->parties->mayName($row->party, $reader) ? $row->party->name : null],
            'arrangement' => $row->arrangement === null ? null : ['id' => (int) $row->arrangement->id, 'title' => $row->arrangement->title],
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

    /**
     * @param  list<array<string, mixed>>  $rows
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
