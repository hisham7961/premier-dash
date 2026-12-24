<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Chances\FindsChances;
use App\Domain\Strategy\Chances\FollowsChances;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityLook;
use App\Models\StrategyProfileVersion;
use App\Models\WorkTurn;
use Illuminate\Support\Facades\DB;

/** A company whose books and profile leave something to be done about. */
trait ChancesInACompany
{
    use GuardedCompany;

    private function chancesFrom(string $morning = '2026-07-06 08:00:00', array $with = []): void
    {
        $this->guardFrom($morning, [...self::READS_ALL, P::STRATEGY_APPROVE, P::STRATEGY_EXPORT, P::REPORTS_EXPORT, P::LEGAL_VIEW, P::SALES_VIEW_SUBSCRIPTIONS, ...$with]);
    }

    /** @param  array<string, list<Statement>>  $sections */
    private function profiled(array $sections = [], ?LegalEntity $company = null): StrategyProfileVersion
    {
        $company ??= $this->ours;

        return $this->unattended($company, fn (): StrategyProfileVersion => StrategyProfileVersion::make($company, $sections, $this->owner, 'For the test'));
    }

    private static function says(string $key, array $value, array $needs = []): Statement
    {
        return new Statement($key, $value, Standing::OWNER_STATED, needs: $needs);
    }

    /** @return array<string, list<Statement>> */
    private static function usualProfile(): array
    {
        return [
            Section::MARKETS => [self::says('market:BH', ['country' => 'BH', 'state' => 'present', 'name' => 'Bahrain', 'name_ar' => 'البحرين']), self::says('market:KW', ['country' => 'KW', 'state' => 'planned', 'name' => 'Kuwait', 'name_ar' => 'الكويت'])],
            Section::GOALS => [self::says('goal:kuwait', ['name' => 'Be in Kuwait by spring', 'name_ar' => 'أن نكون في الكويت قبل الربيع'])],
            Section::LIMITS => [self::says('limit:budget', ['kind' => 'budget', 'amount' => '9000', 'currency' => 'KWD'])],
        ];
    }

    /** What the reader does after a step: a line knows its product. */
    private function linesKnowTheirProducts(string $lines = 'sales_order_items'): void
    {
        DB::statement("update {$lines} l set product_id = p.id from products p where p.odoo_id = l.product_odoo_id and p.odoo_connection_id = l.odoo_connection_id");
    }

    private function findChances(?LegalEntity $company = null): ?WorkTurn
    {
        return $this->turn(FindsChances::NAME, $company);
    }

    private function followChances(?LegalEntity $company = null): ?WorkTurn
    {
        return $this->turn(FollowsChances::NAME, $company);
    }

    private function chance(string $idea, ?LegalEntity $company = null): ?StrategyOpportunity
    {
        return $this->unattended($company ?? $this->ours, static fn (): ?StrategyOpportunity => StrategyOpportunity::query()->where('idea', $idea)->orderBy('id')->first());
    }

    /** @return array<string, string> what each question of the last look came to */
    private function answers(?LegalEntity $company = null): array
    {
        return $this->unattended($company ?? $this->ours, static fn (): array => array_column(StrategyOpportunityLook::query()->orderByDesc('id')->firstOrFail()->checks, 'state', 'question'));
    }

    private function chancesAt(string $path = '', ?LegalEntity $company = null): string
    {
        return '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/opportunities'.$path;
    }
}
