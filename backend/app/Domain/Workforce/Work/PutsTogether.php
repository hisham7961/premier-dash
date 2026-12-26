<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One result out of what the steps gave. It adds nothing up, judges nothing and leaves nothing out: the lines of the
 * answer are the heaviest findings and the first figures in finished sentences, and what gave nothing is named. How
 * something was worked out and what to mind with it stands under the findings, and is no line of the answer.
 * Results of other work are laid side by side, and where two say otherwise of the same figure, both are shown.
 */
final class PutsTogether
{
    /** @var list<string> the heaviest first, in the words of the skills and of the engines behind them; a word that is not here comes after them */
    private const WEIGHT = ['critical', 'urgent', 'high', 'warning', 'medium', 'notable', 'notice'];

    private const MOST_FINDINGS = 3;

    private const MOST_FIGURES = 4;

    /**
     * @param  array<string, mixed>  $asked
     * @param  list<Part>  $parts
     * @param  list<Known>  $known  what is remembered about the matter
     * @param  list<array{id: int, order: int, title: string|null, as_of: string|null, result: WorkResult}>  $others  results of work it was to wait for
     * @param  bool  $whole  whether the others are the matter itself, or only what it was worked out from
     * @param  list<array{words: array{en: string, ar: string}, from: array{kind: string, id: int|string|null}}>  $assumptions
     */
    public static function of(array $asked, array $parts, array $known = [], array $others = [], bool $whole = false, array $assumptions = [], ?array $words = null): WorkResult
    {
        $all = ['parts' => [], 'figures' => [], 'tables' => [], 'findings' => [], 'sources' => [], 'coverage' => [], 'unknown' => [], 'advice' => [], 'made' => [], 'rests_on' => []];

        foreach ($parts as $part) {
            self::add($all, $part);
        }

        foreach ($known as $one) {
            // A source that names itself in both languages is told in both.
            $inArabic = $one->aboutAr !== null && $one->about === $one->source['title'] ? ['title_ar' => $one->aboutAr] : [];
            $all['sources'][] = ['part' => 'recall', 'kind' => $one->source['kind'], 'id' => $one->source['id'], 'title' => $one->source['title']] + $inArabic + ['as_of' => $one->asOf];
            $all['rests_on'] = [...$all['rests_on'], ...$one->restsOn];
            // A record says it, or somebody does. What somebody says is taken for given here, and is told as that.
            // How its person likes work to be done is no statement about the matter.
            $one->kind === 'preference' || $one->standing === 'verified_internal' || $assumptions[] = ['words' => ['en' => $one->text, 'ar' => $one->textAr ?? $one->text], 'from' => ['kind' => $one->source['kind'], 'id' => $one->id ?? $one->source['id']]];
        }

        foreach ($others as $one) {
            self::addOther($all, $one, $whole);
        }

        $isAside = static fn (array $one): bool => $one['is_an_aside'] ?? false;
        $all['findings'] = [...array_filter($all['findings'], static fn (array $one): bool => ! $isAside($one)), ...array_filter($all['findings'], $isAside)];
        $whole && $all['findings'] = [...self::disagreements($all['figures']), ...$all['findings']];

        return new WorkResult(
            $asked, self::lines($all), $all['parts'], $all['figures'], $all['tables'], $all['findings'], $all['sources'], $all['coverage'], $all['unknown'], $assumptions, $all['advice'], $all['made'],
            array_values(array_unique($all['rests_on'])), $words,
        );
    }

    private static function add(array &$all, Part $part): void
    {
        $result = $part->result;
        $all['parts'][] = ['key' => $part->key, 'title' => $part->title, 'skill' => $part->skill, 'skill_version' => $part->version, 'state' => $part->isAnswered() ? $result->state : ($result->state ?? SkillResult::FAILED), 'why' => $part->why ?? $result?->why];

        if ($result === null) {
            return;
        }

        $of = static fn (array $one): array => ['part' => $part->key] + $one;
        $all['rests_on'] = [...$all['rests_on'], ...$result->restsOn];
        $all['made'] = [...$all['made'], ...array_map($of, $result->made)];

        if (! $part->isAnswered()) {
            $all['unknown'][] = ['part' => $part->key, 'key' => (string) ($part->why ?? $result->why)];

            return;
        }

        $all['figures'] = [...$all['figures'], ...array_map(static fn (Figure $one): array => ['part' => $part->key, 'figure' => $one], $result->figures)];
        $all['tables'] = [...$all['tables'], ...array_map($of, $result->tables)];
        $all['findings'] = [...$all['findings'], ...array_map($of, $result->findings)];
        $all['sources'] = [...$all['sources'], ...array_map($of, $result->sources)];
        $result->coverage === null || $all['coverage'][] = $of($result->coverage);
        $all['unknown'] = [...$all['unknown'], ...array_map(static fn (string $key): array => ['part' => $part->key, 'key' => $key], $result->unknown)];

        foreach ($part->advises === null ? [] : $result->tables as $table) {
            if (($table['rows'] ?? []) !== []) {
                $all['advice'][] = ['part' => $part->key, 'skill' => (string) $part->skill, 'words' => $part->advises, 'points_to' => ['kind' => 'table', 'key' => (string) $table['key']]];
            }
        }
    }

    /** @param  array{id: int, order: int, title: string|null, as_of: string|null, result: WorkResult}  $one */
    private static function addOther(array &$all, array $one, bool $whole): void
    {
        $its = $one['result'];
        $part = 'work_'.$one['order'];
        $all['rests_on'] = [...$all['rests_on'], ...$its->restsOn];
        $all['sources'][] = ['part' => $part, 'kind' => 'work_result', 'id' => $one['id'], 'title' => $one['title'], 'as_of' => $one['as_of']];

        if (! $whole) {
            return;
        }

        $of = static fn (array $of): array => ['part' => $part] + $of;
        $title = $one['title'] ?? '#'.$one['order'];
        $all['parts'][] = ['key' => $part, 'title' => ['en' => $title, 'ar' => $title], 'skill' => null, 'skill_version' => null, 'state' => SkillResult::DONE, 'why' => null];

        // Two pieces of work that read the same books mind the same things. It is said once.
        $said = array_column($all['findings'], 'words');
        $new = array_values(array_filter($its->findings, static fn (array $one): bool => ! in_array($one['words'], $said)));

        $all['findings'] = [...$all['findings'], ...array_map($of, $new)];

        foreach (['figures', 'tables', 'coverage', 'unknown', 'advice'] as $what) {
            $all[$what] = [...$all[$what], ...array_map($of, $its->{$what})];
        }
    }

    /**
     * The same figure of the same day and currency that two pieces of work give otherwise.
     *
     * @param  list<array{part: string, figure: Figure}>  $figures
     * @return list<array<string, mixed>>
     */
    private static function disagreements(array $figures): array
    {
        $same = [];

        foreach ($figures as ['part' => $part, 'figure' => $one]) {
            $one->value === null || $same[implode('|', [$one->key, $one->currency, $one->unit, $one->basis, $one->asOf])][$part] = $one;
        }

        $found = [];

        foreach ($same as $by) {
            $first = reset($by);

            if (array_any($by, static fn (Figure $one): bool => ! BigDecimal::of($one->value)->isEqualTo($first->value))) {
                $say = static fn (string $locale): string => (string) __('workforce_work.answer.otherwise', ['what' => $first->label[$locale], 'values' => implode($locale === 'ar' ? '، ' : ', ', array_map(self::amount(...), array_values($by)))], $locale);
                $found[] = ['part' => (string) array_key_first($by), 'key' => 'disagree.'.$first->key, 'words' => ['en' => $say('en'), 'ar' => $say('ar')], 'severity' => 'high', 'rests_on' => [], 'parts' => array_keys($by)];
            }
        }

        return $found;
    }

    /** @return list<array{en: string, ar: string}> */
    private static function lines(array $all): array
    {
        $say = static fn (string $key, \Closure $with): array => ['en' => (string) __('workforce_work.answer.'.$key, $with('en'), 'en'), 'ar' => (string) __('workforce_work.answer.'.$key, $with('ar'), 'ar')];
        $weight = static fn (array $one): int => ($at = array_search($one['severity'] ?? '', self::WEIGHT, true)) === false ? count(self::WEIGHT) : $at;
        $findings = array_filter($all['findings'], static fn (array $one): bool => ! ($one['is_an_aside'] ?? false));
        usort($findings, static fn (array $one, array $other): int => $weight($one) <=> $weight($other));
        $findings = array_slice($findings, 0, self::MOST_FINDINGS);
        $words = static fn (array $of): array => array_map(static fn (array $one): array => ['en' => $one['words']['en'], 'ar' => $one['words']['ar']], array_values($of));
        // What only informs comes after the figures.
        $lines = $words(array_filter($findings, static fn (array $one): bool => $weight($one) < count(self::WEIGHT)));
        // What stood before and the ends of a range are read beside a figure and not in its place.
        $figures = array_filter($all['figures'], static fn (array $one): bool => $one['figure']->value !== null && preg_match('/\.(before|low|high)(@|$)/', $one['figure']->key) !== 1);

        $stood = [];

        foreach ($all['figures'] as $one) {
            $one['figure']->value === null || $stood[$one['part'].' '.$one['figure']->key] = $one['figure'];
        }

        foreach (array_slice($figures, 0, self::MOST_FIGURES) as ['figure' => $one, 'part' => $part]) {
            $before = $stood[$part.' '.preg_replace('/(@|$)/', '.before$1', $one->key, 1)] ?? null;
            $lines[] = $say($one->estimated ? 'about' : 'figure', static fn (string $in): array => [
                'what' => $one->label[$in], 'amount' => self::amount($one), 'day' => ($one->asOf === null ? '' : (string) __('workforce_work.answer.as_of', ['day' => CarbonImmutable::parse(substr($one->asOf, 0, 10))->locale($in)->isoFormat('D MMMM YYYY')], $in))
                    .($before === null ? '' : __('workforce_work.answer.stood_before', ['amount' => self::amount($before)], $in)),
            ]);
        }

        $lines = [...$lines, ...$words(array_filter($findings, static fn (array $one): bool => $weight($one) === count(self::WEIGHT)))];

        if ($lines === []) {
            foreach (array_slice($all['tables'], 0, self::MOST_FINDINGS) as $one) {
                $lines[] = $say('table', static fn (string $in): array => ['what' => $one['title'][$in] ?? $one['title']['en'], 'rows' => (string) count($one['rows'] ?? [])]);
            }
        }

        $all['made'] === [] || $lines[] = $say('made', static fn (string $in): array => ['count' => (string) count($all['made'])]);
        $empty = array_filter($all['parts'], static fn (array $one): bool => $one['state'] === SkillResult::NOTHING_FOUND);
        $silent = array_filter($all['parts'], static fn (array $one): bool => ! in_array($one['state'], [SkillResult::DONE, SkillResult::NOTHING_FOUND], true));
        $names = static fn (array $of, string $in): string => implode($in === 'ar' ? '، ' : ', ', array_map(static fn (array $one): string => $one['title'][$in], $of));
        $empty === [] || $lines[] = $say('nothing_found', static fn (string $in): array => ['parts' => $names($empty, $in)]);
        $silent === [] || $lines[] = $say('without', static fn (string $in): array => ['parts' => $names($silent, $in)]);
        $unknown = count($all['unknown']) - count($silent) + count(array_filter($all['figures'], static fn (array $one): bool => $one['figure']->value === null));
        $unknown <= 0 || $lines[] = $say('unknown', static fn (string $in): array => ['count' => (string) $unknown]);

        return $lines;
    }

    /** As it is, with its thousands apart. Nothing is rounded here. */
    private static function amount(Figure $one): string
    {
        [$whole, $rest] = [...explode('.', ltrim((string) $one->value, '-+'), 2), null];
        $rest = $rest === null || rtrim($rest, '0') === '' ? '' : '.'.(strlen(rtrim($rest, '0')) < 2 ? substr($rest.'0', 0, 2) : rtrim($rest, '0'));

        return (str_starts_with((string) $one->value, '-') ? '-' : '').strrev(implode(',', str_split(strrev($whole), 3))).$rest.($one->currency !== null ? ' '.$one->currency : ($one->unit === '%' || $one->unit === 'percent' ? '%' : ''));
    }
}
