<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Insights\Watch\KnowsWhatStands;
use App\Domain\Intelligence\Insights\Watch\SaysWhatItCouldNotCompare;
use App\Domain\Intelligence\Insights\Watch\WhatStands;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * One question of a guardian over what the connected sources tell of a company. What is asked is worked out where
 * the page that shows it works it out; here it is only weighed against what is usual for this company. Too little
 * to go on is told as that, and never as "nothing found".
 */
abstract class OverACompany implements AnswersNobody, Detector, KnowsWhatStands, SaysWhatItCouldNotCompare
{
    use HasLimits;

    /** @var array<string, string> */
    protected const USUAL = [];

    /** @var list<string> the limits a sensitivity moves */
    protected const SCALES = [];

    /** More than this in one matter are told by how much there is of it, and not each by itself. */
    private const NAMED_AT_MOST = 300;

    private ?WhatStands $stands = null;

    /** @var array<string, true> the subjects of which nobody can say now whether it still is so */
    private array $unknown = [];

    /**
     * @param  string  $key  of the question, for several may be answered by one class
     * @param  string  $right  what opens the page it is shown on
     * @param  list<string>  $also  what else a reader of its figures needs
     */
    public function __construct(protected readonly string $key, protected readonly string $right, protected readonly array $also = []) {}

    public function key(): string
    {
        return $this->key;
    }

    public function permission(): string
    {
        return $this->right;
    }

    public function usual(): array
    {
        return static::USUAL;
    }

    public function scales(): array
    {
        return static::SCALES;
    }

    public function alsoNeeds(Insight $found): array
    {
        return $this->also;
    }

    public function knowing(WhatStands $its): static
    {
        $other = clone $this;
        $other->stands = $its;

        return $other;
    }

    public function notCompared(): array
    {
        return array_map(strval(...), array_keys($this->unknown));
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $this->unknown = [];

        [$found, $why] = [[], null];

        foreach (LegalEntity::query()->whereKey($context->entityIds)->orderBy('id')->get() as $company) {
            $its = $this->look($company, $context->range, $context);

            if ($its instanceof Unavailable) {
                $why ??= $its;
            } else {
                array_push($found, ...$its);
            }
        }

        // Where one of several could be judged, what it found is told. What could not be is only told where there is nothing else.
        return $found === [] && $why !== null ? $why : $found;
    }

    /** @return list<Insight>|Unavailable */
    abstract protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable;

    /**
     * @param  string  $word  what was found: its title, its sentence, its next step and what else it can be stand under it
     * @param  array<string, mixed>  $with  what these sentences name
     * @param  array<string, scalar|null>  $told  the figures; one named `change_percent`, `points` or `days` says when it is news again
     * @param  array{0: string, 1: array<string, scalar>}  $where
     * @param  list<Said>  $limits  what is not known of it, beside what else it can be
     * @param  ?DateRange  $over  where it rests on other days than were asked about
     * @param  list<array{id: string, on: string|null}>  $happened  what happened in it, each by its own name, where whoever judged one has not judged the next
     */
    protected function found(string $word, array $with, string $severity, array $told, BigDecimal|int $weight, array $where, ?string $subject = null, string $direction = Insight::FLAT, array $limits = [], ?DateRange $over = null, array $happened = []): Insight
    {
        return new Insight(
            $this->key, $severity, self::both(self::say("found.{$word}", $with)), self::both(self::say("found.{$word}_body", $with)), $told, ['route' => $where[0], 'query' => $where[1]], self::both(self::say("how.{$word}")), $direction,
            weight: BigDecimal::of($weight)->abs()->toFloat(), subject: $subject, period: $over === null ? null : ['start' => $over->startDate(), 'end' => $over->endDate()], action: self::both(self::say("next.{$word}", $with)),
            limitations: array_map(self::both(...), [...$limits, self::say("else.{$word}")]), happened: count($happened) > self::NAMED_AT_MOST ? [] : $happened,
        );
    }

    /** What became of the earlier answers. */
    protected function stands(): WhatStands
    {
        return $this->stands ?? new WhatStands;
    }

    /** Nobody can say now whether this still is so, and so it is not over. */
    protected function leftUnknown(string ...$subjects): void
    {
        $this->unknown += array_fill_keys($subjects, true);
    }

    /** @param  array<string, mixed>  $with */
    protected static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_guard.'.$what, $with);
    }

    /** @return array{en: string, ar: string} */
    protected static function both(Said $said): array
    {
        return ['en' => $said->in('en'), 'ar' => $said->in('ar')];
    }

    /** That it could not be judged is an answer of its own. @param  array<string, mixed>  $with */
    protected static function cannot(string $why, array $with = []): Unavailable
    {
        return new Unavailable(Unavailable::METRIC_UNAVAILABLE, self::both(self::say('cannot.'.$why, $with)));
    }

    protected static function amount(Money $amount): string
    {
        return $amount->rounded()->toResponseString().' '.$amount->currency;
    }

    protected static function words(Metric $one, string $unit = ''): string
    {
        return $one->money() !== null ? self::amount($one->money()) : ($one->isAvailable() ? self::short((string) $one->decimal()).$unit : '');
    }

    protected static function short(BigDecimal|string|int $number, int $places = 1): string
    {
        return (string) BigDecimal::of($number)->toScale($places, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }

    /** The number behind a figure, or null where there is none. */
    protected static function number(?Metric $one): ?BigDecimal
    {
        return $one === null || ! $one->isAvailable() ? null : BigDecimal::of((string) ($one->money()?->amount ?? $one->decimal()));
    }

    /** By how many of a hundred it moved. Null where there was nothing before. */
    protected static function percent(BigDecimal $was, BigDecimal $is): ?BigDecimal
    {
        return $was->isZero() ? null : $is->minus($was)->multipliedBy(100)->dividedBy($was->abs(), 1, RoundingMode::HalfUp);
    }

    protected function isGrave(BigDecimal|int $size, string $from = 'urgent'): string
    {
        return BigDecimal::of($size)->abs()->isGreaterThanOrEqualTo($this->at($from)) ? Insight::URGENT : Insight::NOTABLE;
    }
}
