<?php

declare(strict_types=1);

namespace App\Domain\Budgeting\Versions;

use App\Domain\Access\DimensionPermissions;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\BudgetSubject;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Intelligence\FactSource;
use App\Models\BudgetVersion;

/**
 * What the budget of a company of the center is about: its figure, the part of the company, and the books it is read in.
 * Beside {@see BudgetSubject}, which knows the companies of Odoo only and goes on to judge everything it knows.
 */
final readonly class PlanSubject
{
    /** @param  ?array{dimension: string, members: list<array{key: string, label: string}>}  $covers */
    public function __construct(public int $entity, public ?int $company, public string $measure, public string $scope, public string $member, public ?array $covers = null) {}

    public static function ofVersion(BudgetVersion $one): self
    {
        return new self((int) $one->legal_entity_id, $one->company_id, $one->measure, $one->scope, $one->member_key, $one->covers);
    }

    /** What makes versions one budget: everything but the amounts, in the year that begins on this day. */
    public function series(string $periodType, string $startsOn): string
    {
        return hash('sha256', implode('|', [$this->entity, $this->company ?? '-', $this->measure, $this->scope, $this->member, $periodType, $startsOn]));
    }

    /** What a source tells is told of a company, and of none of its books. */
    public static function isOfTheWholeCompany(string $measure): bool
    {
        return BudgetMeasure::has($measure) && FactSource::isTold(BudgetMeasure::definition($measure)->source);
    }

    /**
     * The books a budget of this figure is measured in. Where a company has several, what a source tells is planned once,
     * for all of it.
     *
     * @param  list<int>  $books  those of the company
     */
    public static function bookOf(string $measure, ?int $said, array $books): ?int
    {
        return match (true) {
            count($books) === 1 => $books[0],
            self::isOfTheWholeCompany($measure) => null,
            default => $said,
        };
    }

    /** What it is about, whatever its periods and its first month are: two plans with the same would measure the same money. */
    public function about(): string
    {
        return implode('|', [$this->entity, $this->whose(), $this->measure, $this->scope, $this->scope === BudgetScope::COMPANY ? '' : $this->member]);
    }

    /** Whether some of the same money is in both. */
    public function overlaps(self $other): bool
    {
        return $this->about() === $other->about() || ($this->covers !== null && $other->covers !== null && $this->entity === $other->entity && $this->whose() === $other->whose() && $this->measure === $other->measure && $this->scope === $other->scope
            && $this->covers['dimension'] === $other->covers['dimension'] && array_intersect(array_column($this->covers['members'], 'key'), array_column($other->covers['members'], 'key')) !== []);
    }

    private function whose(): string
    {
        return self::isOfTheWholeCompany($this->measure) ? '-' : (string) ($this->company ?? '-');
    }

    public function isKnownToTheBudgetsPage(): bool
    {
        return $this->company !== null && in_array($this->scope, BudgetScope::ALL, true);
    }

    /** Of a company as a whole. The key is that of the books where there are any, as the page of budgets writes it. */
    public static function wholeKey(?int $company): string
    {
        return $company === null ? 'whole' : (string) $company;
    }

    /** @return list<string> why it cannot be planned, in the words of `enterprise_plan.problems` */
    public function problems(): array
    {
        if (PlanBasis::of($this->measure) === null) {
            return ['figure_is_no_plan'];
        }

        if (! self::isOfTheWholeCompany($this->measure) && $this->company === null) {
            return ['needs_books'];
        }

        if ($this->scope === BudgetScope::COMPANY) {
            return $this->member === self::wholeKey($this->company) ? [] : ['no_such_member'];
        }

        if (in_array($this->scope, BudgetScope::ALL, true)) {
            return $this->company === null ? ['needs_books'] : (BudgetSubject::of($this->company, $this->measure, $this->scope, $this->member)->isValid() ? [] : ['no_such_member']);
        }

        $dimension = $this->covers['dimension'] ?? BudgetScope::OF_VERSIONS[$this->scope] ?? null;

        return match (true) {
            ! array_key_exists($this->scope, BudgetScope::OF_VERSIONS) => ['no_such_part'],
            in_array($this->scope, BudgetScope::MADE_OF_MEMBERS, true) && ($this->covers === null || ! in_array($dimension, BudgetScope::MEMBERS_OF, true) || $this->covers['members'] === []) => ['says_no_members'],
            $dimension === null || ! BudgetMeasure::definition($this->measure)->supportsDimension($dimension) => ['figure_does_not_know_the_part'],
            default => [],
        };
    }

    /** @return array<string, list<string>> */
    public function filters(): array
    {
        if ($this->company !== null && in_array($this->scope, BudgetScope::ALL, true)) {
            return BudgetSubject::of($this->company, $this->measure, $this->scope, $this->member)->filters();
        }

        $books = $this->company === null || self::isOfTheWholeCompany($this->measure) ? [] : ['company' => [(string) $this->company]];

        return match (true) {
            $this->covers !== null => [...$books, $this->covers['dimension'] => array_column($this->covers['members'], 'key')],
            ($dimension = BudgetScope::OF_VERSIONS[$this->scope] ?? null) !== null => [...$books, $dimension => [$this->member]],
            default => $books,
        };
    }

    /** @return list<string> every right somebody needs before a figure or an amount of this budget is told */
    public function needs(): array
    {
        $payroll = match (true) {
            $this->company !== null && in_array($this->scope, BudgetScope::ALL, true) => [BudgetSubject::of($this->company, $this->measure, $this->scope, $this->member)->extraPermission()],
            ($this->covers['dimension'] ?? null) === 'expense_category' => array_map(ExpenseCategory::permissionFor(...), array_column($this->covers['members'], 'key')),
            default => [],
        };

        $cut = $this->covers['dimension'] ?? BudgetScope::OF_VERSIONS[$this->scope] ?? null;

        return array_values(array_unique(array_filter([...BudgetMeasure::permissions($this->measure), ...$payroll, $cut === null ? null : DimensionPermissions::for($cut)])));
    }
}
