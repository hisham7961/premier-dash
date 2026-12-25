<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Skills\OfficeNeeds;
use App\Domain\Workforce\Staff\DepartmentDesk;
use App\Models\AiModel;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\StrategyBrand;
use App\Models\StrategyPresencePlace;
use App\Models\StrategyProfileVersion;
use App\Models\StrategyRival;
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * Whether an office has what a role of the catalogue is made for: books, stock, approved rules, a list of rivals. Looked
 * up in the records themselves for whoever asks. `null` where they may not see the records it would be read from, which
 * is told as that and never as missing.
 */
final readonly class RoleNeeds
{
    /** What only a connected Odoo account tells. */
    private const IN_ODOO = ['bank', 'sales', 'customers', 'products', 'stock', 'purchases', 'sync'];

    public const ALL = ['books', 'subscriptions', ...self::IN_ODOO, 'documents', 'law_register', 'profile', 'brands', 'rivals', 'digital_presence', 'public_research', 'models'];

    public function __construct(private OfficeNeeds $there, private RulesInForce $rules, private DepartmentDesk $departments, private EntityClock $clock) {}

    /**
     * @return array<string, bool|null> by need
     */
    public function in(WorkforceOffice $office, User $reader): array
    {
        $has = fn (string ...$needs): bool => $this->there->missing(array_values($needs), $office) === [];
        $told = static fn (string $right, bool $is): ?bool => OfficesInReach::holdsFor($reader, $right, $office) ? $is : null;
        $companies = $office->companyIds();
        $odoo = $has(OfficeNeeds::BOOKS_IN_ODOO);

        return [
            'books' => $odoo || $has(OfficeNeeds::BOOKS),
            // What a company sells again and again is in its accounts, and is looked for where it said that it does so.
            'subscriptions' => $odoo && $has(OfficeNeeds::ACTIVITY.'saas|services|software'),
            ...array_fill_keys(self::IN_ODOO, $odoo),
            'documents' => $told(P::LEGAL_VIEW, LegalDocument::query()->whereIn('legal_entity_id', $companies)->exists()),
            'law_register' => $told(P::LEGAL_VIEW, $this->hasRules($companies)),
            'profile' => $this->departments->activities($office) !== [] ? true : $told(P::STRATEGY_VIEW, StrategyProfileVersion::query()->whereIn('legal_entity_id', $companies)->exists()),
            'brands' => $told(P::STRATEGY_VIEW, StrategyBrand::query()->whereIn('legal_entity_id', $companies)->exists()),
            'rivals' => $told(P::STRATEGY_VIEW, StrategyRival::query()->whereIn('legal_entity_id', $companies)->exists()),
            'digital_presence' => $told(P::STRATEGY_VIEW, StrategyPresencePlace::query()->whereIn('legal_entity_id', $companies)->exists()),
            'public_research' => $has(OfficeNeeds::STRATEGY),
            'models' => AiModel::query()->where('is_enabled', true)->whereHas('provider', static fn ($one) => $one->where('is_enabled', true))->exists(),
        ];
    }

    /** @param  list<int>  $companies */
    private function hasRules(array $companies): bool
    {
        return LegalEntity::query()->whereKey($companies)->get()->contains(function (LegalEntity $company): bool {
            $today = $this->clock->today($company)->toDateString();

            return array_any(EntityJurisdictions::idsOn($company, $today), fn (int $one): bool => $this->rules->covers($one, $today));
        });
    }
}
