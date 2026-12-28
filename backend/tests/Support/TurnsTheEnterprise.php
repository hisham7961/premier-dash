<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AppSetting;
use App\Models\EnterpriseSwitchRow;
use App\Models\LegalEntity;

/** Turns the connectivity center on and off, in a test that has an `$owner`. */
trait TurnsTheEnterprise
{
    /** On or off, for the installation or for one company, without asking who may. */
    private function turnTheEnterprise(bool $on, ?LegalEntity $company = null): void
    {
        if ($company === null) {
            AppSetting::set('enterprise.center', ['on' => $on, 'since' => now()->toIso8601String(), 'by' => (int) $this->owner->id, 'reason' => null], 'enterprise');

            return;
        }

        EnterpriseSwitchRow::query()->withoutLegalEntityScope()->updateOrCreate(
            ['legal_entity_id' => $company->id],
            ['is_on' => $on, 'turned_at' => now(), 'turned_by' => $this->owner->id],
        );
    }
}
