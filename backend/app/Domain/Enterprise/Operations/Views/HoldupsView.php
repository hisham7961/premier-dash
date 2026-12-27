<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Operations\Look;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\WhatStandsOut;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;

/** What holds things up, over all processes: where most time passes, what waits now, and what was agreed about it. */
final readonly class HoldupsView implements View
{
    use OfWork;

    public const KEY = 'operations.holdups';

    public function __construct(private WhatStandsOut $standsOut) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('holdups.title'), self::say('holdups.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.03', 'D08.04', 'S11.1.2'], self::RESTS);
    }

    public function answer(Ask $ask): Answer
    {
        $looks = self::looks($ask);

        return Building::for($ask)
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => self::lookAt(array_merge(...array_values(array_map(fn ($one): array => $this->standsOut->in($one, $ask->days, $ask->reader), self::companies($ask))))))
            ->block('holdups', self::say('blocks.holdups'), static fn (): ?Table => self::holdups($ask, $looks))
            ->block('waiting_now', self::say('blocks.waiting_now'), static fn (): ?Table => self::waitingNow($ask, $looks))
            ->answer(self::coverage($ask), self::gaps($ask, $looks), self::say('holdups.method'));
    }

    /** @param  array<int, array<string, Look>>  $looks */
    private static function holdups(Ask $ask, array $looks): ?Table
    {
        [$found, $companies] = [[], self::companies($ask)];

        foreach ($looks as $id => $some) {
            foreach ($some as $process => $look) {
                foreach (array_slice($look->mined?->mostTimePasses() ?? [], 0, 5) as $one) {
                    if ($one['median'] === null || $one['number'] < 2) {
                        continue;
                    }

                    $agreed = array_find($look->mined->told['agreed'], static fn (array $its): bool => $its['from'] === $one['from'] && $its['to'] === $one['to']);
                    $found[] = [$one['total'], self::row("{$id}|{$process}|{$one['from']}>{$one['to']}", [
                        'process' => self::name($look), 'company' => self::whose($companies[$id]), 'between' => WhatStandsOut::between($process, $one['from'], $one['to']),
                        'number' => self::count($one['number']), 'usual' => $look->mined->hours($one['median'], $one['number'], $one['of_a_day']), 'mostly' => $look->mined->hours($one['most'], $one['number'], $one['of_a_day']), 'share' => $one['share'],
                        'agreed' => $agreed === null ? self::say('nothing_agreed') : self::say('agreed_in.'.$agreed['in'], ['hours' => WhatStandsOut::plain((string) $agreed['hours'])]),
                    ], self::view('process', $id, ['process' => $process]), $agreed !== null && $agreed['late'] + $agreed['open_late'] > 0 ? Block::WATCH : null)];
                }
            }
        }

        usort($found, static fn (array $one, array $other): int => $other[0] <=> $one[0]);

        return $found === [] ? null : self::table($ask, 'holdups', [self::column('process', isMain: true), self::ofWhom($ask), self::column('between', isMain: true), self::figures('number'), self::figures('usual', true), self::figures('mostly'), self::figures('share'), self::column('agreed')], array_column($found, 1), self::say('holdups.says'));
    }

    /** @param  array<int, array<string, Look>>  $looks */
    private static function waitingNow(Ask $ask, array $looks): ?Table
    {
        [$rows, $companies] = [[], self::companies($ask)];

        foreach ($looks as $id => $some) {
            foreach ($some as $process => $look) {
                foreach ($look->mined?->told['activities'] ?? [] as $one) {
                    $one['waiting'] === 0 || $rows[] = self::row("{$id}|{$process}|{$one['key']}", [
                        'process' => self::name($look), 'company' => self::whose($companies[$id]), 'after' => Processes::step($process, $one['key']), 'open' => self::count($one['waiting']),
                        'usual' => $look->mined->hours($one['waiting_median'], $one['waiting']), 'longest' => $look->mined->hours($one['waiting_longest'], $one['waiting']), 'order' => $one['waiting'],
                    ], self::view('process', $id, ['process' => $process]));
                }
            }
        }

        usort($rows, static fn (array $one, array $other): int => $other['cells']['order'] <=> $one['cells']['order']);

        return self::whole('waiting_now', [self::column('process', isMain: true), self::ofWhom($ask), self::column('after', isMain: true), self::figures('open', true), self::column('usual_since', Column::FIGURE), self::figures('longest')],
            array_map(static fn (array $one): array => [...$one, 'cells' => ['usual_since' => $one['cells']['usual'], ...array_diff_key($one['cells'], ['order' => 1, 'usual' => 1])]], array_slice($rows, 0, 25)), self::say('holdups.now_says'));
    }
}
