<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Strategy\Said;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * A question a guardian puts to the supply of a company, answered by the engines of the pages and by no others. What is
 * found names the goods, the numbers and where to look, and never who is to blame.
 */
abstract class OverSupply implements AnswersNobody, Detector
{
    use HasLimits;

    protected const USUAL = [];

    protected const SCALES = [];

    /** What has to be told of at all, and the right that lets the books of the company tell it as well. */
    protected const RESTS_ON = 'supplies';

    protected const BOOKS = Permissions::PURCHASES_VIEW;

    /** More of one kind are on the page. */
    protected const MOST = 5;

    public function usual(): array
    {
        return static::USUAL;
    }

    public function scales(): array
    {
        return static::SCALES;
    }

    public function permission(): string
    {
        return Permissions::ENTERPRISE_VIEW_SUPPLY;
    }

    public function alsoNeeds(Insight $found): array
    {
        return static::BOOKS === '' ? [] : [static::BOOKS];
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $withBooks = static::BOOKS !== '' && $context->can(static::BOOKS);

        if ($context->entityIds === [] || (! SupplyCoverage::tellsAny($context->entityIds, static::RESTS_ON) && ! ($withBooks && array_any($context->entityIds, static fn (int $one): bool => Stock::booksOf($one) !== [])))) {
            return Unavailable::metricUnavailable('supply_'.static::RESTS_ON);
        }

        return $this->look($context, $context->entityIds, $withBooks);
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<Insight>|Unavailable
     */
    abstract protected function look(MetricContext $context, array $companies, bool $withBooks): array|Unavailable;

    /**
     * @param  array<string, mixed>  $with  what the two sentences name
     * @param  array<string, scalar|null>  $told
     * @param  array<string, string>  $where  beside the view
     */
    protected function found(string $title, array $with, string $severity, string $view, array $told, BigDecimal|int $weight, ?string $subject, string $else, array $where = [], string $direction = Insight::FLAT): Insight
    {
        return new Insight(
            $this->key(), $severity, self::both(self::say("found.{$title}", $with)), self::both(self::say("found.{$title}_body", $with)), $told, ['route' => '/enterprise/supply', 'query' => ['view' => 'supply.'.$view, ...$where]],
            self::both(self::say('found.method')), $direction, weight: BigDecimal::of($weight)->abs()->toFloat(), subject: $subject, limitations: [self::both(self::say('found.else.'.$else))],
        );
    }

    /** @param  array<string, mixed>  $with */
    protected static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_supply.'.$what, $with);
    }

    protected static function short(string|BigDecimal $number): string
    {
        return (string) BigDecimal::of($number)->strippedOfTrailingZeros();
    }

    /** @return array{en: string, ar: string} */
    private static function both(Said $said): array
    {
        return ['en' => $said->in('en'), 'ar' => $said->in('ar')];
    }
}
