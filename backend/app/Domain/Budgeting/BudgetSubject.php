<?php

declare(strict_types=1);

namespace App\Domain\Budgeting;

use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\RevenueCategory;
use App\Models\Company;
use App\Models\CompanyBusinessActivity;
use App\Models\ProductBrand;
use App\Models\ProductCategory;

/**
 * What one budget is about: a company, a measure, a scope and a member of that scope.
 *
 * Checked as a whole rather than field by field, because the four are only valid together. A brand
 * budget on operating expenses passes every individual rule and is meaningless — journal lines
 * carry no brand. An activity budget on a company that does three kinds of business passes every
 * individual rule and would compare a services plan against the whole group's revenue.
 *
 * `problems()` returns the reasons a subject cannot be budgeted, in the order they are worth
 * telling an owner, and `[]` when it can. Each reason is a sentence, not a code: it reaches a form
 * that a person has just filled in, and "the_scope_is_not_supported" tells them nothing they can
 * act on.
 */
final class BudgetSubject
{
    private function __construct(
        public readonly int $companyId,
        public readonly string $measure,
        public readonly string $scope,
        public readonly string $memberKey,
    ) {}

    public static function of(int $companyId, string $measure, string $scope, string $memberKey): self
    {
        return new self($companyId, $measure, $scope, $memberKey);
    }

    /**
     * Why this budget cannot be set, if it cannot.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];

        if (! BudgetMeasure::has($this->measure)) {
            $problems[] = "'{$this->measure}' is not a figure a budget can be set against. A budget needs an amount of money that adds up over a period.";

            return $problems;
        }

        if (! BudgetScope::has($this->scope)) {
            $problems[] = "'{$this->scope}' is not something a budget can be set on.";

            return $problems;
        }

        if (($reason = BudgetScope::unsupportedReason($this->scope)) !== null) {
            $problems[] = $reason['en'];

            return $problems;
        }

        if (! BudgetMeasure::supportsScope($this->measure, $this->scope)) {
            $measure = BudgetMeasure::definition($this->measure);
            $scope = BudgetScope::catalogue()[$this->scope];

            $problems[] = sprintf(
                "'%s' is not recorded against %s, so it cannot be budgeted that way. It can be budgeted by: %s.",
                $measure->label,
                mb_strtolower($scope['label']),
                implode(', ', array_map(
                    static fn (string $key): string => mb_strtolower(BudgetScope::catalogue()[$key]['label']),
                    BudgetMeasure::scopesFor($this->measure),
                )),
            );

            return $problems;
        }

        foreach ($this->memberProblems() as $problem) {
            $problems[] = $problem;
        }

        return $problems;
    }

    public function isValid(): bool
    {
        return $this->problems() === [];
    }

    /**
     * What the member is called, read from the owner's own records.
     *
     * Stored on the budget row beside the key. A brand renamed upstream shows its new name,
     * because the live label is preferred on display; a brand removed upstream still shows the
     * name it had, because a budget whose heading is blank is a budget nobody can read.
     */
    public function memberLabel(): ?string
    {
        return match ($this->scope) {
            BudgetScope::COMPANY => Company::query()->find($this->companyId)?->displayName(),
            BudgetScope::EXPENSE_CATEGORY => ExpenseCategory::catalogue()[$this->memberKey]['label'] ?? null,
            BudgetScope::REVENUE_CATEGORY => RevenueCategory::catalogue()[$this->memberKey]['label'] ?? null,
            BudgetScope::BRAND => ProductBrand::query()->find((int) $this->memberKey)?->name,
            BudgetScope::PRODUCT_CATEGORY => (function (): ?string {
                $category = $this->ownCategory();

                return $category === null ? null : (string) ($category->complete_name ?? $category->name);
            })(),
            BudgetScope::BUSINESS_ACTIVITY => ActivityRegistry::get($this->memberKey)?->label,
            default => null,
        };
    }

    /** The same in Arabic where this platform names the member itself. A brand has the one name its owner gave it. */
    public function memberLabelAr(): ?string
    {
        return match ($this->scope) {
            BudgetScope::EXPENSE_CATEGORY => ExpenseCategory::catalogue()[$this->memberKey]['label_ar'] ?? null,
            BudgetScope::REVENUE_CATEGORY => RevenueCategory::catalogue()[$this->memberKey]['label_ar'] ?? null,
            BudgetScope::BUSINESS_ACTIVITY => ActivityRegistry::get($this->memberKey)?->labelAr,
            default => null,
        };
    }

    /**
     * The filter the analytics engine is given for this subject.
     *
     * A whole-company scope filters on the company alone — which the context already narrows to,
     * so the filter is belt and braces rather than the only guard. A sliced scope adds its own
     * dimension. Nothing here is ever assembled from free text: the member key has been checked
     * against the owner's own records by `memberProblems()` before it reaches a query.
     *
     * @return array<string, list<string>>
     */
    public function filters(): array
    {
        if (BudgetScope::isWholeCompany($this->scope)) {
            return ['company' => [(string) $this->companyId]];
        }

        $dimension = BudgetScope::dimension($this->scope);

        if ($dimension === null) {
            return ['company' => [(string) $this->companyId]];
        }

        return [
            'company' => [(string) $this->companyId],
            $dimension => [$this->memberKey],
        ];
    }

    /**
     * The permission this subject needs beyond the measure's own, if any.
     *
     * §26 gives payroll a permission of its own, and §37 asks for "sensitive-financial
     * permissions" to be enforced. A payroll budget discloses what a business intends to pay its
     * staff, which `finance.view_expenses` was never meant to open — the same reasoning that keeps
     * payroll journal lines out of an expense report for a reader without the grant.
     *
     * Returned rather than checked here because a subject does not know who is asking. The
     * endpoint checks it on write, and the progress engine checks it on read.
     */
    public function extraPermission(): ?string
    {
        return match ($this->scope) {
            BudgetScope::EXPENSE_CATEGORY => ExpenseCategory::permissionFor($this->memberKey),
            // None today. Asked of the catalogue rather than answered with `null`, so that a
            // revenue category given a permission tomorrow is enforced on a budget the same day it
            // is enforced on a figure, by the same declaration.
            BudgetScope::REVENUE_CATEGORY => RevenueCategory::permissionFor($this->memberKey),
            default => null,
        };
    }

    /** @return list<string> */
    private function memberProblems(): array
    {
        return match ($this->scope) {
            BudgetScope::COMPANY => (string) $this->companyId === $this->memberKey
                ? []
                : ['A company budget is set on the company it belongs to.'],

            BudgetScope::EXPENSE_CATEGORY => in_array($this->memberKey, ExpenseCategory::all(), true)
                ? []
                : ["'{$this->memberKey}' is not an expense category."],

            BudgetScope::REVENUE_CATEGORY => in_array($this->memberKey, RevenueCategory::all(), true)
                ? []
                : ["'{$this->memberKey}' is not a revenue category."],

            BudgetScope::BRAND => ProductBrand::query()->whereKey((int) $this->memberKey)->exists()
                ? []
                : ['That brand no longer exists.'],

            BudgetScope::PRODUCT_CATEGORY => $this->ownCategory() !== null
                ? []
                : ['That product category no longer exists.'],

            BudgetScope::BUSINESS_ACTIVITY => $this->activityProblems(),

            default => [],
        };
    }

    /**
     * Whether this company can carry a budget headed by a business activity.
     *
     * No imported record says which activity a sale or a journal line belongs to — an activity is
     * something a company is, not something a transaction has. So the figure behind an activity
     * budget is the company's whole figure, which is exact for a company recorded as doing one
     * kind of business and wrong for a company recorded as doing several.
     *
     * The second case is refused by name. Answering it with the company's whole revenue would
     * publish a services plan against a trading company's sales and call the difference variance,
     * which is the kind of confident wrong answer §58 forbids.
     *
     * @return list<string>
     */
    private function activityProblems(): array
    {
        if (! ActivityRegistry::has($this->memberKey)) {
            return ["'{$this->memberKey}' is not a kind of business this platform recognises."];
        }

        $activities = CompanyBusinessActivity::query()
            ->where('company_id', $this->companyId)
            ->pluck('activity')
            ->all();

        if ($activities === []) {
            return ['This company has not been told what kind of business it does, so a budget cannot be headed by one. Set its business profile first.'];
        }

        if (! in_array($this->memberKey, $activities, true)) {
            $label = ActivityRegistry::get($this->memberKey)?->label ?? $this->memberKey;

            return ["This company is not recorded as doing {$label}."];
        }

        if (count($activities) > 1) {
            return [
                'This company is recorded as doing more than one kind of business, and no imported record says which activity a sale or a journal line belongs to. '
                .'A budget by activity would be measured against the company as a whole. Budget the company instead, or split the activities across companies.',
            ];
        }

        return [];
    }

    /**
     * The product category this subject names, if it belongs to this budget's own Odoo account.
     *
     * `product_categories` carries no `company_id` — Odoo keeps a category once per database — so
     * the connection is the whole of its scope, and the budget's company is what says which
     * connection that is. Derived here rather than left to the ambient request scope, so a stored
     * row cannot resolve across the boundary in a queued job that resolved a wider one, and so
     * neither a create nor a later render can name a category from an account this budget's
     * company does not belong to.
     */
    private function ownCategory(): ?ProductCategory
    {
        $connectionId = Company::query()->whereKey($this->companyId)->value('odoo_connection_id');

        if ($connectionId === null) {
            return null;
        }

        return ProductCategory::query()
            ->withoutConnectionScope()
            ->where('odoo_connection_id', $connectionId)
            ->whereKey((int) $this->memberKey)
            ->first();
    }
}
