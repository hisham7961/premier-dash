<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use Illuminate\Support\Facades\DB;

/** Writes down that something changed. Whether that is worth a look is decided once the changes have settled. */
final class GuardHears implements HearsOfAChange
{
    public function changed(LegalEntity $company, Change $change): void
    {
        DB::transaction(static function () use ($company, $change): void {
            $its = StrategyGuardian::query()->where('legal_entity_id', $company->id)->whereIn('guardian', Due::whoHears($change->kind))
                ->where('is_on', true)->where('hears_changes', true)->lockForUpdate()->get();

            foreach ($its as $guardian) {
                $guardian->forceFill([
                    'heard' => [...$guardian->heard, 'kinds' => array_values(array_unique([...$guardian->heard['kinds'] ?? [], $change->kind]))],
                    'heard_since' => $guardian->heard_since ?? now(), 'heard_last' => now(),
                ])->save();
            }
        });
    }
}
