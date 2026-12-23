<?php

declare(strict_types=1);

namespace App\Domain\Consolidation;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Reporting\Statements\AccountBalance;
use App\Domain\Reporting\Statements\LedgerBalances;

/**
 * The accounts one company posts to, for whoever says where each goes.
 *
 * Read from the ledger lines, which carry the type an account had when it was posted to and name every
 * account the company uses, shared with another company of its Odoo account or not.
 */
final class CompanyAccounts
{
    /** @var array<int, array<int, array{odoo_id: int, code: string, name: string, type: string|null, class: string|null, beside: bool}>> */
    private array $read = [];

    public function __construct(private readonly LedgerBalances $ledger) {}

    /** @return array<int, array{odoo_id: int, code: string, name: string, type: string|null, class: string|null, beside: bool}> by the number Odoo gives the account */
    public function of(int $company): array
    {
        return $this->read[$company] ??= $this->read($company);
    }

    /** @return array<int, array{odoo_id: int, code: string, name: string, type: string|null, class: string|null, beside: bool}> */
    private function read(int $company): array
    {
        $accounts = [];

        foreach ($this->ledger->accounts($company, null, BusinessTime::today()->toDateString()) as $account) {
            if ($account->accountOdooId !== null) {
                $accounts[$account->accountOdooId] = self::described($account);
            }
        }

        return $accounts;
    }

    /** @return array{odoo_id: int, code: string, name: string, type: string|null, class: string|null, beside: bool} */
    private static function described(AccountBalance $account): array
    {
        return [
            'odoo_id' => (int) $account->accountOdooId,
            'code' => $account->code,
            'name' => $account->name,
            'type' => $account->type,
            'class' => AccountClass::of($account->type, $account->group),
            'beside' => AccountClass::isBeside($account->type),
        ];
    }
}
