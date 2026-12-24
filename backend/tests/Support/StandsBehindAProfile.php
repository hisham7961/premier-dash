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
use App\Models\StrategyProfileFact;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The confirmed rows a profile written by hand would have been made from, with their marks. A word leaves only
 * as long as what stands behind it does, so a test that sends words out needs them.
 */
trait StandsBehindAProfile
{
    /**
     * Written again for the same company, a row is changed and not made twice. A number another company's row
     * has already is another one here, which is why the statements come back.
     *
     * @param  array<string, list<Statement>>  $sections  brands and offers under `brand:1`, `offer:1` and so on
     * @return array<string, list<Statement>>
     */
    private function standBehind(LegalEntity $company, array $sections, User $by): array
    {
        foreach ($sections as $section => $statements) {
            foreach ($statements as $at => $one) {
                if (in_array($section, [Section::BRANDS, Section::OFFERS], true)) {
                    $sections[$section][$at] = $this->rowBehind($company, $section, $one, $by);
                } elseif (! in_array($section, [Section::ASSETS, Section::ALIASES], true)) {
                    $holds = app(FactBook::class)->at($company, $section, $one->key, $one->market)->firstWhere('state', StrategyProfileFact::CONFIRMED);
                    app(FactBook::class)->state($company, new FactDraft($section, $one->key, $one->value, Origin::PERSON, 'by-hand:'.$one->key, now()->toDateString(), language: $one->language, market: $one->market, needs: $one->needs), $by, $holds?->id, isPublic: $one->isPublic);
                }
            }
        }

        return $sections;
    }

    private function rowBehind(LegalEntity $company, string $section, Statement $one, User $by): Statement
    {
        $model = $section === Section::BRANDS ? StrategyBrand::class : StrategyOffer::class;
        $id = (int) substr((string) strrchr($one->key, ':'), 1);
        $row = $model::query()->withoutGlobalScopes()->find($id);

        if ($row !== null && (int) $row->legal_entity_id !== (int) $company->id) {
            $id += 1000 * (int) $company->id;
            $row = $model::query()->withoutGlobalScopes()->find($id);
        }

        ($row ?? new $model($section === Section::BRANDS ? [] : ['kind' => $one->value['kind'] ?? 'product', 'links' => []]))->forceFill([
            'id' => $id, 'legal_entity_id' => $company->id, 'name' => $one->value['name'], 'name_ar' => $one->value['name_ar'] ?? null,
            'folded' => BrandBook::folded($one->value['name']), 'origin' => Origin::PERSON, 'state' => StrategyBrand::CONFIRMED, 'decided_by' => $by->id, 'decided_at' => now(),
            'stated_by' => $by->id, 'why' => [], 'needs' => $one->needs, 'is_public' => $one->isPublic && $one->needs === [],
        ])->save();

        // The number was chosen here, and the database counts on from its own: a row the application makes next would meet this one.
        $table = (new $model)->getTable();
        DB::select("select setval(pg_get_serial_sequence('{$table}', 'id'), greatest((select max(id) from {$table}), nextval(pg_get_serial_sequence('{$table}', 'id'))))");

        return new Statement(strstr($one->key, ':', true).':'.$id, $one->value, $one->standing, $one->evidenceIds, $one->language, $one->market, $one->on, $one->needs, $one->isPublic);
    }
}
