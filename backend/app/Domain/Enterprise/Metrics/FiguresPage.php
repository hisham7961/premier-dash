<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;

/** The dictionary as a page: every figure this reader may see, what it is, how it is worked out and what it rests on. */
final class FiguresPage implements View
{
    public const KEY = 'data.figures';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'data', self::say('title'), self::say('about'), permissions: [], asks: ['S3.4.4', 'D02.15'], datasets: [], filters: [Filter::SEARCH],
            sorts: [['key' => 'name', 'title' => self::say('name')], ['key' => 'group', 'title' => self::say('group')]], isOfDays: false,
        );
    }

    public function answer(Ask $ask): Answer
    {
        $search = $ask->only(Filter::SEARCH);
        $found = array_values(array_filter(Dictionary::openTo($ask->reader), static fn (Figure $one): bool => $search === null
            || mb_stripos(implode(' ', [$one->id, $one->en, $one->ar, $one->aboutEn, $one->aboutAr]), (string) $search) !== false));
        $by = ltrim((string) $ask->sort, '-');

        if ($by !== '') {
            usort($found, static fn (Figure $one, Figure $other): int => (str_starts_with((string) $ask->sort, '-') ? -1 : 1) * strnatcasecmp($by === 'group' ? $one->group.$one->en : self::name($one), $by === 'group' ? $other->group.$other->en : self::name($other)));
        }

        return Building::for($ask)->block('figures', self::say('title'), fn (): Table => $this->table($found, $ask))->answer([], method: self::say('method'));
    }

    /** @param  list<Figure>  $found */
    private function table(array $found, Ask $ask): Table
    {
        return new Table('figures', self::say('title'), [
            new Column('name', self::say('name'), Column::WORDS, true, 'name'), new Column('about', self::say('what'), Column::WORDS, true), new Column('formula', self::say('formula')), new Column('basis', self::say('basis')),
            new Column('group', self::say('group'), sort: 'group'), new Column('version', self::say('version')),
        ], array_map(static fn (Figure $one): array => ['key' => $one->id, 'link' => null, 'tone' => null, 'cells' => [
            'name' => Said::of('enterprise_metrics.as_told', ['words' => ['en' => $one->en, 'ar' => $one->ar]]), 'about' => Said::of('enterprise_metrics.as_told', ['words' => ['en' => $one->aboutEn, 'ar' => $one->aboutAr]]),
            'formula' => Said::of('enterprise_metrics.as_told', ['words' => ['en' => $one->formulaEn, 'ar' => $one->formulaAr]]), 'basis' => Said::of('enterprise_metrics.as_told', ['words' => ['en' => $one->basisEn, 'ar' => $one->basisAr]]),
            'group' => Said::of('enterprise_metrics.groups.'.$one->group), 'version' => $one->version,
        ]], array_slice($found, ($ask->page - 1) * $ask->size, $ask->size)), $ask->page, max(1, (int) ceil(count($found) / $ask->size)), count($found));
    }

    private static function name(Figure $one): string
    {
        return app()->getLocale() === 'ar' ? $one->ar : $one->en;
    }

    private static function say(string $what): Said
    {
        return Said::of('enterprise_metrics.page.'.$what);
    }
}
