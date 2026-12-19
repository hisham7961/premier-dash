<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf;

use App\Domain\Analytics\Support\DateRange;
use App\Http\Requests\WhatIfScenarioRequest;
use App\Models\Currency;
use App\Models\WhatIfScenario;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use JsonSerializable;

/**
 * The stored shape of a saved supposition, checked again every time it is read.
 *
 * A definition is validated twice: once by {@see WhatIfScenarioRequest} before it
 * is written, and once here every time a row comes back out. The second check is the one that
 * matters, because the vocabulary can move between a save and a replay — a lever can stop being
 * modelled, the rule about volume can tighten, a currency can be removed from the platform. When
 * that happens the scenario is reported as **unrunnable, with the reason named**, rather than run
 * with the offending assumption quietly dropped. A figure returned under a scenario's name with one
 * of its assumptions missing is the worst failure available to this module: it looks exactly like an
 * answer to the question that was asked.
 *
 * Nothing in a definition is an authority. There is no company list, no permission and no stored
 * figure: a replay resolves the companies and the guards against whoever is running it.
 */
final class ScenarioDefinition implements JsonSerializable
{
    /**
     * The period a scenario falls back to when its stored one cannot be read.
     *
     * A closed month, not a running one: a simulation over a period that is still being posted to
     * answers a slightly different question every day it is asked.
     */
    public const DEFAULT_PRESET = 'last_month';

    private function __construct(
        /** @var array<int, Assumption> */
        public readonly array $assumptions,
        /** @var array{preset?: string, start?: string, end?: string} */
        public readonly array $range,
        public readonly ?string $currency,
        /** @var array<int, array{code: string, en: string, ar: string}> */
        public readonly array $problems,
        /**
         * The assumption rows exactly as the row holds them.
         *
         * Published beside the parsed list because a definition that cannot run drops the
         * assumptions it could not parse, and an author looking at a scenario they can no longer
         * run needs to see what they wrote in order to change it. A client filling an edit form
         * reads this; a client showing figures reads the parsed list.
         *
         * @var array<int, array<string, mixed>>
         */
        public readonly array $stored = [],
    ) {}

    /**
     * @param  array<int, Assumption>  $assumptions
     * @param  array{preset?: string, start?: string, end?: string}  $range
     */
    public static function of(array $assumptions, array $range, ?string $currency = null): self
    {
        $assumptions = array_values($assumptions);

        return new self($assumptions, $range, $currency, [], array_map(
            static fn (Assumption $a): array => ['lever' => $a->lever, 'change_percent' => $a->changePercent],
            $assumptions,
        ));
    }

    /**
     * Read a stored row, reporting everything that would stop it running.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function fromRow(array $definition): self
    {
        $problems = [];
        $assumptions = [];
        $seen = [];

        /** @var array<int, mixed> $rows */
        $rows = is_array($definition['assumptions'] ?? null) ? $definition['assumptions'] : [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['lever'] ?? null)) {
                $problems[] = self::problem('an_assumption_is_not_readable',
                    'One stored assumption is not readable.',
                    'أحد الافتراضات المحفوظة غير قابل للقراءة.');

                continue;
            }

            $lever = $row['lever'];
            $catalogue = Lever::catalogue();

            if (! array_key_exists($lever, $catalogue)) {
                $problems[] = self::problem('a_lever_is_no_longer_declared',
                    'This scenario supposes "'.$lever.'", which this platform no longer declares.',
                    'يفترض هذا السيناريو «'.$lever.'» ولم تعد المنصّة تعلنه.');

                continue;
            }

            if (! Lever::modelled($lever)) {
                $problems[] = self::problem('a_lever_is_not_modelled',
                    'This scenario supposes '.strtolower($catalogue[$lever]['en']).', which this platform does not model: '
                        .($catalogue[$lever]['reason'] ?? ''),
                    'يفترض هذا السيناريو «'.$catalogue[$lever]['ar'].'» ولا تنمذجه المنصّة: '
                        .($catalogue[$lever]['reason_ar'] ?? ''));

                continue;
            }

            if (in_array($lever, $seen, true)) {
                $problems[] = self::problem('a_lever_is_supposed_twice',
                    'This scenario supposes '.strtolower($catalogue[$lever]['en']).' more than once.',
                    'يفترض هذا السيناريو «'.$catalogue[$lever]['ar'].'» أكثر من مرّة.');

                continue;
            }

            $change = $row['change_percent'] ?? null;

            try {
                $decimal = BigDecimal::of(is_scalar($change) ? (string) $change : 'x');
            } catch (MathException) {
                $problems[] = self::problem('a_change_is_not_a_number',
                    'The stored change for '.strtolower($catalogue[$lever]['en']).' is not a number.',
                    'التغيّر المحفوظ لـ«'.$catalogue[$lever]['ar'].'» ليس رقماً.');

                continue;
            }

            if ($decimal->abs()->isGreaterThan(Lever::LIMIT)) {
                $problems[] = self::problem('a_change_is_wider_than_the_limit',
                    'The stored change for '.strtolower($catalogue[$lever]['en']).' is wider than '.Lever::LIMIT.' per cent.',
                    'التغيّر المحفوظ لـ«'.$catalogue[$lever]['ar'].'» يتجاوز '.Lever::LIMIT.' بالمئة.');

                continue;
            }

            $seen[] = $lever;
            $assumptions[] = Assumption::of($lever, (string) $decimal);
        }

        if ($assumptions === [] && $problems === []) {
            $problems[] = self::problem('there_are_no_assumptions',
                'This scenario supposes nothing.',
                'لا يفترض هذا السيناريو شيئاً.');
        }

        // The rule can tighten after a scenario is saved, and a scenario that no longer satisfies it
        // is not run under the old one. §36 forbids supposing volume holds unless it is selected.
        $needsVolume = array_intersect($seen, SimulationEngine::REQUIRES_VOLUME);

        if ($needsVolume !== [] && ! in_array(Lever::SALES_VOLUME, $seen, true)) {
            $problems[] = self::problem('a_price_change_says_nothing_about_volume',
                'This scenario changes what a customer pays without saying what happens to volume, '
                    .'which this platform no longer runs. Edit it and add a sales volume assumption.',
                'يغيّر هذا السيناريو ما يدفعه العميل دون بيان ما يحدث للحجم، وهو ما لم تعد المنصّة '
                    .'تشغّله. عدّله وأضف افتراضاً لحجم المبيعات.');
        }

        $currency = is_string($definition['currency'] ?? null) ? strtoupper($definition['currency']) : null;

        if ($currency !== null && ! in_array($currency, Currency::codes(), true)) {
            $problems[] = self::problem('the_reporting_currency_is_gone',
                'This scenario reports in '.$currency.', which this platform no longer holds.',
                'يعرض هذا السيناريو بعملة '.$currency.' ولم تعد المنصّة تحتفظ بها.');
            $currency = null;
        }

        return new self(
            $assumptions,
            self::readRange($definition),
            $currency,
            $problems,
            array_values(array_filter($rows, static fn (mixed $row): bool => is_array($row))),
        );
    }

    public function isRunnable(): bool
    {
        return $this->problems === [];
    }

    /** The period this supposition was saved about. */
    public function dateRange(): DateRange
    {
        if (isset($this->range['start'], $this->range['end'])) {
            return DateRange::of($this->range['start'], $this->range['end']);
        }

        return DateRange::preset($this->range['preset'] ?? self::DEFAULT_PRESET);
    }

    /**
     * A key two scenarios share when, and only when, they are about the same days.
     *
     * A preset is resolved before it is compared, because "last month" saved in June and the same
     * words saved in July are the same stored text about two different months.
     */
    public function periodKey(): string
    {
        $range = $this->dateRange();

        return $range->start->toDateString().'..'.$range->end->toDateString();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'version' => WhatIfScenario::DEFINITION_VERSION,
            'assumptions' => array_map(
                static fn (Assumption $a): array => ['lever' => $a->lever, 'change_percent' => $a->changePercent],
                $this->assumptions,
            ),
            'range' => $this->range,
            'currency' => $this->currency,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            ...$this->toArray(),
            'assumptions' => $this->assumptions,
            'stored_assumptions' => $this->stored,
            'period' => $this->periodKey(),
            'runnable' => $this->isRunnable(),
            'problems' => $this->problems,
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{preset?: string, start?: string, end?: string}
     */
    private static function readRange(array $definition): array
    {
        /** @var array<string, mixed> $range */
        $range = is_array($definition['range'] ?? null) ? $definition['range'] : [];

        if (is_string($range['start'] ?? null) && is_string($range['end'] ?? null)) {
            return ['start' => $range['start'], 'end' => $range['end']];
        }

        $preset = is_string($range['preset'] ?? null) && in_array($range['preset'], DateRange::presets(), true)
            ? $range['preset']
            : self::DEFAULT_PRESET;

        return ['preset' => $preset];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function problem(string $code, string $en, string $ar): array
    {
        return ['code' => $code, 'en' => $en, 'ar' => $ar];
    }
}
