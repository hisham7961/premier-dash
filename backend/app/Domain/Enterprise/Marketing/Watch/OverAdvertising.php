<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Strategy\Said;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * A question a guardian puts to the advertising of a company, answered by the engines of the pages and by no others. What
 * is found names what went together and where to look, and never a cause.
 */
abstract class OverAdvertising implements AnswersNobody, Detector
{
    use HasLimits;

    /** What each question of its own says, and nothing where it says nothing. */
    protected const USUAL = [];

    protected const SCALES = [];

    public function __construct(private readonly AdAccounts $accounts) {}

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
        return Permissions::ENTERPRISE_VIEW_MARKETING;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        if ($context->entityIds === [] || $this->accounts->of($context->entityIds) === []) {
            return Unavailable::metricUnavailable('ad_spend');
        }

        return $this->look(AdFigures::within($context, $user));
    }

    /** @return list<Insight>|Unavailable */
    abstract protected function look(AdFigures $figures): array|Unavailable;

    /** @param  array<string, scalar|null>  $told */
    protected function found(string $title, Said $body, string $severity, string $view, array $told, BigDecimal $weight, ?string $subject = null, string $direction = Insight::FLAT): Insight
    {
        return new Insight(
            $this->key(), $severity, self::both(self::say('found.'.$title)), self::both($body), $told, ['route' => '/enterprise/marketing', 'query' => ['view' => 'marketing.'.$view]],
            self::both(self::say('found.method')), $direction, weight: $weight->abs()->toFloat(), subject: $subject, limitations: [self::both(self::say('else.no_cause'))],
        );
    }

    /** @param  array<string, mixed>  $with */
    protected static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_marketing.'.$what, $with);
    }

    protected static function number(Metric $one): BigDecimal
    {
        return BigDecimal::of((string) ($one->decimal() ?? '0'));
    }

    /** @return array{en: string, ar: string} */
    private static function both(Said $said): array
    {
        return ['en' => $said->in('en'), 'ar' => $said->in('ar')];
    }
}
