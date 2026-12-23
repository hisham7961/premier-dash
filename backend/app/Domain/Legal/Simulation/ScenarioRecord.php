<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\KnownAmount;
use App\Domain\Legal\Derived\LimitCurrency;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\RulePlace;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;

/**
 * Everything a scenario read that was neither its author's words nor a rule.
 *
 * The books, the facts on file about an entity, a researched schedule. Each is read once and
 * remembered under a name, so that the answer can be worked out again from exactly what it rested
 * on: a figure that cannot be reproduced cannot be defended a year later.
 *
 * Protected facts pass through and are never remembered. A run is a stored row, and a shareholder's
 * name has no business in one.
 */
final class ScenarioRecord
{
    /** @var array<string, mixed> */
    private array $read = [];

    /** @var list<string> */
    private array $strayed = [];

    /** @param  array<string, mixed>|null  $recorded  what an earlier run read, or null to read now */
    private function __construct(private readonly ?array $recorded, private readonly DerivedFigures $figures) {}

    public static function live(DerivedFigures $figures = new DerivedFigures): self
    {
        return new self(null, $figures);
    }

    /** @param  array<string, mixed>  $recorded */
    public static function of(array $recorded): self
    {
        return new self($recorded, new DerivedFigures);
    }

    /**
     * Read something once. It has to be something JSON can hold.
     *
     * @param  Closure(): mixed  $now
     * @param  string|null  $formerly  the name an earlier version of this product kept it under
     */
    public function remember(string $key, Closure $now, ?string $formerly = null): mixed
    {
        if (array_key_exists($key, $this->read)) {
            return $this->read[$key];
        }

        if ($this->recorded !== null && $formerly !== null && ! array_key_exists($key, $this->recorded) && array_key_exists($formerly, $this->recorded)) {
            return $this->read[$key] = $this->recorded[$formerly];
        }

        if ($this->recorded !== null && array_key_exists($key, $this->recorded)) {
            return $this->read[$key] = $this->recorded[$key];
        }

        if ($this->recorded !== null) {
            $this->strayed[] = $key;
        }

        return $this->read[$key] = $now();
    }

    /**
     * A figure from an entity's books over a window, and of one country or state where it is of one.
     *
     * @param  LimitCurrency|null  $in  the limit it is for, where its rule says at which exchange rate
     */
    public function figure(LegalEntity $entity, string $figure, string $window, CarbonImmutable $asOf, ?string $country = null, ?string $state = null, ?LimitCurrency $in = null): Metric
    {
        return self::toMetric($this->remember(
            implode('|', ['figure', $entity->id, $figure, $window, $asOf->toDateString(), ...array_filter([$country, $state, $in?->key()])]),
            fn (): array => self::fromMetric(self::whole($this->figures->for($entity, $figure, $window, $asOf, $country, $state, $in))),
        ));
    }

    /** An amount supposed, in the currency of a limit: at the rate its rule names, or at that of this day. */
    public function broughtIn(Money $amount, LimitCurrency $in, CarbonImmutable $on): Metric
    {
        return self::toMetric($this->remember(
            implode('|', ['brought_in', $amount->toDecimalString(), $amount->currency, $in->key(), $on->toDateString()]),
            static fn (): array => self::fromMetric($in->broughtIn(Metric::ok($amount), $on)),
        ));
    }

    /**
     * A figure with both its ends, where some of the sales behind it cannot be placed. One end alone
     * would be held against a limit as if it were all of it.
     *
     * @param  array<string, mixed>  $computed  as {@see DerivedFigures::for()} answers
     */
    private static function whole(array $computed): Metric
    {
        $known = $computed['known'] ?? null;

        // An amount that may be more, with nothing to say how much, is not one to suppose something on top of.
        if (($computed['lacks'] ?? []) !== [] && $computed['metric']->isAvailable()) {
            return Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE, implode(' ', array_column($computed['lacks'], 'en')), [], implode(' ', array_column($computed['lacks'], 'ar')),
            );
        }

        if (! $known instanceof KnownAmount || $known->upTo === null) {
            return $computed['metric'];
        }

        $why = static fn (string $locale): string => (string) __('legal.rule_gap_'.$known->because, [], $locale);

        return Metric::range($known->amount->value, $known->upTo, $why('en'), [], $why('ar'));
    }

    /**
     * A figure month by month.
     *
     * @return array{buckets: array<string, string>, currency: string|null}
     */
    public function series(LegalEntity $entity, string $figure, CarbonImmutable $from, CarbonImmutable $to, ?string $country = null, ?string $state = null, ?LimitCurrency $in = null): array
    {
        /** @var array{buckets: array<string, string>, currency: string|null} */
        return $this->remember(
            implode('|', ['series', $entity->id, $figure, $from->toDateString(), $to->toDateString(), ...array_filter([$country, $state, $in?->key()])]),
            function () use ($entity, $figure, $from, $to, $country, $state, $in): array {
                $series = $this->figures->seriesFor($entity, $figure, $from, $to, $this->figures->importedFromFor($entity), $country, $state, $in);

                return ['buckets' => $series['buckets'], 'currency' => $series['currency']];
            },
        );
    }

    /**
     * What is on file about an entity that answers one input of a rule.
     *
     * @param  array<string, mixed>  $spec
     * @param  LegalRuleVersion  $asking  the rule, whose place the facts are read for
     * @return array{0: mixed, 1: string|null} the evidence, why there is none, or both where part of it is not certain
     */
    public function evidence(LegalEntity $entity, array $spec, CarbonImmutable $asOf, LegalRuleVersion $asking): array
    {
        $now = function () use ($entity, $spec, $asOf, $asking): array {
            [$found, $missing] = FactEvidence::gather($entity, ['asked' => $spec], $asOf, derived: $this->figures, place: $asking);

            return [$found['asked'] ?? null, $missing['asked'] ?? (array_key_exists('asked', $found) ? null : 'nothing_on_record')];
        };

        $factKey = $spec['fact_key'] ?? null;

        // Neither is written into a run, which everybody it is shared with may open.
        if ((is_string($factKey) && LegalFactKey::isSensitive($factKey)) || EntityAttribute::isProtected($spec)) {
            return $now();
        }

        // Everything that decides the answer, and none of the wording around it.
        $asked = array_intersect_key($spec, array_flip([
            'type', 'source', 'fact_key', 'derived_key', 'entity_key', 'registration', 'where', 'country', 'state', 'of', 'category', 'period', 'reads', 'unit', 'order_unit',
        ]));
        ksort($asked);

        // A figure asked for in the currency of a limit is the figure at a rate, and which one is part of it.
        $in = is_string($spec['derived_key'] ?? null) ? LimitCurrency::of($asking, $asOf) : null;

        if ($in !== null && ($spec['unit'] ?? null) === 'currency:'.$in->code) {
            $asked['at'] = $in->key();
        }

        $named = static fn (array $asked): string => implode('|', [
            'evidence', $entity->id, $asOf->toDateString(), hash('sha256', (string) json_encode($asked)),
        ]);

        // A fact recorded for one place is a different reading for a rule of another.
        $place = FactEvidence::readsByPlace($spec) ? RulePlace::of($asking)?->code() : null;

        /** @var array{0: mixed, 1: string|null} */
        return $place === null
            ? $this->remember($named($asked), $now)
            : $this->remember($named([...$asked, 'place' => $place]), $now, $named($asked));
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        ksort($this->read);

        return $this->read;
    }

    /**
     * What a reproduction needed and the record did not hold.
     *
     * @return list<string>
     */
    public function strayed(): array
    {
        return $this->strayed;
    }

    /** @return array<string, mixed> */
    public static function fromMetric(Metric $figure): array
    {
        $value = static fn (Money|BigDecimal|int|null $v): ?array => match (true) {
            $v instanceof Money => ['amount' => $v->toDecimalString(), 'currency' => $v->currency],
            $v === null => null,
            default => ['amount' => (string) $v, 'currency' => null],
        };

        return array_filter([
            'state' => $figure->state,
            'value' => $value($figure->value),
            'reason' => $figure->reason,
            'detail' => $figure->detail,
            'detail_ar' => $figure->detailAr,
            'said_in_full' => $figure->saidInFull ?: null,
            'meta' => $figure->meta,
            'basis' => $figure->basis,
            'basis_ar' => $figure->basisAr,
            'low' => $value($figure->low),
            'high' => $value($figure->high),
        ], static fn (mixed $part): bool => $part !== null && $part !== []);
    }

    /** @param  array<string, mixed>  $kept */
    public static function toMetric(array $kept): Metric
    {
        $value = static fn (?array $v): Money|BigDecimal|null => match (true) {
            $v === null => null,
            ($v['currency'] ?? null) !== null => Money::of((string) $v['amount'], (string) $v['currency']),
            default => BigDecimal::of((string) $v['amount']),
        };
        $meta = $kept['meta'] ?? [];

        return match ($kept['state'] ?? null) {
            Metric::OK => Metric::ok($value($kept['value']), $meta),
            Metric::ESTIMATED => Metric::estimated($value($kept['value']), (string) ($kept['basis'] ?? ''), $meta, $kept['basis_ar'] ?? null),
            Metric::RANGE => Metric::range($value($kept['low']), $value($kept['high']), (string) ($kept['basis'] ?? ''), $meta, $kept['basis_ar'] ?? null),
            default => ($kept['said_in_full'] ?? false)
                ? Metric::missing((string) $kept['reason'], (string) $kept['detail'], (string) $kept['detail_ar'], $meta)
                : Metric::unavailable((string) ($kept['reason'] ?? 'data_not_available'), $kept['detail'] ?? null, $meta, $kept['detail_ar'] ?? null),
        };
    }
}
