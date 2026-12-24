<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** A brief as a file, for the shared reports: exactly what its reader may read of it, and what is not known. */
final class BriefFile
{
    public const VIEW = 'strategy_brief';

    private const COLUMNS = ['section' => 'text', 'what' => 'text', 'severity' => 'text', 'day' => 'date', 'stands' => 'text'];

    /** @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: \Generator, notes: list<string>} */
    public function build(BriefRead $read, string $locale): array
    {
        $brief = $read->brief;
        $say = static fn (string $key, array $with = []): string => Said::of('strategy_office.file.'.$key, $with)->in($locale);
        $quiet = $read->notKnown();
        $names = static fn (array $parts): string => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (Said $one): string => $one->in($locale), $parts));

        return [
            'title' => $say('title', ['brief' => OfficeTold::titleOf($brief), 'company' => BriefTelling::nameOf($brief)]),
            'columns' => array_keys(self::COLUMNS), 'types' => array_values(self::COLUMNS),
            'headers' => array_map(static fn (string $one): string => $say('columns.'.$one), array_keys(self::COLUMNS)),
            'rows' => self::rows($read, $say, $locale),
            'notes' => array_values(array_filter([
                $read->inOneSentence()->in($locale),
                $say('made', ['at' => $brief->made_at->utc()->format('Y-m-d H:i'), 'edition' => (string) $brief->edition]),
                $quiet['silent'] === [] ? null : $say('silent', ['parts' => $names($quiet['silent'])]),
                $quiet['silent_without_a_name'] === 0 ? null : $say('silent_unnamed', ['count' => (string) $quiet['silent_without_a_name']]),
                $quiet['failed'] === [] ? null : $say('failed', ['parts' => $names($quiet['failed'])]),
                $quiet['failed_without_a_name'] === 0 ? null : $say('failed_unnamed', ['count' => (string) $quiet['failed_without_a_name']]),
                $quiet['lines_failed'] ? $say('lines_failed') : null,
                $read->withheld ? $say('withheld') : null,
            ])),
        ];
    }

    /** @param  \Closure(string, array<string, mixed>=): string  $say */
    private static function rows(BriefRead $read, \Closure $say, string $locale): \Generator
    {
        foreach ($read->sections as $section) {
            $title = $section['title']->in($locale);

            if ($section['facts'] === [] && $section['more'] === 0) {
                yield ['section' => $title, 'what' => $say('states.'.$section['state']), 'severity' => null, 'day' => null, 'stands' => null];
            }

            foreach ($section['facts'] as $fact) {
                yield [
                    'section' => $title, 'what' => $fact['said']->in($locale), 'severity' => Said::of('strategy_office.severity.'.$fact['severity'])->in($locale), 'day' => $fact['on'],
                    'stands' => $fact['stale'] === null ? null : $say('stale.'.$fact['stale']),
                ];
            }

            if ($section['more'] > 0) {
                yield ['section' => $title, 'what' => $say('more', ['count' => (string) $section['more']]), 'severity' => null, 'day' => null, 'stands' => null];
            }
        }

        foreach ($read->lines as $line) {
            foreach ($line['lines'] as $its) {
                foreach ($its['points'] as $point) {
                    /** @var Metric $metric */
                    $metric = $point['metric'];

                    yield [
                        'section' => $line['title']->in($locale).($its['name'] === null ? '' : ' ('.$its['name'].')'),
                        'what' => $metric->isAvailable() ? FiguresOfTheDays::written($metric) : $say('point_not_known', ['why' => $metric->explained()]), 'severity' => null, 'day' => $point['to'], 'stands' => null,
                    ];
                }
            }
        }
    }
}
