<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Enterprise;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Models\LegalEntity;
use App\Models\User;

/** Whose center a tool reads, and what an answer of it may rest on. */
final readonly class EnterpriseGround
{
    public function __construct(private LegalEntityContext $entities) {}

    /** The one company in view. With several of them nothing is read, because rights are held company by company. */
    public function one(User $reader): LegalEntity
    {
        $inView = $this->entities->ids();
        $open = array_values(array_filter($inView, static fn (int $one): bool => OpenCompanies::whyNot($reader, $one) === null));

        if (count($open) > 1) {
            throw ToolRefused::oneCompanyOfTheCenter();
        }

        if ($open === []) {
            throw $this->isOffFor($reader) ? ToolRefused::noConnectivityCenter() : ToolRefused::notPermitted(Permissions::ENTERPRISE_VIEW, $reader);
        }

        return LegalEntity::query()->findOrFail($open[0]);
    }

    /**
     * Whether any company of the center stands open to this reader at all, whatever is in view now.
     *
     * Asked before a tool of the center is offered and before one is run, so that a reader with no such
     * company is neither shown the nine nor answered by them. It is about the reader and not about the
     * question: which of the companies open to them the question reaches is {@see one()}, and that is
     * where several in view, one that was turned off and one whose books they only half hold are told
     * apart. A company of the center need have no books in Odoo; one that is not of the center has
     * nothing here whether or not it has books.
     */
    public function anyOpenTo(User $reader): bool
    {
        return OpenCompanies::of($reader) !== [];
    }

    /** Why nothing is read for somebody to whom no company of the center stands open: it was turned off for one they reach, or they reach none. */
    public function whyNone(User $reader): ToolRefused
    {
        return $this->isOffFor($reader) ? ToolRefused::noConnectivityCenter() : ToolRefused::noCompanies();
    }

    /** That it is off is said to whoever could have read it, and to nobody else. */
    private function isOffFor(User $reader): bool
    {
        return array_any($this->entities->ids(), static fn (int $one): bool => OpenCompanies::whyNot($reader, $one) === EnterpriseSwitch::OFF);
    }

    /**
     * Every right something in the center can rest on. One asked for by a page or a tool that is missing here would leave
     * what was kept open after it is taken away, so `NothingKeptOutlivesItsRightTest` asks all of them for theirs.
     *
     * @return list<string>
     */
    public static function mayRestOn(): array
    {
        return [
            Permissions::ENTERPRISE_VIEW, Permissions::ENTERPRISE_VIEW_MARKETING, Permissions::ENTERPRISE_VIEW_COMMERCE, Permissions::ENTERPRISE_VIEW_CUSTOMERS, Permissions::ENTERPRISE_VIEW_TREASURY,
            Permissions::ENTERPRISE_VIEW_SUPPLY, Permissions::ENTERPRISE_VIEW_TECHNOLOGY, Permissions::ENTERPRISE_VIEW_OPERATIONS, Permissions::ENTERPRISE_VIEW_TRUST, Permissions::ENTERPRISE_SIMULATE,
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_COST_OF_SALES,
            Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::FINANCE_VIEW_CONSOLIDATION, Permissions::TARGETS_VIEW, Permissions::WORKFORCE_VIEW_COSTS, Permissions::AI_MANAGE,
            Permissions::ENTERPRISE_IMPROVE,
            Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS, Permissions::SALES_VIEW_SUBSCRIPTIONS, Permissions::PURCHASES_VIEW, Permissions::PURCHASES_VIEW_SUPPLIER_PRICING, Permissions::INVENTORY_VIEW, Permissions::INVENTORY_VIEW_VALUATION,
            Permissions::PRODUCTS_VIEW, Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::LEGAL_VIEW_PRIVILEGED, Permissions::STRATEGY_VIEW,
        ];
    }
}
