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

    /** Text beside it at the very places it has: it changes nothing of what is asked or read. A name the writer chose is none. */
    private const ONLY_WORDS = '/^(?:key|version|api|names|about|gaps|auth\.how|messages\.how|datasets\.[a-z_]+\.(?:gaps|says))(?:\.|$)/';

    /** So much of one value is shown. What is compared is all of it. */
    public const SHOWN = 2_000;

    /** A value longer than this is told part by part, so one word in it cannot stand unseen among the others. */
    private const LONG = 300;

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $now
     * @return list<array{what: string, change: string, at: string, before: ?string, now: ?string, is_part: bool}> `is_part` where only the part that differs is shown
     */
    public static function of(?array $before, array $now): array
    {
        [$was, $is] = [self::leaves($before ?? []), self::leaves($now)];

        foreach (array_keys($was + $is) as $at) {
            [$then, $after] = [$was[$at] ?? null, $is[$at] ?? null];

            if ($then !== $after && (is_array($then) || is_array($after)) && max(mb_strlen(self::written($then) ?? ''), mb_strlen(self::written($after) ?? '')) > self::LONG) {
                unset($was[$at], $is[$at]);
                $was += is_array($then) ? self::leaves($then, (string) $at, false) : ($then === null ? [] : [$at => $then]);
                $is += is_array($after) ? self::leaves($after, (string) $at, false) : ($after === null ? [] : [$at => $after]);
            }
        }

        $all = [];

        foreach (array_keys($was + $is) as $at) {
            [$then, $after] = [self::written($was[$at] ?? null), self::written($is[$at] ?? null)];

            if ($then === $after) {
                continue;
            }

            [$first, $second, $isPart] = self::shown($then, $after);
            $all[] = ['what' => self::what((string) $at), 'change' => $then === null ? 'added' : ($after === null ? 'removed' : 'changed'), 'at' => (string) $at, 'before' => $first, 'now' => $second, 'is_part' => $isPart];
        }

        usort($all, static fn (array $a, array $b): int => [array_search($a['what'], self::ORDER, true), $a['at']] <=> [array_search($b['what'], self::ORDER, true), $b['at']]);

        return $all;
    }

    /**
     * Of a long value the part from where the two begin to differ to where they agree again, with a little around it.
     *
     * @return array{0: ?string, 1: ?string, 2: bool}
     */
    private static function shown(?string $before, ?string $now): array
    {
        if (max(mb_strlen($before ?? ''), mb_strlen($now ?? '')) <= self::LONG) {
            return [$before, $now, false];
        }

        if ($before === null || $now === null) {
            return [$before === null ? null : self::cut($before), $now === null ? null : self::cut($now), mb_strlen($before ?? $now) > self::SHOWN];
        }

        [$was, $is] = [mb_str_split($before), mb_str_split($now)];
        [$most, $from, $same] = [min(count($was), count($is)), 0, 0];

        while ($from < $most && $was[$from] === $is[$from]) {
            $from++;
        }

        while ($same < $most - $from && $was[count($was) - 1 - $same] === $is[count($is) - 1 - $same]) {
            $same++;
        }

        $of = static function (array $signs) use ($from, $same): string {
            [$begins, $ends] = [max(0, $from - 60), min(count($signs), count($signs) - $same + 60)];

            return ($begins > 0 ? '… ' : '').self::cut(implode('', array_slice($signs, $begins, $ends - $begins))).($ends < count($signs) ? ' …' : '');
        };

        return [$of($was), $of($is), true];
    }

    private static function cut(string $text): string
    {
        return mb_strlen($text) <= self::SHOWN ? $text : mb_substr($text, 0, self::SHOWN).' …';
    }

    private static function written(mixed $value): ?string
    {
        return $value === null ? null : (is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Servers, questions and rights are asked for first, so nothing a writer calls by a harmless name passes for one. */
    private static function what(string $at): string
    {
        return match (true) {
            preg_match(self::ONLY_WORDS, $at) === 1 => self::REST,
            preg_match('/^(?:hosts|settings)(?:\.|$)|\.host$|^auth\.consent\.address$/', $at) === 1 => self::HOST,
            preg_match('/^(?:probe|datasets\.[a-z_]+\.(?:ask|one|then|beside|parts|pages)|sources\.list\.ask|auth\.granted|messages)(?:\.|$)/', $at) === 1 => self::QUESTION,
            str_starts_with($at, 'auth.') => self::RIGHT,
            preg_match('/^datasets\.([a-z_]+)\.(?:with\.([a-z_]+)\.)?map\.([a-z_]+)/', $at, $of) === 1 => self::isMeaning($of[1], $of[2], $of[3]) ? self::MEANING : self::FIELD,
            preg_match('/^datasets\.[a-z_]+\.(?:keep_if|zone|rows|rows_may_miss|one_row|must|whole|keeps|by|days|with\.[a-z_]+\.(?:keep_if|rows|each))(?:\.|$)|^sources\.|^errors(?:\.|$)/', $at) === 1 => self::MEANING,
            default => self::REST,
        };
    }

    private static function isMeaning(string $dataset, string $child, string $field): bool
    {
        $set = Datasets::all()[$dataset] ?? null;
        $set = $child === '' ? $set : ($set->children[$child] ?? null);

        return Lines::needsAPerson("datasets.{$dataset}.map.{$field}", $set?->fields[$field]->type ?? null);
    }

    /**
     * One line for each question and each field, and one for each value elsewhere, each whole.
     *
     * @param  array<array-key, mixed>  $told
     * @return array<string, mixed>
     */
    private static function leaves(array $told, string $from = '', bool $keepsWhole = true): array
    {
        $leaves = [];
        $walk = static function (mixed $one, string $at) use (&$walk, &$leaves, $keepsWhole): void {
            $isWhole = $keepsWhole && preg_match('/^datasets\.[a-z_]+\.(?:with\.[a-z_]+\.)?map\.[a-z_]+$|^settings\.\d+$|^auth\.secrets\.\d+$|^(?:datasets\.[a-z_]+\.ask|probe)\.(?:query|body)$/', $at) === 1;

            if (is_array($one) && $one !== [] && ! $isWhole) {
                foreach ($one as $name => $value) {
                    // A name with a dot in it stands in quotes, or two places could go by one name.
                    $walk($value, ltrim($at.'.'.(is_string($name) && strpbrk($name, '."') !== false ? json_encode($name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $name), '.'));
                }

                return;
            }

            // Nothing in it is the same as not being there.
            if ($one !== [] && $one !== null) {
                $leaves[$at] = $one;
            }
        };
        $walk($told, $from);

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
