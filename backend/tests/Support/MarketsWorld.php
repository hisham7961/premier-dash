<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use Illuminate\Testing\TestResponse;

/** Companies with a profile and a few markets. Every place is real and every number about one is invented. */
trait MarketsWorld
{
    use StrategyWorld;

    /**
     * @param  array<string, string>  $markets  country and `present` or `planned`
     * @param  array<string, array<string, mixed>>  $offers  by their key
     * @param  array<string, list<Statement>>  $more  other sections
     */
    private function weAre(LegalEntity $company, array $markets = ['BH' => 'present'], array $offers = [], array $more = []): Knowledge
    {
        $offers = $offers === [] ? ['offer:cream' => ['name' => 'Rose cream', 'name_ar' => 'كريم الورد', 'kind' => 'product'], 'offer:soap' => ['name' => 'Olive soap', 'kind' => 'product']] : $offers;

        return $this->unattended($company, function () use ($company, $markets, $offers, $more): Knowledge {
            StrategyProfileVersion::make($company, [
                Section::ACTIVITIES => [self::says('activity:care', 'Personal care')],
                Section::OFFERS => array_map(self::says(...), array_keys($offers), array_values($offers)),
                Section::MARKETS => array_map(static fn (string $country, string $state): Statement => self::says('market:'.strtolower($country), ['country' => $country, 'state' => $state], $country), array_keys($markets), array_values($markets)),
                ...$more,
            ], $this->owner);

            return app(CompanyKnowledge::class)->of($company);
        });
    }

    /** @param  list<string>  $needs */
    private static function says(string $key, mixed $value, ?string $market = null, array $needs = []): Statement
    {
        return new Statement($key, $value, Standing::OWNER_STATED, market: $market, needs: $needs);
    }

    private function place(string $country, string $name, ?Jurisdiction $above = null, string $level = 'country', ?string $currency = null): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $level === 'country' ? $country : strtoupper(substr(md5($name), 0, 8)), 'name' => $name, 'level' => $level, 'country_code' => $country,
            'parent_id' => $above?->id, 'currency_code' => $currency, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN, 'is_active' => true,
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function named(string $country, array $with = [], ?LegalEntity $company = null): int
    {
        return $this->say('POST', 'markets', ['kind' => 'country', 'country' => $country, ...$with], $company)->assertCreated()->json('data.id');
    }

    /** @param  array<string, mixed>  $with */
    private function known(int $market, array $with, ?LegalEntity $company = null): TestResponse
    {
        return $this->say('POST', "markets/{$market}/facts", ['basis' => 'stated', 'seen_on' => '2027-06-10', ...$with], $company);
    }

    private function paper(LegalEntity $company, string $text = 'Certificate, page 1'): int
    {
        return $this->unattended($company, static fn (): int => (int) app(EvidenceDesk::class)->keep($company, new EvidenceDraft(
            EvidenceKind::DOCUMENT, ['attachment_id' => 1], Standing::OWNER_STATED, Said::of('strategy_markets.in_words', ['words' => $text]),
        ))->id);
    }

    /** @param  array<string, mixed>  $with */
    private function say(string $how, string $where, array $with = [], ?LegalEntity $company = null): TestResponse
    {
        return $this->actingAs($this->insider)->json($how, '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/'.$where, $with);
    }
}
