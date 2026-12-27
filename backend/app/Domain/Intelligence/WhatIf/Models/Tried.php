<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * A model gone through: three cases beside each other, what differs between them, and which lever moves the result most.
 *
 * The outer cases are no forecast. Where the facts or a person did not say how far something may differ, the usual
 * spread of the lever is taken, and each such difference is told with who said it.
 */
final readonly class Tried
{
    public const array CASES = ['careful', 'middle', 'hopeful'];

    /** Each lever is moved by so much of itself, up and down, while all others stay. */
    public const int A_TENTH = 10;

    private const int MOST_LEVERS = 8;

    /**
     * @param  array<string, array{in: Supposed, out: Outcome}>  $cases
     * @param  list<array{lever: string, part: ?string, careful: string, middle: string, hopeful: string, by: string}>  $differs
     * @param  list<array{lever: string, part: ?string, less: ?string, more: ?string, moves: string}>  $sensitivity  the line that was asked for, with a tenth less and a tenth more of the lever
     */
    private function __construct(public ScenarioModel $model, public array $cases, public array $differs, public string $by, public array $sensitivity) {}

    /** @param  ?string  $by  the line the levers are held against; the one that leads where none is named */
    public static function of(ScenarioModel $model, Supposed $middle, array $said = [], ?string $by = null): self
    {
        $lines = array_column(array_map(static fn (ModelLine $one): array => ['key' => $one->key], $model->lines()), 'key');
        $by = in_array($by, $lines, true) ? $by : $lines[0];
        [$careful, $hopeful, $differs] = [$middle, $middle, []];

        foreach (self::each($model, $middle) as [$lever, $part, $value]) {
            [$least, $most] = array_map(static fn (string $case): ?string => array_find($said[$case] ?? [], static fn (array $one): bool => $one['lever'] === $lever->key && $one['part'] === $part)['value'] ?? null, ['careful', 'hopeful']);
            $isSaid = $least !== null || $most !== null;

            // A person who names one of the outer cases means the other to stay as it is. A lever at its usual value is not guessed at.
            [$least, $most] = match (true) {
                $isSaid => [$least ?? $value, $most ?? $value],
                $lever->sways === 0 || ($part === null ? $middle->whole : $middle->parts[$part]['values'])[$lever->key]['by'] === Supposed::USUAL => [$value, $value],
                default => [$lever->swayed($value, false), $lever->swayed($value, true)],
            };

            if ($least !== $value || $most !== $value) {
                $careful = $careful->with($lever->key, $least, $part, $isSaid ? Supposed::SAID : Supposed::USUAL);
                $hopeful = $hopeful->with($lever->key, $most, $part, $isSaid ? Supposed::SAID : Supposed::USUAL);
                $differs[] = ['lever' => $lever->key, 'part' => $part, 'careful' => $least, 'middle' => $value, 'hopeful' => $most, 'by' => $isSaid ? Supposed::SAID : Supposed::USUAL];
            }
        }

        $cases = array_map(static fn (Supposed $in): array => ['in' => $in, 'out' => $model->run($in)], ['careful' => $careful, 'middle' => $middle, 'hopeful' => $hopeful]);

        return new self($model, $cases, $differs, $by, self::sensitivity($model, $middle, $cases['middle']['out']->lines[$by], $by));
    }

    /** @return list<array{lever: string, part: ?string, less: ?string, more: ?string, moves: string}> */
    private static function sensitivity(ScenarioModel $model, Supposed $middle, Number $now, string $by): array
    {
        $found = [];

        foreach ($now->isKnown() ? self::each($model, $middle) : [] as [$lever, $part, $value]) {
            if (Number::of($value)->value?->isZero()) {
                continue;
            }

            $moved = array_map(static fn (int $percent): Supposed => $middle->with($lever->key, ModelLever::plain(Number::of($value)->times(Number::of(100 + $percent)->part())->atLeast($lever->least)->atMost($lever->most)), $part, Supposed::USUAL), [-self::A_TENTH, self::A_TENTH]);

            // A tenth of a month is none: what the model cannot be asked is not tried.
            if (array_any($moved, static fn (Supposed $in): bool => $model->problems($in) !== [])) {
                continue;
            }

            [$less, $more] = array_map(static fn (Supposed $in): Number => $model->run($in)->lines[$by], $moved);

            $moves = $more->isKnown() && $less->isKnown() ? $more->minus($less) : Number::of(0);

            if ($moves->value?->isZero() === false) {
                $found[] = ['lever' => $lever->key, 'part' => $part, 'less' => $less->told(6), 'more' => $more->told(6), 'moves' => (string) $moves->atLeast(Number::of(0)->minus($moves))->told(6)];
            }
        }

        usort($found, static fn (array $one, array $other): int => bccomp($other['moves'], $one['moves'], 6) ?: strcmp($one['lever'].$one['part'], $other['lever'].$other['part']));

        return array_slice($found, 0, self::MOST_LEVERS);
    }

    /** @return iterable<array{ModelLever, ?string, string}> every lever that has a value */
    private static function each(ScenarioModel $model, Supposed $in): iterable
    {
        foreach ($model->levers() as $lever) {
            if (($value = $in->whole[$lever->key]['value'] ?? null) !== null) {
                yield [$lever, null, $value];
            }
        }

        foreach (array_keys($in->parts) as $part) {
            foreach ($model->leversOfAPart() as $lever) {
                if (($value = $in->parts[$part]['values'][$lever->key]['value'] ?? null) !== null) {
                    yield [$lever, (string) $part, $value];
                }
            }
        }
    }
}
