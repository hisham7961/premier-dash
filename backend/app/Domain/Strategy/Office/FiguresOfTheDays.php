<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Figures\WhenItWasRead;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How the business did in the days of a brief, out of its own books, beside the days before.
 *
 * It tells and does not judge: what is grave about a figure is found by the guardians, who weigh it. A figure
 * whose days were not read to the end is not told, and neither is a change against days that are not known.
 */
final readonly class FiguresOfTheDays implements SpeaksInABrief
{
    /** Figures of the books of one company are nothing anybody outside did. The guardians leave a section of this name alone. */
    public const SECTION = 'books';

    /** What a few days can say, and what takes a month. */
    private const OF_DAYS = ['net_invoiced_sales', 'cash'];

    private const OF_MONTHS = ['net_invoiced_sales', 'gross_profit', 'net_profit', 'cash', 'receivables', 'payables'];

    private const LEAST_DAYS_OF_A_MONTH = 28;

    public function __construct(private BooksOfACompany $books, private CompanyFigures $figures, private WhenItWasRead $reading, private EvidenceDesk $evidence) {}

    public function part(BriefAsk $ask): ?BriefPart
    {
        if ($this->books->of($ask->who->company)->whyNotRead !== null) {
            return null;
        }

        $facts = $unknown = [];

        foreach ($ask->days->days() < self::LEAST_DAYS_OF_A_MONTH ? self::OF_DAYS : self::OF_MONTHS as $id) {
            $now = $this->figures->metric($ask->who->company, $id, $ask->days);
            $before = $this->figures->metric($ask->who->company, $id, BriefKinds::before($ask->days));

            foreach ($this->each($ask->who, $now, $before) as [$book, $metric, $earlier, $waits]) {
                if ($waits !== null || ! $metric->isAvailable()) {
                    $why = $waits ?? Said::of('strategy_office.books.reason', ['reason' => $metric->explained()]);
                    $unknown[json_encode($why->toKept(), JSON_THROW_ON_ERROR)][] = [self::called($id, $book), $why, $now->needs, $waits === null ? null : ['figure' => $id, 'book' => $book['company_id'] ?? null], $book === null ? $now->companyIds : [$book['company_id']]];

                    continue;
                }

                $facts[] = new BriefFact(
                    self::said($id, $book, $metric, $earlier, $ask->days), Severity::LOW, $ask->days->endDate(),
                    $book === null ? $now : new Figure($id, $metric, $now->days, [$book['company_id']], $now->needs),
                    $ask->reader === null ? [(int) $this->evidence->keep($ask->who->company, EvidenceDraft::ofFigure($now))->id] : [], $now->needs,
                    self::whereItStands($book === null ? $now->companyIds : [$book['company_id']], $ask->days),
                );
            }
        }

        foreach ($unknown as $same) {
            $facts[] = new BriefFact(
                Said::of('strategy_office.books.not_known', ['what' => self::listed(array_column($same, 0)), 'why' => $same[0][1]]), Severity::LOW, $ask->days->endDate(),
                needs: array_values(array_unique(array_merge(...array_column($same, 2)))),
                link: self::whereItStands(array_values(array_unique(array_merge(...array_column($same, 4)))), $ask->days),
                isUnknown: true, waits: array_values(array_filter(array_column($same, 3))),
            );
        }

        return $facts === [] ? null : BriefPart::of(self::SECTION, Said::of('strategy_office.books.title'), $facts);
    }

    /**
     * Whether a figure that waited for the books when this brief was written can be measured by now.
     *
     * @param  list<array<string, mixed>>  $sections  as they are kept on the brief
     */
    public function mayTellMore(Knowledge $who, array $sections, DateRange $days): bool
    {
        $waits = array_merge(...array_column(array_merge(...array_column($sections, 'facts')), 'waits'));

        return array_any($waits, fn (array $one): bool => $this->reading->waitsFor($who, $one['figure'], $days, $one['book']) === null);
    }

    /**
     * The page of these books over these days, and no other's. Books kept here have no page of their figures there.
     *
     * @param  list<int>  $books
     */
    private static function whereItStands(array $books, DateRange $days): ?string
    {
        return $books === [] ? null : '/finance?companies='.implode(',', $books).'&range=custom&start='.$days->startDate().'&end='.$days->endDate();
    }

    /**
     * The company as one, or each of its books where they cannot be added.
     *
     * @return list<array{0: array<string, mixed>|null, 1: Metric, 2: Metric|null, 3: Said|null}>
     */
    private function each(Knowledge $who, Figure $now, Figure $before): array
    {
        $waits = fn (DateRange $days, ?int $book): ?Said => $this->reading->waitsFor($who, $now->id, $days, $book);
        $earlier = static fn (?Metric $metric, ?Said $waits): ?Metric => $waits === null && $metric?->isAvailable() === true ? $metric : null;

        if ($now->parts === [] || $now->metric->isAvailable()) {
            return [[null, $now->metric, $earlier($before->metric, $waits($before->days, null)), $now->metric->isAvailable() ? $waits($now->days, null) : null]];
        }

        $then = array_column($before->parts, 'metric', 'company_id');

        return array_map(static fn (array $one): array => [
            $one, $one['metric'], $earlier($then[$one['company_id']] ?? null, $waits($before->days, $one['company_id'])),
            $one['metric']->isAvailable() ? $waits($now->days, $one['company_id']) : null,
        ], $now->parts);
    }

    /** @param  array<string, mixed>|null  $book */
    private static function said(string $id, ?array $book, Metric $metric, ?Metric $earlier, DateRange $days): Said
    {
        $with = ['name' => self::called($id, $book), 'value' => self::written($metric)];
        $change = $earlier === null ? null : self::change($metric, $earlier);
        $days = $days->days() === 1 ? 'day' : 'days';

        return match (true) {
            $change === null => Said::of('strategy_office.books.alone', $with),
            $change->isZero() => Said::of('strategy_office.books.same_'.$days, $with),
            default => Said::of('strategy_office.books.'.($change->isPositive() ? 'more_' : 'less_').$days, [...$with, 'percent' => (string) $change->abs()]),
        };
    }

    /** By how much out of a hundred. None where it was nought or below: a share of a loss says nothing. */
    private static function change(Metric $now, Metric $before): ?BigDecimal
    {
        $was = BigDecimal::of($before->decimal() ?? '0');

        if ($now->money()?->currency !== $before->money()?->currency || ! $was->isPositive()) {
            return null;
        }

        return BigDecimal::of($now->decimal() ?? '0')->minus($was)->multipliedBy(100)->dividedBy($was, 1, RoundingMode::HalfUp);
    }

    /** @param  array<string, mixed>|null  $book */
    private static function called(string $id, ?array $book): Said
    {
        $name = Said::of('strategy_office.figures.'.$id);

        return $book === null ? $name : Said::of('strategy_office.books.of_one', ['name' => $name, 'book' => (string) $book['name']]);
    }

    /** @param  non-empty-list<Said>  $names */
    private static function listed(array $names): Said
    {
        $all = array_shift($names);

        foreach ($names as $next) {
            $all = Said::of('strategy_office.books.and', ['one' => $all, 'other' => $next]);
        }

        return $all;
    }

    public static function written(Metric $metric): string
    {
        $answer = $metric->jsonSerialize();
        $value = (string) ($answer['value'] ?? '');
        $whole = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', strtok($value, '.') ?: '0');
        $rest = strstr($value, '.');

        return trim($whole.($rest === false ? '' : $rest).' '.($answer['currency'] ?? ''));
    }
}
