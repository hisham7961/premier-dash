<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\EntityClock;
use App\Domain\Intelligence\Feasibility\PlanLine;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Strategy\Said;
use App\Domain\Support\ArtifactClass;
use App\Http\Resources\Strategy\ChanceAnswer;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\StrategyPaper;
use App\Models\StrategyPaperVersion;
use App\Models\User;
use Generator;

/**
 * One version of a feasibility paper as a file: what it says, its amounts and assumptions with their sources, its
 * figures, its evidence, and whether anybody said yes to it. In the language it is asked in, and as far as whoever
 * asks may see it.
 */
final readonly class FeasibilityFile
{
    public function __construct(private ReportRunner $runner, private ChanceAnswer $answer, private EntityClock $clock) {}

    public function make(StrategyPaperVersion $version, StrategyPaper $paper, LegalEntity $entity, User $by, string $format, string $locale): ReportExport
    {
        $filters = ['legal_entity_id' => (int) $entity->id];
        $told = json_decode(json_encode($this->answer->version($version, $entity, $by, $paper), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $line = static fn (string $key, array $with = []): string => (string) __('strategy_chances.file.'.$key, $with, $locale);

        return $this->runner->runPackage($by, ReportPackages::FEASIBILITY, $format, $filters, ReportMeta::build($filters, $locale, [
            'entity' => $entity->displayName($locale), 'period' => $this->clock->today($entity)->toDateString(), 'synced' => null,
        ]), fn (): array => [
            'title' => $line('title', ['name' => $paper->name]),
            'class' => $told['review']['value'] === 'approved' ? ArtifactClass::MANAGEMENT_REPORT : ArtifactClass::DRAFT,
            // On paper each part has a table of its own, with the columns it says something in. A file for a program is one table.
            ...($format === 'pdf' ? ['is_of_tables' => true, 'rows' => (new FeasibilityTables($line))->of($this->rows($told, $paper, $line, $locale))] : [
                'columns' => ['section', 'item', 'detail', 'amount', 'currency', 'basis', 'source'],
                'types' => ['text', 'text', 'text', 'money', 'text', 'text', 'text'],
                'headers' => array_map(static fn (string $one): string => $line('columns.'.$one), ['section', 'item', 'detail', 'amount', 'currency', 'basis', 'source']),
                'rows' => $this->rows($told, $paper, $line, $locale),
            ]),
            'notes' => [Said::of('strategy_chances.about_paper')->in($locale)],
            'about' => ['legal_entity_ids' => [(int) $entity->id], 'relies_on' => $version->needs],
        ]);
    }

    /**
     * @param  array<string, mixed>  $told  the version as its reader is told of it
     * @return Generator<int, list<string|null>>
     */
    private function rows(array $told, StrategyPaper $paper, \Closure $line, string $locale): Generator
    {
        $text = $locale === 'ar' ? 'text_ar' : 'text';
        $row = static fn (string $section, ?string $item, ?string $detail = null, ?string $amount = null, ?string $currency = null, ?string $basis = null, ?string $source = null): array => [$line('sections.'.$section), $item, $detail, $amount, $currency, $basis, $source];
        $isPercent = static fn (string $name): bool => in_array($name, ['irr', 'roi', 'contribution_margin'], true);
        $word = static fn (string $key): string => (string) __('strategy_chances.'.$key, [], $locale);
        $content = $told['content'];
        $people = array_column($told['people'], 'name', 'id');
        $opportunity = $paper->opportunity;

        yield $row('about', $line('opportunity'), $opportunity?->titled[$locale] ?? $line('not_shown'));
        yield $row('about', $line('version'), (string) $told['version']);
        yield $row('about', $line('written'), substr((string) $told['written_on'], 0, 10), source: $told['by']);
        yield $row('about', $line('review'), $told['review']['label'][$text]);
        yield $row('about', $line('answers'), $people[$content['responsible_id'] ?? 0] ?? null);
        yield $row('about', $line('until'), $content['until'] ?? null);
        yield $row('about', $line('budget'), null, $content['budget']['amount'] ?? null, $content['budget']['currency'] ?? null);
        yield $row('summary', null, $content['summary']);
        yield $row('verdict', $told['verdict']['label'][$text]);

        foreach ($told['verdict']['because'] as $one) {
            yield $row('verdict', null, $one[$text]);
        }

        foreach ($told['gaps']['rows'] as $one) {
            yield $row('gaps', null, $one['said'][$text]);
        }

        if ($told['gaps']['withheld'] || $told['verdict']['withheld']) {
            yield $row('gaps', null, $line('not_shown'));
        }

        foreach ($content['alternatives'] as $way) {
            yield $row('ways', $way['title'].($way['is_chosen'] ? ' ('.$line('chosen').')' : ''), $way['what']);

            foreach ($way['plan']['lines'] ?? [] as $one) {
                $about = self::aboutLine($one, $line);

                foreach (self::spansOf($one) as [$from, $to, $amount]) {
                    yield $row('lines', $way['title'].': '.($one['name'] ?? $one['key']), implode('. ', array_filter([self::monthsOf($from, $to, $line), $amount === null ? $line('not_known') : null, ...$about])), $amount,
                        $one['currency'] ?? $way['plan']['currency'], $word('basis.'.$one['basis']), $one['source'] ?? null);
                    // What holds for the whole line is said once.
                    $about = [];
                }
            }

            if (($way['plan'] ?? null) !== null) {
                foreach (self::restsOn($way['plan'], $told['figures']['alternatives'][$way['key']] ?? [], $line) as [$item, $detail, $source]) {
                    yield $row('rests_on', $way['title'].': '.$item, $detail, source: $source);
                }
            }
        }

        foreach ($told['figures']['alternatives'] ?? [] as $key => $figures) {
            $title = array_column($content['alternatives'], 'title', 'key')[$key] ?? $key;

            foreach (['base', 'best', 'worst'] as $case) {
                $doubts = self::doubtsOf($figures['cases'][$case]['figures'] ?? [], $locale === 'ar' ? 'basis_ar' : 'basis');

                foreach (array_intersect_key($figures['cases'][$case]['figures'] ?? [], (array) __('strategy_chances.figures', [], $locale)) as $name => $metric) {
                    $isMoney = isset($metric['currency']);
                    yield $row('cases', $title.', '.$line('cases.'.$case).': '.$word('figures.'.$name), $isMoney ? null : ($metric['value'] === null ? ($metric[$locale === 'ar' ? 'detail_ar' : 'detail'] ?? null) : $metric['value'].($isPercent($name) ? '%' : '')), $isMoney && $metric['value'] !== null ? (string) $metric['value'] : null, $metric['currency'] ?? null, $doubts[$name] ?? null);
                }
            }
        }

        $chosen = $told['figures']['alternatives'][$told['figures']['chosen'] ?? ''] ?? null;

        foreach ($chosen['cases']['base']['months'] ?? [] as $month) {
            // A month nobody can work out says so, and never shows nought.
            yield $row('months', $month['month'] === null ? $line('at_the_start') : substr((string) $month['month'], 0, 7), $month['cash'] === null ? $line('not_known') : null, $month['cash'], $chosen['currency']);
        }

        foreach ($content['capacity'] ?? [] as $one) {
            yield $row('capacity', $one['what'], implode(' / ', array_filter([$one['has'] ?? null, $one['needs'] ?? null])), basis: $line('is_enough.'.self::answer($one['is_enough'] ?? null)));
        }

        yield $row('law', $line(($content['tax']['is_settled'] ?? false) ? 'tax_settled' : 'tax_open'), $content['tax']['text'] ?? null);

        if ($told['law']['withheld']) {
            yield $row('law', null, $line('not_shown'));
        } else {
            yield $row('law', $told['law']['country'], (string) __('strategy_core.law.'.$told['law']['state'], [], $locale), source: $told['law']['as_of'] ?? null);

            foreach ($told['law']['references'] ?? [] as $one) {
                yield $row('law', null, $one[$locale === 'ar' ? 'title_ar' : 'title'], source: $one['version'] === null ? null : (string) $one['version']);
            }
        }

        foreach ($content['roadmap'] ?? [] as $one) {
            yield $row('roadmap', $one['what'], $one['starts_on'].' / '.$one['ends_on'], basis: $one['done_when'], source: $people[$one['person_id'] ?? 0] ?? null);
        }

        foreach ($told['criteria'] as $one) {
            yield $row('criteria', $one['label'][$text], implode(' / ', array_filter([$one['at_least'] ?? null, $one['at_most'] ?? null], static fn (?string $value): bool => $value !== null)), basis: $line('is_met.'.self::answer($one['is_met'])), source: $one['came_to'] === null ? null : $one['came_to'].($isPercent($one['measure']) ? '%' : ''));
        }

        foreach ($content['risks'] ?? [] as $one) {
            yield $row('risks', $one['what'], $one['answer'] ?? null, basis: $word('levels.'.$one['level']));
        }

        foreach ($content['stops'] ?? [] as $one) {
            yield $row('stops', null, $one);
        }

        foreach ($content['measures'] ?? [] as $one) {
            foreach ($one['checkpoints'] as $point) {
                yield $row('measures', $one['name'], $point['on'], $point['expected'], $one['currency'] ?? null, $point['low'].' / '.$point['high']);
            }
        }

        foreach ($told['evidence']['rows'] as $one) {
            yield $row('evidence', $one['happened_to'] ?? substr((string) $one['observed_at'], 0, 10), $one['said'][$text] ?? $one['quote'], source: $one['place'] ?? $one['source']['by'] ?? null);
        }

        if ($told['evidence']['withheld']) {
            yield $row('evidence', null, $line('not_shown'));
        }
    }

    /**
     * The amounts of a line, months that are alike together. One nobody filled in stands among them as null. A line
     * that is given as one amount over some months is told as that.
     *
     * @param  array<string, mixed>  $line
     * @return list<array{0: int, 1: int, 2: string|null}> the first month, the last one and the amount
     */
    private static function spansOf(array $line): array
    {
        if (! is_array($line['amounts'] ?? null) || $line['amounts'] === []) {
            return [[(int) ($line['from'] ?? 0), (int) ($line['to'] ?? $line['from'] ?? 0), isset($line['amount']) ? (string) $line['amount'] : null]];
        }

        $spans = [];

        foreach (PlanLine::of($line)->amounts as $month => $amount) {
            $last = array_key_last($spans);

            if ($last !== null && $spans[$last][2] === $amount) {
                $spans[$last][1] = $month;
            } else {
                $spans[] = [$month, $month, $amount];
            }
        }

        return $spans;
    }

    private static function monthsOf(int $from, int $to, \Closure $line): string
    {
        return match (true) {
            $to === 0 => $line('at_the_start'),
            $from === $to => $line('in_month', ['n' => (string) $from]),
            default => $line('each_month', ['from' => (string) $from, 'to' => (string) $to]),
        };
    }

    /**
     * @param  array<string, mixed>  $one
     * @return list<string>
     */
    private static function aboutLine(array $one, \Closure $line): array
    {
        $isGiven = static fn (string $name): bool => is_numeric($one[$name] ?? null) && (float) $one[$name] !== 0.0;

        return array_values(array_filter([
            $line('kinds.'.$one['kind']),
            ! is_array($one['amounts'] ?? null) && $isGiven('change_percent') ? $line('changes_by', ['percent' => (string) $one['change_percent'], 'every' => (string) ($one['change_every'] ?? 1)]) : null,
            $isGiven('cash_after_months') ? $line('paid_after', ['n' => (string) $one['cash_after_months']]) : null,
            $isGiven('useful_life_months') ? $line('useful_life', ['n' => (string) $one['useful_life_months']]) : null,
        ]));
    }

    /**
     * What the figures of a way rest on besides its lines: its months, the rate, the exchange rates, and what each
     * case changes and why.
     *
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $figures
     * @return Generator<int, array{0: string, 1: string|null, 2: string|null}>
     */
    private static function restsOn(array $plan, array $figures, \Closure $line): Generator
    {
        yield [$line('period'), $line('months_from', ['n' => (string) $plan['months'], 'on' => (string) $plan['starts_on']]), null];
        $rate = $plan['discount_rate'] ?? null;
        yield [$line('discount_rate'), isset($rate['percent']) ? $rate['percent'].'%' : $line('not_known'), isset($rate['percent']) ? implode(', ', array_filter([$rate['source'] ?? null, $rate['on'] ?? null])) : null];

        foreach ($figures['rates'] ?? [] as $one) {
            yield [$line('exchange_rate'), '1 '.$one['from'].' = '.$one['one_unit'].' '.$one['to'], (string) $one['on']];
        }

        foreach (['best', 'worst'] as $case) {
            $its = $plan['cases'][$case] ?? null;
            $changes = [];

            foreach ($its['changes'] ?? [] as $kind => $percent) {
                $changes[] = $line('kinds.'.$kind).' '.(str_starts_with((string) $percent, '-') ? '' : '+').$percent.'%';
            }

            if (($its['sales_later_months'] ?? 0) > 0) {
                $changes[] = $line('sales_later', ['n' => (string) $its['sales_later_months']]);
            }

            yield [$line('cases.'.$case), $its === null ? $line('not_described') : implode('. ', array_filter([implode(', ', $changes), $its['why'] ?? null])), null];
        }
    }

    /**
     * What the engine says of a figure beyond what all of them rest on: that it decides nothing, or that money is
     * still to come after the last month.
     *
     * @param  array<string, array<string, mixed>>  $figures
     * @return array<string, string>
     */
    private static function doubtsOf(array $figures, string $basis): array
    {
        $said = array_filter(array_map(static fn (array $metric): string => ($metric['value'] ?? null) === null ? '' : (string) ($metric[$basis] ?? ''), $figures));
        // Every one of them begins with what the whole plan rests on.
        $plain = $said === [] ? '' : array_reduce($said, static fn (?string $least, string $one): string => $least === null || mb_strlen($one) < mb_strlen($least) ? $one : $least);

        return array_filter(array_map(static fn (string $one): string => str_starts_with($one, $plain) ? trim(mb_substr($one, mb_strlen($plain))) : $one, $said));
    }

    private static function answer(?bool $its): string
    {
        return $its === null ? 'unknown' : ($its ? 'yes' : 'no');
    }
}
