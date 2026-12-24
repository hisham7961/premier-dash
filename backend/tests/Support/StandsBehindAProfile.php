<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\BrandBook;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Models\LegalEntity;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\User;

/**
 * The confirmed rows a profile written by hand would have been made from, with their marks. A word leaves only
 * as long as what stands behind it does, so a test that sends words out needs them.
 */
trait StandsBehindAProfile
{
    /** @param  array<string, list<Statement>>  $sections  brands and offers under `brand:1`, `offer:1` and so on */
    private function standBehind(LegalEntity $company, array $sections, User $by): void
    {
        foreach ($sections as $section => $statements) {
            foreach ($statements as $one) {
                if (in_array($section, [Section::BRANDS, Section::OFFERS], true)) {
                    $row = $section === Section::BRANDS ? new StrategyBrand : new StrategyOffer(['kind' => $one->value['kind'] ?? 'product', 'links' => []]);
                    $row->forceFill([
                        'id' => (int) substr((string) strrchr($one->key, ':'), 1), 'legal_entity_id' => $company->id, 'name' => $one->value['name'], 'name_ar' => $one->value['name_ar'] ?? null,
                        'folded' => BrandBook::folded($one->value['name']), 'origin' => Origin::PERSON, 'state' => StrategyBrand::CONFIRMED, 'decided_by' => $by->id, 'decided_at' => now(),
                        'stated_by' => $by->id, 'why' => [], 'needs' => $one->needs, 'is_public' => $one->isPublic && $one->needs === [],
                    ])->save();
                } elseif (! in_array($section, [Section::ASSETS, Section::ALIASES], true)) {
                    app(FactBook::class)->state($company, new FactDraft($section, $one->key, $one->value, Origin::PERSON, 'by-hand:'.$one->key, now()->toDateString(), language: $one->language, market: $one->market, needs: $one->needs), $by, isPublic: $one->isPublic);
                }
            }
        }
    }
}
