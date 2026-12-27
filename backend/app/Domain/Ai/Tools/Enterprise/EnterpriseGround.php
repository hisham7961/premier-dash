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
            // That it is off is said to whoever could have read it, and to nobody else.
            throw array_any($inView, static fn (int $one): bool => OpenCompanies::whyNot($reader, $one) === EnterpriseSwitch::OFF)
                ? ToolRefused::noConnectivityCenter()
                : ToolRefused::notPermitted(Permissions::ENTERPRISE_VIEW, $reader);
        }

        return LegalEntity::query()->findOrFail($open[0]);
    }

    /** @return list<string> every right something in the center can rest on */
    public static function mayRestOn(): array
    {
        return [
            Permissions::ENTERPRISE_VIEW, Permissions::ENTERPRISE_VIEW_MARKETING, Permissions::ENTERPRISE_VIEW_COMMERCE, Permissions::ENTERPRISE_VIEW_CUSTOMERS, Permissions::ENTERPRISE_VIEW_TREASURY,
            Permissions::ENTERPRISE_VIEW_SUPPLY, Permissions::ENTERPRISE_VIEW_TECHNOLOGY, Permissions::ENTERPRISE_VIEW_OPERATIONS, Permissions::ENTERPRISE_VIEW_TRUST, Permissions::ENTERPRISE_SIMULATE,
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_COST_OF_SALES,
            Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS, Permissions::PURCHASES_VIEW, Permissions::PURCHASES_VIEW_SUPPLIER_PRICING, Permissions::INVENTORY_VIEW, Permissions::INVENTORY_VIEW_VALUATION,
            Permissions::PRODUCTS_VIEW, Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::STRATEGY_VIEW,
        ];
    }
}
