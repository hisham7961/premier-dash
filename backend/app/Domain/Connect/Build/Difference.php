<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Manifest\Blanks;
use App\Domain\Fabric\Datasets\Datasets;

/**
 * What one version of a connector says otherwise than another, in the order in which it matters to whoever approves:
 * which servers a right goes to, what is asked there, how far the right reaches, which amounts, currencies, days and
 * states are read from where; then the rest. Against nothing, everything is new.
 */
final class Difference
{
    public const HOST = 'host';

    public const QUESTION = 'question';

    public const RIGHT = 'right';

    public const MEANING = 'meaning';

    public const FIELD = 'field';

    public const REST = 'rest';

    public const ORDER = [self::HOST, self::QUESTION, self::RIGHT, self::MEANING, self::FIELD, self::REST];

    /** Words of the text beside it, that change nothing of what is asked or read. */
    private const ONLY_WORDS = '/(?:^|\.)(?:names|says|about|how|gaps|example|title)(?:\.|$)|^(?:key|version|api)(?:\.|$)/';

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $now
     * @return list<array{what: string, change: string, at: string, before: ?string, now: ?string}>
     */
    public static function of(?array $before, array $now): array
    {
        [$was, $is] = [self::leaves($before ?? []), self::leaves($now)];
        $all = [];

        foreach (array_keys($was + $is) as $at) {
            [$then, $after] = [$was[$at] ?? null, $is[$at] ?? null];

            if ($then === $after) {
                continue;
            }

            $all[] = ['what' => self::what((string) $at), 'change' => $then === null ? 'added' : ($after === null ? 'removed' : 'changed'), 'at' => (string) $at, 'before' => $then, 'now' => $after];
        }

        usort($all, static fn (array $a, array $b): int => [array_search($a['what'], self::ORDER, true), $a['at']] <=> [array_search($b['what'], self::ORDER, true), $b['at']]);

        return $all;
    }

    private static function what(string $at): string
    {
        return match (true) {
            preg_match(self::ONLY_WORDS, $at) === 1 => self::REST,
            preg_match('/^(?:hosts|settings)(?:\.|$)|\.host$|^auth\.consent\.address$/', $at) === 1 => self::HOST,
            preg_match('/^(?:probe|datasets\.[a-z_]+\.(?:ask|one|then|beside|parts)|sources\.list\.ask|auth\.granted|messages)(?:\.|$)/', $at) === 1 => self::QUESTION,
            str_starts_with($at, 'auth.') => self::RIGHT,
            preg_match('/^datasets\.([a-z_]+)\.(?:with\.([a-z_]+)\.)?map\.([a-z_]+)/', $at, $of) === 1 => self::isMeaning($of[1], $of[2], $of[3]) ? self::MEANING : self::FIELD,
            preg_match('/^datasets\.[a-z_]+\.(?:keep_if|zone|with\.[a-z_]+\.keep_if)(?:\.|$)|^sources\./', $at) === 1 => self::MEANING,
            default => self::REST,
        };
    }

    private static function isMeaning(string $dataset, string $child, string $field): bool
    {
        $set = Datasets::all()[$dataset] ?? null;
        $set = $child === '' ? $set : ($set->children[$child] ?? null);

        return Lines::needsAPerson("datasets.{$dataset}.map.{$field}", $set?->fields[$field]->type ?? null);
    }

    /** One line for each question and each field, and one for each value elsewhere. @param array<string, mixed> $told @return array<string, string> */
    private static function leaves(array $told): array
    {
        $leaves = [];
        $walk = static function (mixed $one, string $at) use (&$walk, &$leaves): void {
            $isWhole = preg_match('/^datasets\.[a-z_]+\.(?:with\.[a-z_]+\.)?map\.[a-z_]+$|^settings\.\d+$|^auth\.secrets\.\d+$|^(?:datasets\.[a-z_]+\.ask|probe)\.(?:query|body)$/', $at) === 1;

            if (is_array($one) && $one !== [] && ! $isWhole) {
                foreach ($one as $name => $value) {
                    $walk($value, ltrim("{$at}.{$name}", '.'));
                }

                return;
            }

            // Nothing in it is the same as not being there.
            if ($one === [] || $one === null) {
                return;
            }

            $leaves[$at] = mb_substr(is_string($one) ? $one : (string) json_encode($one, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 500);
        };
        $walk($told, '');

        return $leaves;
    }

    /**
     * What a version asks, in a few lines for whoever approves it.
     *
     * @param  array<string, mixed>  $told
     * @return array{hosts: list<string>, questions: list<string>, rights: list<string>, fills: list<string>}
     */
    public static function inShort(array $told): array
    {
        $questions = [];

        foreach (['probe' => $told['probe'] ?? null, 'sources' => $told['sources']['list']['ask'] ?? null, 'granted' => $told['auth']['granted'] ?? null] as $ask) {
            is_array($ask) && $questions[] = self::question($ask);
        }

        foreach ((array) ($told['datasets'] ?? []) as $one) {
            foreach ([$one['ask'] ?? null, $one['one'] ?? null, ...array_values((array) ($one['then'] ?? [])), ...array_values((array) ($one['beside'] ?? [])), ...array_map(static fn (mixed $part): mixed => $part['ask'] ?? null, array_values((array) ($one['parts'] ?? [])))] as $ask) {
                is_array($ask) && $questions[] = self::question($ask);
            }
        }

        return [
            'hosts' => array_values(array_filter((array) ($told['hosts'] ?? []), is_string(...))),
            'questions' => array_values(array_unique($questions)),
            'rights' => array_values(array_filter((array) ($told['auth']['reads'] ?? []), is_string(...))),
            'fills' => Blanks::in($told['hosts'] ?? []),
        ];
    }

    /** @param  array<string, mixed>  $ask */
    private static function question(array $ask): string
    {
        return strtoupper((string) ($ask['method'] ?? 'GET')).' '.(string) ($ask['path'] ?? '');
    }
}
