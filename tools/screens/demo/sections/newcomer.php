<?php

declare(strict_types=1);

/*
 * Two people on their first day. One may do everything, for a company that was connected this morning
 * and has nothing recorded, so that every page can be read as it stands before anything is on it. The
 * other has still to replace the password they were given.
 *
 * It comes after every other section: a third company is no part of what those tell.
 */

use App\Domain\Access\Permissions;
use App\Models\Company;

return static function (LegalDemoWorld $world): void {
    $world->afterwards[] = static function () use ($world): void {
        $first = Company::query()->orderBy('id')->firstOrFail();
        $company = Company::query()->create([
            'odoo_connection_id' => $first->odoo_connection_id, 'odoo_id' => 1 + (int) Company::query()->where('odoo_connection_id', $first->odoo_connection_id)->max('odoo_id'),
            'name' => 'Cedarline Laboratories', 'legal_name' => 'Cedarline Laboratories', 'country_code' => 'KW', 'currency_code' => 'KWD',
            'is_active' => true, 'is_selected' => true, 'sequence' => 1 + (int) Company::query()->max('sequence'), 'synced_at' => now(),
        ]);

        $entity = (int) $world->call($world->owner, 'POST', '/legal/entities', [
            'name' => 'Cedarline Laboratories W.L.L.', 'name_ar' => 'مختبرات خط الأرز ذ.م.م', 'country_code' => 'KW',
            'jurisdiction_id' => $world->kuwait->id, 'functional_currency' => 'KWD',
        ])['data']['id'];
        $link = $world->call($world->owner, 'POST', "/legal/entities/{$entity}/companies", ['company_id' => $company->id]);
        $world->call($world->owner, 'POST', "/legal/entities/{$entity}/companies/{$link['data']['id']}/verify");

        $newcomer = $world->person('Newcomer', 'newcomer@example.test', array_keys(Permissions::catalogue()));
        $newcomer->companies()->sync([$company->id]);
        $newcomer->legalEntities()->sync([$entity]);

        $starter = $world->person('Starter', 'starter@example.test', [Permissions::LEGAL_VIEW]);
        $starter->forceFill(['must_change_password' => true])->save();

        $world->tokens['newcomer'] = $world->token($newcomer);
        $world->tokens['starter'] = $world->token($starter);
    };
};
