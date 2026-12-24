<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * A project as somebody planned it: the months, the lines, and what was supposed about them.
 *
 * It is a value that reads and writes itself as plain data, so that a paper keeps exactly what its
 * figures were worked out from. Nothing in it is filled in: a rate, a growth or a case nobody gave is absent.
 */
final class ProjectPlan implements JsonSerializable
{
    /** Thirty years. */
    public const LONGEST = 360;

    private const MOST_LINES = 200;

    /**
     * @param  list<PlanLine>  $lines
     * @param  array<string, PlanCase>  $cases  By `best` and `worst`; only those somebody described.
     */
    private function __construct(
        public readonly string $currency,
        /** The first month after the start, as its first day. */
        public readonly string $startsOn,
        public readonly int $months,
        public readonly array $lines,
        /** The day whose rates turn other currencies into the plan's own. */
        public readonly ?string $ratesOn,
        public readonly ?DiscountRate $discountRate,
        public readonly array $cases,
    ) {}

    /** @param array<string, mixed> $given */
    public static function of(array $given): self
    {
        PlanLine::onlyNames($given, ['currency', 'starts_on', 'months', 'rates_on', 'discount_rate', 'lines', 'cases']);
        $currency = strtoupper(trim((string) ($given['currency'] ?? '')));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidProjectPlan('currency', 'A plan needs the currency it is worked out in.', 'تحتاج الخطة إلى العملة التي تُحتسب بها.');
        }

        $months = PlanLine::whole($given['months'] ?? null, 'months', 1, self::LONGEST);
        $starts = self::day($given['starts_on'] ?? null, 'starts_on')
            ?? throw new InvalidProjectPlan('starts_on', 'Say in which month the plan begins.', 'حدّد الشهر الذي تبدأ فيه الخطة.');
        $rate = self::parts($given['discount_rate'] ?? null, 'discount_rate');
        $described = self::parts($given['cases'] ?? null, 'cases') ?? [];
        PlanLine::onlyNames($rate ?? [], ['percent', 'source', 'on'], 'discount_rate');
        PlanLine::onlyNames($described, [PlanCase::BEST, PlanCase::WORST], 'cases');
        $cases = [];

        foreach ([PlanCase::BEST, PlanCase::WORST] as $name) {
            $case = self::parts($described[$name] ?? null, "cases.{$name}");

            if ($case !== null) {
                $cases[$name] = PlanCase::of($case, "cases.{$name}");
            }
        }

        return new self(
            $currency,
            CarbonImmutable::parse($starts)->startOfMonth()->toDateString(),
            $months,
            self::lines((array) ($given['lines'] ?? []), $months),
            self::day($given['rates_on'] ?? null, 'rates_on'),
            $rate !== null
                ? DiscountRate::of(
                    self::plain($rate['percent'] ?? ''), (string) ($rate['source'] ?? ''), self::day($rate['on'] ?? null, 'discount_rate.on'),
                )
                : null,
            $cases,
        );
    }

    /** The first day of the n-th month; null for the day of the start itself. */
    public function monthOf(int $number): ?string
    {
        return $number === 0
            ? null
            : CarbonImmutable::parse($this->startsOn)->addMonthsNoOverflow($number - 1)->toDateString();
    }

    /** What the figures of this plan were worked out from, in one line that changes when any of it does. */
    public function digest(): string
    {
        return hash('sha256', (string) json_encode($this, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'currency' => $this->currency, 'starts_on' => $this->startsOn, 'months' => $this->months,
            'rates_on' => $this->ratesOn, 'discount_rate' => $this->discountRate,
            'lines' => $this->lines, 'cases' => (object) $this->cases,
        ];
    }

    /**
     * @param  array<int|string, mixed>  $given
     * @return list<PlanLine>
     */
    private static function lines(array $given, int $months): array
    {
        if ($given === [] || count($given) > self::MOST_LINES) {
            throw new InvalidProjectPlan(
                'lines',
                'A plan has between one line and '.self::MOST_LINES.'.',
                'تحتوي الخطة على بند واحد على الأقل و'.self::MOST_LINES.' على الأكثر.',
            );
        }

        $lines = [];

        foreach (array_values($given) as $place => $line) {
            $line = $line instanceof PlanLine ? $line : PlanLine::of((array) $line, "lines.{$place}");

            if (isset($lines[$line->key])) {
                throw new InvalidProjectPlan("lines.{$place}.key", 'Two lines carry the same key.', 'بندان يحملان الرمز نفسه.');
            }

            if ($line->lastMonth() > $months) {
                throw new InvalidProjectPlan(
                    "lines.{$place}.amounts", 'This line goes on after the plan has ended.', 'يمتد هذا البند إلى ما بعد نهاية الخطة.',
                );
            }

            $lines[$line->key] = $line;
        }

        foreach (array_values($lines) as $place => $line) {
            if ($line->sells !== null && ($lines[$line->sells] ?? null)?->kind !== LineKind::OUTLAY) {
                throw new InvalidProjectPlan(
                    "lines.{$place}.sells", 'The plan has no outlay by this key.', 'لا يوجد في الخطة إنفاق استثماري بهذا الرمز.',
                );
            }
        }

        return array_values($lines);
    }

    /**
     * What was sent in parts, by name. Anything else that was sent there is refused and not passed over.
     *
     * @return array<string, mixed>|null
     */
    private static function parts(mixed $value, string $field): ?array
    {
        $value = $value instanceof JsonSerializable ? $value->jsonSerialize() : $value;

        return match (true) {
            $value === null, $value === '' => null,
            is_object($value) => get_object_vars($value),
            is_array($value) => $value,
            default => throw new InvalidProjectPlan($field, 'This is sent in named parts.', 'يُرسل هذا بأجزاء لكل منها اسمه.'),
        };
    }

    private static function plain(mixed $value): string|int
    {
        return is_string($value) || is_int($value) ? $value : '';
    }

    private static function day(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value) && preg_match('/^(\d{4})-(\d{2})(?:-(\d{2}))?$/', $value, $part) === 1
            && checkdate((int) $part[2], (int) ($part[3] ?? 1), (int) $part[1])) {
            return "{$part[1]}-{$part[2]}-".($part[3] ?? '01');
        }

        throw new InvalidProjectPlan($field, 'This is no date.', 'هذا ليس تاريخاً.');
    }
}
