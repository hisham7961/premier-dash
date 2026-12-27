<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Things\Views\Product360;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\Commerce\SoldElsewhere;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Chances\ChanceType;
use App\Domain\Strategy\Chances\Finders\Answer;
use App\Domain\Strategy\Chances\Finders\Finder;
use App\Domain\Strategy\Chances\Finders\Sign;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;

/**
 * Where something could be sold as well. A reader sees it beside the channels, and the search for opportunities of the
 * company takes it from here each day: it becomes one opportunity with a first check, and what is decided is decided there.
 * No article is put into any store.
 */
final readonly class Elsewhere implements Finder
{
    private const int DAYS = 90;

    private const array NEEDS = [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE];

    public function __construct(private SoldElsewhere $sold, private CompanyContext $companies, private InsideOneCompany $inside) {}

    /** @return list<array{key: string, about: Said|string, where: Said, seen: Said, first: Said, link: ?string}> */
    public function ideas(MetricContext $context, int $most): array
    {
        $ideas = [];

        foreach ($this->sold->countries($context, $context->previousPeriod()) as $one) {
            $ideas[] = ['key' => "country-{$one['company']}-{$one['country']}", 'about' => Countries::called($one['country']), 'where' => self::say('elsewhere.a_country'), 'seen' => self::say('elsewhere.country_seen', ['n' => $one['orders'], 'before' => $one['before']]),
                'first' => self::say('elsewhere.country_first'), 'link' => '/enterprise/commerce?'.http_build_query(['view' => 'commerce.orders', 'country' => $one['country'], 'entity' => $one['company']])];
        }

        foreach ($this->sold->articles($context, $most) as $one) {
            $ideas[] = ['key' => "article-{$one['article']}", 'about' => $one['name'], 'where' => self::say('elsewhere.in_stores', ['stores' => implode(', ', $one['not_in'])]), 'seen' => self::say('elsewhere.article_seen', ['n' => $one['orders'], 'stores' => implode(', ', $one['in'])]),
                'first' => self::say('elsewhere.article_first'), 'link' => '/enterprise/commerce?'.http_build_query(['view' => Product360::KEY, 'product' => $one['article'], 'entity' => $one['company']])];
        }

        return array_slice($ideas, 0, $most);
    }

    public function questions(Knowledge $who): array
    {
        return ['article_in_another_store' => self::NEEDS, 'country_that_orders' => self::NEEDS];
    }

    public function ask(string $question, Knowledge $who, CarbonImmutable $today, ?string $since): Answer
    {
        $company = $who->company;
        $days = DateRange::of($today->subDays(self::DAYS)->toDateString(), $today->subDay()->toDateString(), 'custom');

        return $this->inside->run($company, function () use ($question, $company, $days, $today): Answer {
            $context = MetricContext::from($this->companies, $days, FigureNow::currencyOf($company));

            return Answer::of($question === 'country_that_orders'
                ? array_map(fn (array $one): Sign => $this->sign($question, ChanceType::MARKET, 'market', 'country:'.$one['country'], Countries::called($one['country']), ['n' => $one['orders'], 'before' => $one['before']], 'country', $one, $days, $today), $this->sold->countries($context, $context->previousPeriod()))
                : array_map(fn (array $one): Sign => $this->sign($question, ChanceType::DISTRIBUTION, 'channel', 'article:'.$one['article'], $one['name'], ['n' => $one['orders'], 'stores' => implode(', ', $one['in']), 'not_in' => implode(', ', $one['not_in'])], 'article', $one, $days, $today), $this->sold->articles($context, 5)), $days->endDate());
        });
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  array<string, mixed>  $one
     */
    private function sign(string $question, string $type, string $scope, string $subject, Said|string $name, array $with, string $about, array $one, DateRange $days, CarbonImmutable $today): Sign
    {
        $in = static fn (string $what): array => array_combine(['en', 'ar'], array_map(static fn (string $locale): string => (string) __("enterprise_commerce.elsewhere.{$about}_{$what}", ['name' => $name instanceof Said ? $name->in($locale) : $name, ...$with], $locale), ['en', 'ar']));

        return new Sign(
            finder: $question, type: $type, scope: $scope, idea: $about === 'country' ? 'sell_in_country' : 'sell_in_another_store', subject: $subject, title: $in('title'), titled: $in('seen_of'), told: $in('told'), method: $in('method'),
            figures: ['orders' => $one['orders']], size: (string) $one['orders'], strength: 'fair', limitations: [$in('limit')], days: [$days->startDate(), $days->endDate()], asOf: $today->utc(), country: $about === 'country' ? $one['country'] : null,
            link: '/enterprise/commerce?'.http_build_query($about === 'country' ? ['view' => 'commerce.orders', 'country' => $one['country'], 'entity' => $one['company']] : ['view' => Product360::KEY, 'product' => $one['article'], 'entity' => $one['company']]),
            companyIds: [$one['company']], needs: self::NEEDS, firstStep: self::say("elsewhere.{$about}_first"),
        );
    }

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_commerce.'.$what, $with);
    }
}
