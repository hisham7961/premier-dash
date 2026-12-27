<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Process\Template;
use App\Domain\Strategy\Said;
use App\Domain\Support\Figures;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What somebody should look at in how the work of a company runs. Late is only what passed an agreed time and missed only
 * an approved target. What is told without an agreement is what most time passes on, and it says so. Nothing here is a cause.
 */
final readonly class WhatStandsOut
{
    /** Under so many cases nothing is told of what is usual. */
    public const LEAST = 10;

    /** Out of 100 cases: what one in five does is worth a question. */
    private const WORTH = 20;

    public function __construct(private Looks $looks, private Targets $targets, private Processes $processes) {}

    /** @return list<Standing> the most pressing first */
    public function in(LegalEntity $company, DateRange $days, ?User $reader): array
    {
        $found = [];

        foreach ($this->targets->of($company, $days, $reader) as $one) {
            $target = $one['target'];

            if ($one['state'] === Targets::MISSED) {
                $found[] = $this->one(Standing::TARGET_MISSED, $company, $target->process, $target->measure, $one['cases'], null, [
                    'measure' => self::word('measures.'.$target->measure), 'now' => self::figure($one['now']->money() === null ? (string) $one['now']->decimal() : null, $one['now']->money()), 'target' => self::plain((string) $target->value), 'who' => (string) $target->owner?->name,
                ]);
            }
        }

        foreach ($this->looks->of($company, $days, array_keys($this->processes->openTo($reader, $company))) as $process => $look) {
            if ($look->mined === null) {
                continue;
            }

            $told = $look->mined->told;
            $all = $look->mined->cases();

            foreach ($told['agreed'] as $one) {
                $late = $one['late'] + $one['open_late'];
                $late === 0 || $found[] = $this->one(Standing::LATE, $company, $process, $one['from'].'>'.$one['to'], $late, $late + $one['kept'], ['between' => self::between($process, $one['from'], $one['to']), 'open' => $one['open_late'], 'hours' => self::plain((string) $one['hours'])]);
            }

            if ($all < self::LEAST) {
                continue;
            }

            $waits = array_values(array_filter($told['activities'], static fn (array $one): bool => $one['waiting'] >= self::LEAST && $all * self::WORTH <= $one['waiting'] * 100));
            usort($waits, static fn (array $one, array $other): int => $other['waiting'] <=> $one['waiting']);
            $waits === [] || $found[] = $this->one(Standing::WAITING, $company, $process, $waits[0]['key'], $waits[0]['waiting'], $all, ['step' => Processes::step($process, $waits[0]['key']), 'days' => intdiv($waits[0]['waiting_median'], 86_400)]);
            $told['again']['told'] >= self::LEAST && $told['again']['told'] * self::WORTH <= $told['back'] * 100 && $found[] = $this->one(Standing::DONE_AGAIN, $company, $process, 'back', $told['back'], $told['again']['told'], []);
            $strange = $told['meant']['judged'] - $told['meant']['as_meant'];
            $look->agreed !== null && $told['meant']['judged'] >= self::LEAST && $strange * 100 >= $told['meant']['judged'] * self::WORTH && $found[] = $this->one(Standing::ANOTHER_WAY, $company, $process, 'ways', $strange, $told['meant']['judged'], []);
        }

        $order = array_flip(Standing::KINDS);
        usort($found, static fn (Standing $one, Standing $other): int => [$order[$one->kind], $other->cases, $one->key] <=> [$order[$other->kind], $one->cases, $other->key]);

        return $found;
    }

    /** @param  array<string, mixed>  $with */
    private function one(string $kind, LegalEntity $company, string $process, string $what, int $cases, ?int $of, array $with): Standing
    {
        return new Standing($kind, implode('|', ['operations', $kind, $process, $what]), (int) $company->id, $process, $cases, $of ?? $cases,
            Said::of('enterprise_ops.stands_out.'.$kind, [...$with, 'process' => $this->processes->name($company, $process), 'company' => ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')], 'n' => $cases, 'of' => $of ?? $cases]),
            Said::of('enterprise_ops.besides.'.$kind), '/enterprise/excellence?view=excellence.process&process='.rawurlencode($process).'&entity='.$company->id);
    }

    public static function between(string $process, string $from, string $to): Said
    {
        return $from === Template::WHOLE ? Said::of('enterprise_ops.the_whole') : Said::of('enterprise_ops.between', ['from' => Processes::step($process, $from), 'to' => Processes::step($process, $to)]);
    }

    private static function word(string $key): Said
    {
        return Said::of('enterprise_ops.'.$key);
    }

    private static function figure(?string $number, mixed $money): string
    {
        return $money === null ? self::plain((string) $number) : (string) Figures::money($money->amount, $money->currency);
    }

    public static function plain(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
