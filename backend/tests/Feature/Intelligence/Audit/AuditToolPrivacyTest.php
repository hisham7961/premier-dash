<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Definitions\AuditTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Business\AccountRoles;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Models\AccountingAccount;
use PHPUnit\Framework\Attributes\Test;

/**
 * What a model is given of an audit read by somebody who may see all of it.
 *
 * The reader's permissions open a value for the reader. They do not send it to a provider.
 */
final class AuditToolPrivacyTest extends AuditTestCase
{
    #[Test]
    public function a_model_is_told_how_many_and_never_what_passed_between_a_company_and_its_owners(): void
    {
        $current = $this->books->account('liability_current', 'Fixture partner account', '211000');
        AccountRoles::assign($this->home, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($current->id), AccountRoles::OWNER_CURRENT_ACCOUNT);
        $this->books->entry('OWN/7', '2026-07-05', [[$this->books->account('asset_cash', 'Fixture bank'), '1234.500', '0'], [$current, '0', '1234.500']]);

        $wages = $this->books->account('expense', 'Fixture wages', '510100');
        ExpenseClassification::assign($this->home, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($wages->id), ExpenseCategory::PAYROLL);
        $this->books->entry('PAYR/7', '2026-07-06', [[$wages, '8765.000', '0'], [$this->books->account('liability_current', 'Fixture accrual'), '0', '8765.000']], ['journal' => 'purchase']);
        $this->books->entry('OFF/7', '2026-07-07', [[$this->books->account('asset_cash', 'Fixture bank'), '10.000', '0'], [$current, '0', '9.250']]);

        $reader = $this->userWith([...$this->everyPermission(), Permissions::DASHBOARD_VIEW, Permissions::AI_USE, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES], [$this->home->id]);
        $payload = app(AuditTool::class)->run(['range' => 'this_month'], new ToolContext($reader, app(CompanyContext::class)->resolve($reader)))->data;

        $detail = array_column($payload['findings'], null, 'check');
        $sent = (string) json_encode($payload, JSON_UNESCAPED_UNICODE);

        self::assertSame([[], true, null], [$detail['owner_movements']['examples'], $detail['owner_movements']['examples_are_in_the_audit_page_only'], $detail['owner_movements']['amount']]);
        self::assertGreaterThan(0, $detail['owner_movements']['affected']);
        self::assertStringNotContainsString('1234.5', $sent);
        self::assertStringNotContainsString('8765', $sent, 'Opened for this reader, and not for a provider.');

        // An ordinary finding still travels whole, without the numbers a later run knows it by.
        self::assertSame('OFF/7', $detail['entries_balance']['examples'][0]['reference']);
        self::assertStringNotContainsString('identity', $sent);
        self::assertStringNotContainsString('odoo_id', $sent);

        // A check that found nothing is a row in the table, and is here only for what it left open.
        foreach ($payload['findings'] as $finding) {
            self::assertTrue($finding['status'] === 'found' || $finding['could_not_judge'] !== [], $finding['check']);
        }
    }
}
