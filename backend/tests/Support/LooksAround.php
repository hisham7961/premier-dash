<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Research\Allowance;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\WebSearch;
use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Discovery\ResearchRuns;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyFind;
use App\Models\StrategyProfileVersion;
use App\Models\StrategyResearchRun;

/** Companies with a profile, an invented web, and somebody who answers searches with what the test wrote down. */
trait LooksAround
{
    use InventedWeb;
    use StandsBehindAProfile;
    use StrategyWorld;

    /** @var \ArrayObject<int, string> the words that left, in their order */
    private \ArrayObject $searched;

    /** @param  array<string, list<string>>|SearchAnswer  $answers  a word of the search => addresses, or one answer to everything */
    private function searchFinds(array|SearchAnswer $answers): void
    {
        $this->searched ??= new \ArrayObject;
        $this->app->instance(WebSearch::class, new readonly class($answers, $this->searched) implements WebSearch
        {
            /** @param  array<string, list<string>>|SearchAnswer  $answers */
            public function __construct(private array|SearchAnswer $answers, private \ArrayObject $searched) {}

            public function find(SearchRequest $request, Allowance $allowance): SearchAnswer
            {
                if (! $allowance->take(Allowance::SEARCHES, 1)) {
                    return new SearchAnswer(SearchAnswer::OVER_BUDGET, reason: $allowance->why());
                }

                $this->searched->append($request->words);

                if ($this->answers instanceof SearchAnswer) {
                    return $this->answers;
                }

                foreach ($this->answers as $word => $addresses) {
                    if ($word === '' || str_contains($request->words, $word)) {
                        return new SearchAnswer(SearchAnswer::ANSWERED, array_map(static fn (string $one): SearchHit => new SearchHit($one, $one, ''), $addresses), 'invented');
                    }
                }

                return new SearchAnswer(SearchAnswer::ANSWERED, adapter: 'invented');
            }
        });
    }

    /** @param  array<string, mixed>  $value */
    private static function said(string $key, array $value, bool $isPublic = true): Statement
    {
        return new Statement($key, $value, Standing::OWNER_STATED, isPublic: $isPublic);
    }

    /** @param  array<string, list<Statement>>  $sections */
    private function profile(LegalEntity $company, array $sections): Knowledge
    {
        $this->unattended($company, fn () => StrategyProfileVersion::make($company, $this->standBehind($company, $sections, $this->owner), $this->owner));

        return $this->known($company);
    }

    private function known(LegalEntity $company): Knowledge
    {
        return $this->unattended($company, fn () => app(CompanyKnowledge::class)->of($company));
    }

    /** A shop for cosmetics in Kuwait, whose profile is as full as research wants it. @return array<string, list<Statement>> */
    private static function aShop(): array
    {
        return [
            Section::ACTIVITIES => [self::said('activity:1', ['name' => 'Cosmetics retail', 'name_ar' => 'بيع مستحضرات التجميل'])],
            Section::BRANDS => [self::said('brand:1', ['name' => 'Rosalie', 'role' => 'owner'])],
            Section::OFFERS => [
                self::said('offer:1', ['name' => 'Lipstick', 'name_ar' => 'أحمر شفاه', 'kind' => 'product', 'published' => [['price' => '4.000', 'currency' => 'KWD', 'country' => 'KW']]]),
                self::said('offer:2', ['name' => 'Face cream', 'name_ar' => 'كريم الوجه', 'kind' => 'product']),
                self::said('offer:3', ['name' => 'Winter serum', 'kind' => 'product'], isPublic: false),
            ],
            Section::MARKETS => [self::said('market:1', ['country' => 'KW', 'state' => 'present'])],
            Section::GOALS => [self::said('goal:1', ['name' => 'More shops'], isPublic: false)],
        ];
    }

    private function look(LegalEntity $company, Aim $aim): StrategyResearchRun
    {
        return $this->unattended($company, function () use ($company, $aim): StrategyResearchRun {
            $who = app(CompanyKnowledge::class)->of($company);
            [$run, $problems] = app(ResearchRuns::class)->start($who, $aim, null);
            $this->assertSame([], $problems);

            return app(ResearchRuns::class)->carryOn($run, $who, now()->addMinutes(5));
        });
    }

    /** @return array<string, StrategyFind> by the name of its site */
    private function finds(LegalEntity $company): array
    {
        return $this->unattended($company, fn () => StrategyFind::query()->where('legal_entity_id', $company->id)->with('party')->orderBy('id')->get()->keyBy('host')->all());
    }

    /** @return array{body: string} a page of a shop that sells the things named, with their prices */
    private static function shopPage(string $title, string $text, array $products, string $currency = 'KWD'): array
    {
        $things = '';

        foreach ($products as $name => $price) {
            $things .= '<script type="application/ld+json">'.json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'offers' => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => $currency, 'availability' => 'https://schema.org/InStock']]).'</script>';
        }

        return ['body' => "<html lang=\"en\"><head><title>{$title}</title><meta property=\"og:site_name\" content=\"{$title}\">{$things}</head><body><h1>{$title}</h1>{$text}</body></html>"];
    }
}
