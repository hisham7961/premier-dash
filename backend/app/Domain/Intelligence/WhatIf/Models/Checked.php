<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * What somebody asks of a model, laid over what the facts tell and held against the bounds of each lever.
 *
 * A value outside its bounds is refused with the bounds, never moved inside them in silence.
 *
 * @phpstan-type Problem array{why: string, lever: ?string, part: ?string, case: ?string, least: ?string, most: ?string}
 */
final readonly class Checked
{
    /** More parts than this beside each other are read by nobody. */
    public const int MOST_PARTS = 12;

    /**
     * @param  array{careful: list<array{lever: string, part: ?string, value: string}>, hopeful: list<array{lever: string, part: ?string, value: string}>}  $cases  what a person said of the outer cases
     * @param  list<Problem>  $problems
     */
    private function __construct(public Supposed $middle, public array $cases, public array $problems) {}

    /**
     * @param  Supposed  $told  what the facts tell, with nothing where they tell nothing
     * @param  array{whole?: array<string, ?string>, parts?: ?list<array{key: string, name?: ?string, values?: array<string, ?string>}>, careful?: array<string, mixed>, hopeful?: array<string, mixed>}  $asked  `parts` null: those the facts tell of
     */
    public static function of(ScenarioModel $model, Supposed $told, array $asked): self
    {
        $problems = [];
        $whole = self::values($model->levers(), $told->whole, $asked['whole'] ?? [], null, null, $problems);
        $parts = [];

        if ($model->leversOfAPart() !== []) {
            $wanted = $asked['parts'] ?? array_map(static fn (int|string $key): array => ['key' => (string) $key], array_keys($told->parts));
            count($wanted) <= self::MOST_PARTS || $problems[] = self::problem('too_many_parts', most: (string) self::MOST_PARTS);

            foreach (array_slice($wanted, 0, self::MOST_PARTS) as $one) {
                $known = $told->parts[$one['key']] ?? null;
                $values = self::values($model->leversOfAPart(), $known['values'] ?? [], $one['values'] ?? [], (string) $one['key'], null, $problems);
                // What was learned holds as long as a person moves only what they decide, and not what comes of it.
                $isLearned = ($known['is_learned'] ?? false) && ! array_any($model->leversOfAPart(), static fn (ModelLever $lever): bool => $lever->sways !== 0 && ($values[$lever->key]['by'] ?? null) === Supposed::SAID);
                $parts[$one['key']] = ['name' => $known['name'] ?? (string) ($one['name'] ?? $one['key']), 'values' => $values, ...($isLearned ? ['is_learned' => true] : [])];
            }
        } elseif (($asked['parts'] ?? []) !== []) {
            $problems[] = self::problem('no_parts_here');
        }

        $middle = new Supposed($whole, $parts);
        $cases = ['careful' => [], 'hopeful' => []];

        foreach (array_keys($cases) as $case) {
            $said = $asked[$case] ?? [];

            foreach (self::values($model->levers(), [], $said['whole'] ?? [], null, $case, $problems, true) as $lever => $value) {
                $cases[$case][] = ['lever' => $lever, 'part' => null, 'value' => (string) $value['value']];
            }

            foreach ($said['parts'] ?? [] as $key => $values) {
                if (! isset($parts[$key])) {
                    $problems[] = self::problem('no_such_part', part: (string) $key, case: $case);

                    continue;
                }

                foreach (self::values($model->leversOfAPart(), [], $values, (string) $key, $case, $problems, true) as $lever => $value) {
                    $cases[$case][] = ['lever' => $lever, 'part' => (string) $key, 'value' => (string) $value['value']];
                }
            }
        }

        $of = $model->problems($middle);
        array_push($problems, ...array_map(self::problem(...), $of));

        // An outer case is asked the same, as a step away from the middle one: whoever moves the price there says there what the demand does.
        foreach ($cases as $case => $moved) {
            $its = array_reduce($moved, static fn (Supposed $in, array $one): Supposed => $in->with($one['lever'], $one['value'], $one['part']), $middle->asItStands());
            array_push($problems, ...array_map(static fn (string $why): array => self::problem($why, case: $case), array_diff($model->problems($its), $of)));
        }

        return new self($middle, $cases, $problems);
    }

    /**
     * @param  list<ModelLever>  $levers
     * @param  array<string, array{value: ?string, by: string, was: ?string}>  $told
     * @param  array<string, ?string>  $said
     * @param  list<Problem>  $problems
     * @return array<string, array{value: ?string, by: string, was: ?string}>
     */
    private static function values(array $levers, array $told, array $said, ?string $part, ?string $case, array &$problems, bool $onlySaid = false): array
    {
        $values = [];

        foreach ($levers as $lever) {
            $was = $told[$lever->key]['value'] ?? null;

            if (array_key_exists($lever->key, $said) && $said[$lever->key] !== null) {
                $value = self::number((string) $said[$lever->key]);

                if ($value === null || Number::of($value)->isBelow($lever->least) || Number::of($value)->isAbove($lever->most)) {
                    $problems[] = self::problem($value === null ? 'not_a_number' : 'out_of_bounds', $lever->key, $part, $case, $lever->least, $lever->most);

                    continue;
                }

                $values[$lever->key] = Supposed::value($value, $was !== null && Number::of($was)->minus($value)->value?->isZero() === true ? $told[$lever->key]['by'] : Supposed::SAID, $was);
            } elseif (! $onlySaid) {
                $values[$lever->key] = match (true) {
                    $was !== null => $told[$lever->key],
                    default => Supposed::value($lever->usual, Supposed::USUAL),
                };
            }
        }

        foreach (array_diff_key($said, array_column(array_map(static fn (ModelLever $one): array => ['key' => $one->key], $levers), 'key', 'key')) as $unknown => $value) {
            $problems[] = self::problem('no_such_lever', (string) $unknown, $part, $case);
        }

        return $values;
    }

    /** Up to thirteen places before the point and eighteen behind it, of which those count that {@see ModelLever::plain()} tells, or null. */
    private static function number(string $said): ?string
    {
        return preg_match('/^-?\d{1,13}(\.\d{1,18})?$/', $said) === 1 ? ModelLever::plain(Number::of($said)) : null;
    }

    /** @return Problem */
    private static function problem(string $why, ?string $lever = null, ?string $part = null, ?string $case = null, ?string $least = null, ?string $most = null): array
    {
        return ['why' => $why, 'lever' => $lever, 'part' => $part, 'case' => $case, 'least' => $least, 'most' => $most];
    }
}
