<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

use App\Domain\Fabric\Datasets\Field;

/** What a manifest says of one field: where the value stands and how it is read, in the few words there are for it. */
final readonly class FieldTold
{
    public const PLACE = 'place';

    /** The currency of the source, where a provider names none with the amount. */
    public const SOURCE = 'source';

    /** The number of the row in its parent, where a provider gives a child none of its own. */
    public const NTH = 'nth';

    /**
     * @param  string  $from  `place`, `source`, `nth`, or one of `ManifestCheck::FROM`
     * @param  mixed  $what  the place, the places, or the value itself
     * @param  string  $as  the word it is read by
     * @param  ?string  $param  what stands behind the colon of it
     * @param  array<string, string>|null  $words  our words for theirs
     * @param  ?int  $olderThan  days behind the one it is read from, from when on a flag says yes
     * @param  ?int  $youngerThan  the opposite: so many days a flag says yes, and then no more
     * @param  array<string, int>  $places  how many places behind the point this provider counts in, by currency, where that is not what ISO 4217 says
     * @param  ?string  $under  what a number stands under that is only one of its kind among its own: 42 is a server and a disk
     */
    private function __construct(
        public Field $field,
        public string $from,
        public mixed $what,
        public string $as,
        public ?string $param,
        public ?array $words,
        public ?string $else,
        public ?int $last,
        public bool $isTurned,
        public string $currencyField,
        public ?int $olderThan = null,
        public array $places = [],
        public ?string $under = null,
        public ?int $youngerThan = null,
    ) {}

    /** Whether it says how long ago its day is, and not what stands there. */
    public function isByAge(): bool
    {
        return $this->olderThan !== null || $this->youngerThan !== null;
    }

    public function needsACurrency(): bool
    {
        return $this->as === 'money' && $this->param === 'minor';
    }

    /** The one place a value is told missing by, or null where it is put together. */
    public function place(): ?string
    {
        return $this->from === self::PLACE ? $this->what : null;
    }

    /** @return list<string> every place of the row it is read from. That one of `any_of` is not there is an answer too, and nothing is missing. */
    public function places(): array
    {
        return match ($this->from) {
            self::PLACE, 'list_of' => [$this->what],
            // What stands behind the first is looked for in each of the things found there.
            'map_of' => [is_array($this->what) ? $this->what[0] : $this->what],
            'sum_of' => array_map(self::unsigned(...), array_values($this->what)),
            'first_of', 'join' => array_values($this->what),
            default => [],
        };
    }

    /** A place of a sum may be written with a `-` before it: its amount is taken off. */
    public static function unsigned(mixed $place): mixed
    {
        return is_string($place) && str_starts_with($place, '-') ? substr($place, 1) : $place;
    }

    /** Whether it can only be made of all its places together. */
    public function needsEveryPlace(): bool
    {
        return in_array($this->from, ['sum_of', 'join'], true);
    }

    public static function whyNot(Field $field, mixed $told): ?string
    {
        if (is_string($told)) {
            $told = [$told];
        }

        if (! is_array($told) || $told === []) {
            return 'not_a_place';
        }

        if ($told === ['source']) {
            return $field->type === 'currency' ? null : 'not_a_place';
        }

        if ($told === ['source_key']) {
            return in_array($field->type, ['key', 'text'], true) ? null : 'not_a_place';
        }

        if ($told === ['nth']) {
            return $field->type === 'key' ? null : 'not_a_place';
        }

        $named = array_filter($told, is_string(...), ARRAY_FILTER_USE_KEY);
        $words = array_values(array_diff_key($told, $named));
        $from = array_values(array_intersect(ManifestCheck::FROM, array_keys($named)));

        if (array_diff(array_keys($named), [...ManifestCheck::FROM, 'one_of', 'else', 'of', 'says', 'older_than', 'younger_than', 'places', 'under']) !== [] || count($from) > 1) {
            return 'unknown_word';
        }

        if ($from === []) {
            if (! Place::isOne($words[0] ?? null)) {
                return 'not_a_place';
            }

            array_shift($words);
        } elseif ($from[0] === 'is') {
            if (! is_scalar($named['is'])) {
                return 'not_a_place';
            }
        } elseif (in_array($from[0], ['first_of', 'any_of', 'sum_of', 'join'], true)) {
            $isTurned = false;

            if ($from[0] === 'sum_of' && is_array($named['sum_of'])) {
                $isTurned = array_map(self::unsigned(...), $named['sum_of']) !== $named['sum_of'];
                $named['sum_of'] = array_map(self::unsigned(...), $named['sum_of']);
            }

            if (! is_array($named[$from[0]]) || count($named[$from[0]]) < 1 || ! array_is_list($named[$from[0]]) || array_any($named[$from[0]], static fn (mixed $one): bool => ! Place::isOne($one))) {
                return 'not_a_place';
            }

            $several = array_filter($named[$from[0]], static fn (string $one): bool => Place::read($one)->findsSeveral());

            // Only a sum may be made of all things of a list, and one place alone needs no word for many, unless its amount is turned round.
            if ($several === [] ? count($named[$from[0]]) < 2 && ! $isTurned : $from[0] !== 'sum_of') {
                return 'not_a_place';
            }
        } elseif ($from[0] === 'list_of' ? ! Place::isOne($named['list_of']) : ! (Place::isOne($named['map_of']) || (is_array($named['map_of']) && count($named['map_of']) === 3 && array_all($named['map_of'], Place::isOne(...))))) {
            return 'not_a_place';
        }

        // The day something was told for says by itself whether the source still changes it.
        $age = $named['older_than'] ?? $named['younger_than'] ?? null;

        if ($age !== null) {
            return $field->type !== 'flag' || $from !== [] || isset($named['one_of']) || isset($named['older_than'], $named['younger_than']) || ! is_int($age) || $age < 1 || $age > 400
                || count($words) > 1 || ($words !== [] && (! is_string($words[0]) || preg_match('/^(?:day|moment)(?::[^{}]{1,40})?$/D', $words[0]) !== 1)) ? 'wrong_kind' : null;
        }

        if (isset($named['any_of']) && ($field->type !== 'flag' || $words !== [] || isset($named['one_of']))) {
            return 'wrong_kind';
        }

        if (isset($named['under']) && ($field->type !== 'key' || ! is_string($named['under']) || preg_match('/^[a-z][a-z0-9_]{0,30}$/D', $named['under']) !== 1)) {
            return 'wrong_kind';
        }

        $as = null;

        foreach ($words as $word) {
            if (! is_string($word) || preg_match(ManifestCheck::SHAPES, $word) !== 1) {
                return 'unknown_word';
            }

            $is = explode(':', $word, 2)[0];

            if (! in_array($is, ['minus', 'last'], true)) {
                if ($as !== null) {
                    return 'read_twice';
                }

                $as = $is;
            }
        }

        $may = ManifestCheck::READ_AS[$field->type];

        if (in_array($field->type, ['list', 'map'], true)) {
            return in_array($may[0], $from, true) && ($field->type === 'list' ? $as === null : in_array($as, [null, 'money', 'decimal'], true)) ? null : 'wrong_kind';
        }

        if (in_array($from[0] ?? null, ['list_of', 'map_of'], true) || (($from[0] ?? null) === 'sum_of' && ! in_array($may[0], ['money', 'decimal', 'integer'], true))) {
            return 'wrong_kind';
        }

        if ($field->type === 'person') {
            return $as === 'person' && ! isset($named['is']) ? null : 'person_as_told';
        }

        // Nothing about a person is kept as it was told, whichever field it is put into.
        if ($as !== null && ! in_array($as, $may, true)) {
            return 'wrong_kind';
        }

        if (isset($named['places']) && (! in_array('money:minor', $words, true) || ! is_array($named['places']) || $named['places'] === []
            || array_any($named['places'], static fn (mixed $places, int|string $currency): bool => preg_match('/^[A-Z]{3}$/D', (string) $currency) !== 1 || ! in_array($places, [0, 1, 2, 3, 4], true)))) {
            return 'wrong_kind';
        }

        if ($field->type === 'one_of') {
            $given = isset($named['one_of']) ? (array) $named['one_of'] : (isset($named['is']) ? [$named['is']] : []);

            if ($given === [] || array_diff(array_map(strval(...), array_values($given)), $field->words) !== [] || (isset($named['else']) && ! in_array($named['else'], $field->words, true))) {
                return 'not_our_word';
            }

            return null;
        }

        return isset($named['one_of']) && ! in_array($field->type, ['flag', 'text'], true) ? 'wrong_kind' : null;
    }

    public static function read(Field $field, mixed $told): self
    {
        $told = is_string($told) ? [$told] : $told;

        if (in_array($told, [['source'], ['source_key'], ['nth']], true)) {
            return new self($field, $told[0], null, $told[0] === 'source' ? 'currency' : 'text', null, null, null, null, false, 'currency');
        }

        $named = array_filter($told, is_string(...), ARRAY_FILTER_USE_KEY);
        $words = array_values(array_diff_key($told, $named));
        $from = array_values(array_intersect(ManifestCheck::FROM, array_keys($named)))[0] ?? self::PLACE;
        $what = $from === self::PLACE ? array_shift($words) : $named[$from];
        [$as, $param, $last, $isTurned] = [null, null, null, false];

        foreach ($words as $word) {
            [$is, $of] = [...explode(':', $word, 2), null];

            match ($is) {
                'minus' => $isTurned = true,
                'last' => $last = (int) $of,
                default => [$as, $param] = [$is, $of],
            };
        }

        return new self(
            $field, $from, $what, $as ?? match (true) {
                $field->type === 'map' => 'decimal',
                // Where somebody writes what he likes only the words that were agreed come in.
                $field->type === 'text' && isset($named['one_of']) => 'one_of',
                default => ManifestCheck::READ_AS[$field->type][0],
            }, $param,
            isset($named['one_of']) ? array_combine(array_map(static fn (int|string $theirs): string => self::plain($theirs), array_keys($named['one_of'])), array_map(static fn (mixed $ours): string => is_bool($ours) ? ($ours ? '1' : '0') : (string) $ours, array_values($named['one_of']))) : null,
            isset($named['else']) ? (string) $named['else'] : null, $last, $isTurned, (string) ($named['of'] ?? 'currency'), $named['older_than'] ?? null, $named['places'] ?? [], $named['under'] ?? null, $named['younger_than'] ?? null,
        );
    }

    /** A word of a provider as it is compared: small or capital, a flag or a number says the same. */
    public static function plain(mixed $theirs): string
    {
        return is_bool($theirs) ? ($theirs ? 'true' : 'false') : mb_strtolower(trim((string) $theirs));
    }
}
