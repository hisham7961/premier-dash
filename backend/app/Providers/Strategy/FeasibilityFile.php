<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\EntityClock;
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
            'columns' => ['section', 'item', 'detail', 'amount', 'currency', 'basis', 'source'],
            'types' => ['text', 'text', 'text', 'money', 'text', 'text', 'text'],
            'headers' => array_map(static fn (string $one): string => $line('columns.'.$one), ['section', 'item', 'detail', 'amount', 'currency', 'basis', 'source']),
            'rows' => $this->rows($told, $paper, $line, $locale),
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
                $amounts = $one['amounts'] ?? null;
                yield $row('lines', $way['title'].': '.($one['name'] ?? $one['key']), is_array($amounts) ? implode(', ', array_map(strval(...), array_filter($amounts, is_scalar(...)))) : null, is_scalar($one['amount'] ?? null) ? (string) $one['amount'] : null,
                    $one['currency'] ?? $way['plan']['currency'], $word('basis.'.$one['basis']), $one['source'] ?? null);
            }
        }

        foreach ($told['figures']['alternatives'] ?? [] as $key => $figures) {
            $title = array_column($content['alternatives'], 'title', 'key')[$key] ?? $key;

            foreach (['base', 'best', 'worst'] as $case) {
                foreach (array_intersect_key($figures['cases'][$case]['figures'] ?? [], (array) __('strategy_chances.figures', [], $locale)) as $name => $metric) {
                    $isMoney = isset($metric['currency']);
                    yield $row('cases', $title.', '.$line('cases.'.$case).': '.$word('figures.'.$name), $isMoney ? null : ($metric['value'] === null ? ($metric[$locale === 'ar' ? 'detail_ar' : 'detail'] ?? null) : $metric['value'].($isPercent($name) ? '%' : '')), $isMoney && $metric['value'] !== null ? (string) $metric['value'] : null, $metric['currency'] ?? null);
                }
            }
        }

        $chosen = $told['figures']['alternatives'][$told['figures']['chosen'] ?? ''] ?? null;

        foreach ($chosen['cases']['base']['months'] ?? [] as $month) {
            // A month nobody can work out says so, and never shows nought.
            yield $row('months', $month['month'] === null ? $line('at_the_start') : substr((string) $month['month'], 0, 7), $month['cash'] === null ? $line('not_known') : null, $month['cash'], $chosen['currency']);
        }

        foreach ($content['capacity'] ?? [] as $one) {
            yield $row('capacity', $one['what'], implode(' / ', array_filter([$one['has'] ?? null, $one['needs'] ?? null])));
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
            yield $row('criteria', $one['label'][$text], implode(' / ', array_filter([$one['at_least'] ?? null, $one['at_most'] ?? null], static fn (?string $value): bool => $value !== null)), source: $one['came_to'] === null ? null : $one['came_to'].($isPercent($one['measure']) ? '%' : ''));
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
}
