<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Library;

use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\Ways\AsksATool;
use App\Domain\Workforce\Skills\Ways\Way;
use App\Domain\Workforce\Skills\Words;

/** One part of the library: skills of one field, each with what it takes, what it costs in rights and which way it goes. */
abstract class Shelf
{
    /** @return list<Ability> */
    abstract public static function skills(): array;

    /**
     * @param  list<string>  $domains  departments
     * @param  list<string>  $rights  without which it does nothing
     * @param  list<Way>  $ways
     * @param  list<string>  $opens
     * @param  list<string>  $needs
     * @param  list<string>  $instead
     * @param  list<string>  $fits
     * @param  array<string, array<string, mixed>>  $takes  only for a skill another piece answers for
     * @param  list<string>  $requires
     */
    protected static function skill(
        string $key, string $act, array $domains, array $rights, array $ways, array $opens = [], array $needs = [], array $instead = [], array $fits = [],
        string $data = 'confidential', string $reach = 'company', string $effect = 'none', string $review = 'checks', string $cost = 'none', ?string $piece = null,
        array $takes = [], array $requires = [], int $version = 1,
    ): Ability {
        $gives = ['figures' => [], 'tables' => []];

        foreach ($ways as $way) {
            $takes += $way->takes();
            $requires = [...$requires, ...$way->requires()];
            $its = $way->gives();

            foreach ($gives as $what => $keys) {
                $gives[$what] = $keys === null || $its[$what] === null ? null : [...$keys, ...$its[$what]];
            }
        }

        // One company of an office of several, by its number. In the office of one it changes nothing.
        $reach === 'group' || $takes['company'] = ['type' => 'integer', 'minimum' => 1];

        return new Ability(
            new SkillDefinition(
                $key, $version, Words::both("skills.{$key}.name"), Words::both("skills.{$key}.purpose"), $domains,
                ['type' => 'object', 'properties' => $takes, 'required' => array_values(array_unique($requires)), 'additionalProperties' => false],
                self::output($piece === null ? $gives : ['figures' => null, 'tables' => null], $effect),
                $rights, $data, $reach, $effect, $review, $cost, $fits, $needs, ['contract', 'without_its_data', 'another_company'],
            ),
            $act, $ways, $opens, $instead, $piece,
        );
    }

    /**
     * @param  array<string, mixed>  $always
     * @param  array<string, array<string, mixed>>  $takes
     * @param  list<string>  $requires
     */
    protected static function tool(string $tool, string $of, array $always = [], array $takes = [], array $requires = [], bool $overDays = false, bool $twice = false): AsksATool
    {
        return new AsksATool($tool, $of, $always, $takes, $requires, $overDays, $twice);
    }

    /**
     * What it may give back. A figure of one of several parts has the part behind its key.
     *
     * @param  array{figures: list<string>|null, tables: list<string>|null}  $gives
     * @return array<string, mixed>
     */
    private static function output(array $gives, string $effect): array
    {
        $keys = static fn (?array $known): array => ['type' => 'string', 'pattern' => $known === null
            ? '^[A-Za-z0-9][A-Za-z0-9_.:@-]*$'
            : '^('.implode('|', array_map(preg_quote(...), array_values(array_unique($known)))).')(\.(low|high))?(@[ce]\d+)?$'];
        $list = static fn (?array $known): array => $known === [] ? ['type' => 'array', 'items' => ['type' => 'object'], 'maxItems' => 0] : ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['key' => $keys($known)], 'additionalProperties' => true]];

        return ['type' => 'object', 'properties' => [
            'figures' => $list($gives['figures']), 'tables' => $list($gives['tables']),
            'made' => ['type' => 'array', 'items' => ['type' => 'object'], ...($effect === 'none' ? ['maxItems' => 0] : [])],
        ]];
    }
}
