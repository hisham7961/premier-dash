<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\EntityClock;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\BudgetSubject;
use App\Domain\Budgeting\Versions\PlanSubject;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\RevenueCategory;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Legal\EntityBooks;
use App\Domain\Support\ReadOnce;
use App\Models\Company;
use App\Models\LegalEntity;

/** Which projects, suppliers, services and the like a budget may be set on: those the figure was told of in the last year. */
final readonly class MembersOffered
{
    private const MOST = 300;

    public function __construct(private FigureNow $figures, private EntityClock $clock) {}

    /** @return list<array{key: string, label: string, label_ar: ?string}> */
    public function of(LegalEntity $company, ?int $book, string $measure, string $dimension): array
    {
        $vocabulary = match ($dimension) {
            'expense_category' => ExpenseCategory::catalogue(),
            'revenue_category' => RevenueCategory::catalogue(),
            default => null,
        };

        if ($vocabulary !== null) {
            return array_map(static fn (string $key): array => ['key' => $key, 'label' => $vocabulary[$key]['label'], 'label_ar' => $vocabulary[$key]['label_ar']], array_keys($vocabulary));
        }

        if (! BudgetMeasure::definition($measure)->supportsDimension($dimension)) {
            return [];
        }

        return ReadOnce::of("members to plan {$company->id} {$book} {$measure} {$dimension}", function () use ($company, $book, $measure, $dimension): array {
            $today = $this->clock->today($company);
            $filters = $book === null || FactSource::isTold(BudgetMeasure::definition($measure)->source) ? [] : ['company' => [(string) $book]];
            $rows = $this->figures->run((int) $company->id, ['metrics' => [$measure], 'dimensions' => [$dimension], 'filters' => $filters, 'limit' => self::MOST, 'totals' => false], $today->subYear()->toDateString(), $today->toDateString(), FigureNow::currencyOf($company))->rows;
            $words = DimensionRegistry::get($dimension)->valueLabels;
            $all = [];

            foreach ($rows as $row) {
                $key = $row->keys[$dimension] ?? null;
                $key === null || $key === '' || $all[(string) $key] = ['key' => (string) $key, 'label' => $words[$key]['en'] ?? (string) ($row->labels[$dimension] ?? $key), 'label_ar' => $words[$key]['ar'] ?? null];
            }

            return array_values($all);
        });
    }

    /** @return list<Company> the books a budget of this company can be measured in */
    public function books(LegalEntity $company): array
    {
        return array_values(Company::query()->withoutGlobalScopes()->whereIn('id', EntityBooks::verifiedCompanies($company))->orderBy('id')->get()->all());
    }

    /** @return ?array{en: string, ar: ?string} the name of what a budget is about, or null where there is no such thing */
    public function called(LegalEntity $company, PlanSubject $subject): ?array
    {
        if ($subject->scope === BudgetScope::COMPANY) {
            return ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')];
        }

        if (in_array($subject->scope, BudgetScope::ALL, true)) {
            $its = BudgetSubject::of((int) $subject->company, $subject->measure, $subject->scope, $subject->member);

            return ($name = $its->memberLabel()) === null ? null : ['en' => $name, 'ar' => $its->memberLabelAr()];
        }

        if ($subject->covers !== null) {
            return $subject->member === '' ? null : ['en' => $subject->member, 'ar' => null];
        }

        $one = array_find($this->of($company, $subject->company, $subject->measure, (string) BudgetScope::OF_VERSIONS[$subject->scope]), static fn (array $one): bool => $one['key'] === $subject->member);

        return $one === null ? null : ['en' => $one['label'], 'ar' => $one['label_ar']];
    }

    /**
     * What a department or a line of business is made of, with the names its members have today. One that was not told of
     * is left out, and the subject says then that it has none.
     *
     * @param  list<string>  $keys
     * @return array{dimension: string, members: list<array{key: string, label: string, label_ar: ?string}>}
     */
    public function named(LegalEntity $company, ?int $book, string $measure, string $dimension, array $keys): array
    {
        $known = BudgetMeasure::has($measure) && in_array($dimension, BudgetScope::MEMBERS_OF, true) ? array_column($this->of($company, $book, $measure, $dimension), null, 'key') : [];

        return ['dimension' => $dimension, 'members' => array_diff($keys, array_keys($known)) === [] ? array_values(array_intersect_key($known, array_flip($keys))) : []];
    }
}
