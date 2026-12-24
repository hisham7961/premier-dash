<?php

declare(strict_types=1);

namespace App\Domain\Navigation\Pages;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\Page;

/** The administration. Every page of it asks for the section as well as for what it changes. {@see Page} says what stands in a row. */
final class AdminPages
{
    /** @return list<Page> */
    public static function all(): array
    {
        return [
            new Page('admin.users', '/admin/users', [P::ADMIN_VIEW, P::ADMIN_MANAGE_USERS], ['admin.users.index']),
            new Page('admin.permissions', '/admin/permissions', [P::ADMIN_VIEW, P::ADMIN_MANAGE_USERS], ['admin.users.permissions']),
            new Page('admin.recoveries', '/admin/recoveries', [P::ADMIN_VIEW, P::ADMIN_RECOVER_ACCOUNTS], ['admin.recoveries.index']),
            new Page('admin.recovery', '/admin/recoveries/:recovery', [P::ADMIN_VIEW, P::ADMIN_RECOVER_ACCOUNTS], ['admin.recoveries.show']),
            new Page('admin.files', '/admin/files', [P::ADMIN_VIEW, P::ADMIN_DECIDE_FILES], ['admin.files.index']),
            new Page('admin.roles', '/admin/roles', [P::ADMIN_VIEW, P::ADMIN_MANAGE_ROLES], ['admin.roles.index']),
            new Page('admin.companies', '/admin/companies', [P::ADMIN_VIEW, P::ADMIN_MANAGE_COMPANIES], ['admin.companies.index']),
            new Page('admin.odoo', '/admin/odoo', [P::ADMIN_VIEW, P::ADMIN_MANAGE_ODOO], ['admin.odoo.capabilities']),
            new Page('admin.sync', '/admin/sync', [P::ADMIN_VIEW, P::ADMIN_VIEW_SYNC_HEALTH], ['admin.sync.status']),
            new Page('admin.brands', '/admin/brands', [P::ADMIN_VIEW, P::PRODUCTS_MANAGE_BRANDS], ['admin.brands.index']),
            new Page('admin.thresholds', '/admin/thresholds', [P::ADMIN_VIEW, P::INVENTORY_MANAGE_THRESHOLDS], ['admin.thresholds.index'], parts: ['brands' => [P::PRODUCTS_MANAGE_BRANDS]]),
            new Page('admin.ai', '/admin/ai', [P::ADMIN_VIEW, P::AI_MANAGE], ['ai.status']),
            new Page('admin.benchmarks', '/admin/benchmarks', [P::ADMIN_VIEW, P::AI_MANAGE], ['ai.benchmarks.index']),
            new Page('admin.dataQuality', '/admin/data-quality', [P::ADMIN_VIEW, P::ADMIN_VIEW_SYNC_HEALTH], ['admin.data-quality']),
            new Page('admin.reconciliation', '/admin/reconciliation', [P::ADMIN_VIEW, P::ADMIN_VIEW_SYNC_HEALTH], ['admin.reconciliation.show']),
            new Page('admin.accounts', '/admin/accounts', [P::ADMIN_VIEW, P::ADMIN_MANAGE_SETTINGS], ['admin.expense-categories.index']),
            new Page('admin.audit', '/admin/audit', [P::ADMIN_VIEW, P::ADMIN_VIEW_AUDIT_LOG], ['admin.audit-log']),
            new Page('admin.errors', '/admin/errors', [P::ADMIN_VIEW, P::ADMIN_VIEW_ERRORS], ['admin.legal-work']),
            new Page('admin.integrations', '/admin/integrations', [P::ADMIN_VIEW, P::ADMIN_MANAGE_INTEGRATIONS], ['admin.integrations.index']),
        ];
    }
}
