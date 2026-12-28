<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Reading\Exact;
use App\Domain\Fabric\Datasets\Datasets;

/**
 * The steps in which a connector is written, and which words of a manifest each of them holds.
 *
 * Every word of the contract (`docs/v7/data/MANIFEST.md`) stands in {@see self::WORDS} with how it is written here: in
 * a field of its own, as text among the further words of its step, or not at all, because it names a part of the
 * program. What is left to a file is told as such and never quietly dropped.
 */
final class Steps
{
    public const SYSTEM = 'system';

    public const HOST = 'host';

    public const SIGN_IN = 'sign_in';

    public const ACCOUNT = 'account';

    public const QUESTIONS = 'questions';

    public const PAGES = 'pages';

    public const FIELDS = 'fields';

    public const CHANGES = 'changes';

    public const RHYTHM = 'rhythm';

    public const MESSAGES = 'messages';

    /** What each step holds: words of the manifest itself, and words of each dataset. */
    public const ALL = [
        self::SYSTEM => ['own' => ['names', 'area', 'about', 'api', 'gaps', 'costs'], 'of_a_dataset' => []],
        self::HOST => ['own' => ['settings', 'hosts'], 'of_a_dataset' => []],
        self::SIGN_IN => ['own' => ['auth'], 'of_a_dataset' => []],
        self::ACCOUNT => ['own' => ['probe', 'sources'], 'of_a_dataset' => []],
        self::QUESTIONS => ['own' => [], 'of_a_dataset' => ['ask', 'rows', 'must', 'rows_may_miss', 'one_row', 'zone', 'one', 'then', 'beside', 'parts', 'keep_if', 'gaps', 'says']],
        self::PAGES => ['own' => [], 'of_a_dataset' => ['pages']],
        self::FIELDS => ['own' => [], 'of_a_dataset' => ['map', 'with']],
        self::CHANGES => ['own' => [], 'of_a_dataset' => ['by', 'whole', 'keeps', 'days']],
        self::RHYTHM => ['own' => ['limits', 'errors'], 'of_a_dataset' => ['every_minutes', 'costs']],
        self::MESSAGES => ['own' => ['messages'], 'of_a_dataset' => []],
    ];

    /** It has a field of its own in the form. */
    public const FIELD = 'field';

    /** It is written as text among the further words of its step. */
    public const TEXT = 'text';

    /** It names a part of the program or a rule of the platform, so only a manifest that comes with it can have it. */
    public const FILE = 'file';

    /** Given by the desk and typed by nobody. */
    public const GIVEN = 'given';

    /** @var array<string, array<string, string>> by where a word stands, in the words of the contract */
    public const WORDS = [
        '' => [
            'key' => self::GIVEN, 'version' => self::GIVEN, 'names' => self::FIELD, 'area' => self::FIELD, 'api' => self::FIELD, 'settings' => self::FIELD, 'hosts' => self::FIELD, 'auth' => self::FIELD, 'probe' => self::FIELD,
            'sources' => self::FIELD, 'limits' => self::FIELD, 'errors' => self::TEXT, 'datasets' => self::FIELD, 'messages' => self::TEXT, 'gaps' => self::TEXT, 'costs' => self::TEXT, 'about' => self::TEXT, 'retired' => self::FILE,
        ],
        'auth' => [
            'kind' => self::FIELD, 'name' => self::FIELD, 'before' => self::FIELD, 'secrets' => self::FIELD, 'reads' => self::FIELD, 'refuses' => self::TEXT, 'granted' => self::TEXT, 'ends' => self::TEXT, 'how' => self::TEXT, 'ask' => self::TEXT,
            'gives' => self::TEXT, 'also' => self::TEXT, 'consent' => self::TEXT, 'by' => self::TEXT, 'with' => self::TEXT, 'assertion' => self::TEXT, 'wide' => self::TEXT, 'as' => self::TEXT, 'rotates' => self::TEXT,
        ],
        'auth.consent' => ['address' => self::TEXT, 'client' => self::TEXT, 'client_as' => self::TEXT, 'words' => self::TEXT, 'between' => self::TEXT, 'harmless' => self::TEXT, 'ask' => self::TEXT, 'gives' => self::TEXT],
        'exchange' => ['host' => self::TEXT, 'path' => self::TEXT, 'method' => self::TEXT, 'body' => self::TEXT, 'body_as' => self::TEXT, 'query' => self::TEXT, 'basic' => self::TEXT, 'headers' => self::TEXT],
        'sources' => ['kind' => self::FIELD, 'is_one_everywhere' => self::TEXT, 'one' => self::FIELD, 'list' => self::TEXT],
        'limits' => ['every_ms' => self::FIELD, 'left' => self::TEXT, 'again_after' => self::FIELD, 'a_day' => self::FIELD],
        'dataset' => [
            'ask' => self::FIELD, 'pages' => self::FIELD, 'rows' => self::FIELD, 'rows_may_miss' => self::TEXT, 'one_row' => self::FIELD, 'must' => self::FIELD, 'by' => self::FIELD, 'days' => self::FIELD, 'every_minutes' => self::FIELD, 'whole' => self::FIELD,
            'zone' => self::TEXT, 'map' => self::FIELD, 'keep_if' => self::TEXT, 'with' => self::TEXT, 'then' => self::TEXT, 'one' => self::TEXT, 'shape' => self::FILE, 'report' => self::FILE, 'made' => self::FILE, 'gaps' => self::TEXT, 'says' => self::TEXT, 'beside' => self::TEXT, 'parts' => self::TEXT, 'keeps' => self::TEXT, 'costs' => self::TEXT,
        ],
        'made' => ['asks' => self::FILE, 'waits' => self::FILE, 'lies_at' => self::FILE, 'ask' => self::FILE, 'number' => self::FILE, 'state' => self::FILE, 'ready' => self::FILE, 'works' => self::FILE, 'failed' => self::FILE, 'again_after' => self::FILE, 'most_minutes' => self::FILE, 'address' => self::FILE, 'alone_in' => self::FILE, 'may_be_none' => self::FILE, 'storage' => self::FILE, 'family' => self::FILE, 'packed' => self::FILE, 'as' => self::FILE, 'columns' => self::FILE, 'day' => self::FILE, 'below' => self::FILE, 'most_packed' => self::FILE, 'most_bytes' => self::FILE, 'most_times' => self::FILE],
        'with' => ['rows' => self::TEXT, 'map' => self::TEXT, 'keep_if' => self::TEXT, 'each' => self::TEXT],
        'by.numbers' => ['kind' => self::FIELD, 'at_once' => self::TEXT, 'carriers' => self::TEXT, 'like' => self::TEXT, 'proves' => self::TEXT, 'after_its_end' => self::TEXT, 'together' => self::TEXT],
        'parts' => ['by' => self::TEXT, 'days' => self::TEXT, 'ask' => self::TEXT, 'pages' => self::TEXT, 'rows' => self::TEXT, 'rows_may_miss' => self::TEXT, 'one_row' => self::TEXT, 'must' => self::TEXT, 'map' => self::TEXT, 'keep_if' => self::TEXT, 'with' => self::TEXT, 'shape' => self::FILE],
        'ask.table' => ['separator' => self::TEXT, 'encoding' => self::TEXT, 'skip' => self::TEXT, 'decimal' => self::TEXT, 'thousands' => self::TEXT],
        'ask' => [
            'method' => self::FIELD, 'path' => self::FIELD, 'query' => self::FIELD, 'size' => self::FIELD, 'reading' => self::FIELD, 'body' => self::FIELD, 'host' => self::TEXT, 'headers' => self::TEXT, 'body_as' => self::TEXT, 'content' => self::TEXT, 'answer' => self::TEXT,
            'table' => self::TEXT, 'told_as' => self::TEXT, 'nothing' => self::TEXT, 'packed' => self::TEXT, 'ceiling' => self::TEXT, 'format' => self::FILE, 'bare' => self::FILE,
        ],
        'pages' => ['kind' => self::FIELD, 'param' => self::FIELD, 'from' => self::FIELD, 'of' => self::FIELD, 'of_is' => self::FIELD, 'next' => self::FIELD, 'more' => self::FIELD, 'words' => self::FIELD, 'size' => self::FIELD, 'sorted_by' => self::FIELD],
        'messages' => ['signed' => self::TEXT, 'once' => self::TEXT, 'kind' => self::TEXT, 'means' => self::TEXT, 'source' => self::TEXT, 'takes' => self::TEXT, 'how' => self::TEXT, 'secrets' => self::TEXT],
        'messages.signed' => ['kind' => self::TEXT, 'header' => self::TEXT, 'before' => self::TEXT, 'parts' => self::TEXT, 'over' => self::TEXT, 'as' => self::TEXT, 'moment' => self::TEXT, 'within_minutes' => self::TEXT],
    ];

    /** A rule for what may be typed or how a number looks: letters, digits and lists of them, each with how often. Nothing in it can be tried in two ways. */
    private const A_PLAIN_PATTERN = '~^/\^(?:[A-Za-z0-9_-]|\\\\[.-]|\[[A-Za-z0-9_.\\\\-]{1,40}\](?:\{\d{1,3}(?:,\d{1,3})?\})?)+\$/D?$~D';

    private const MOST_BYTES = 400_000;

    private const DEEPEST = 24;

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::ALL);
    }

    /** What one step holds of a manifest, as it is shown and sent back. @param array<string, mixed> $told @return array<string, mixed> */
    public static function part(array $told, string $step): array
    {
        $holds = self::ALL[$step];
        $part = array_intersect_key($told, array_flip($holds['own']));

        if ($holds['of_a_dataset'] !== []) {
            $part['datasets'] = array_map(static fn (mixed $one): array => array_intersect_key((array) $one, array_flip($holds['of_a_dataset'])), (array) ($told['datasets'] ?? []));
        }

        return $part;
    }

    /**
     * The manifest with this step as it is now. A word that belongs to another step is refused and not passed over. The
     * step of the questions says which datasets there are; the others speak only of those.
     *
     * @param  array<string, mixed>  $told
     * @param  array<array-key, mixed>  $part
     * @return array<string, mixed>
     *
     * @throws NotBuilt
     */
    public static function put(array $told, string $step, array $part): array
    {
        $holds = self::ALL[$step] ?? throw NotBuilt::because('no_such_step');
        $datasets = $part['datasets'] ?? null;
        $own = array_diff_key($part, ['datasets' => 1]);

        foreach (array_keys(array_diff_key($own, array_flip($holds['own']))) as $word) {
            throw NotBuilt::because('word_of_another_step:'.self::shown($word));
        }

        foreach ($holds['own'] as $word) {
            unset($told[$word]);
            ($own[$word] ?? null) === null || $told[$word] = $own[$word];
        }

        if ($holds['of_a_dataset'] !== []) {
            $told['datasets'] = self::datasets((array) ($told['datasets'] ?? []), is_array($datasets) ? $datasets : [], $holds['of_a_dataset'], isWhichThereAre: $step === self::QUESTIONS);
        } elseif ($datasets !== null) {
            throw NotBuilt::because('word_of_another_step:datasets');
        }

        self::hold($told);

        // What cannot be read as this step is not kept: nobody could open the page again on which it is mended.
        try {
            ManifestCheck::problems(['key' => 'own1_step', 'version' => 1] + $told);
        } catch (\TypeError|\ErrorException) {
            throw NotBuilt::because("not_read_as:{$step}");
        }

        return $told;
    }

    /**
     * @param  array<string, mixed>  $now
     * @param  array<array-key, mixed>  $given
     * @param  list<string>  $words
     * @return array<string, array<string, mixed>>
     */
    private static function datasets(array $now, array $given, array $words, bool $isWhichThereAre): array
    {
        $all = $isWhichThereAre ? array_intersect_key($now, $given) : $now;

        foreach ($given as $dataset => $one) {
            if (! isset(Datasets::all()[$dataset]) || ! is_array($one)) {
                throw NotBuilt::because('no_such_dataset:'.self::shown($dataset));
            }

            if (! $isWhichThereAre && ! isset($all[$dataset])) {
                throw NotBuilt::because('not_asked_about:'.self::shown($dataset));
            }

            foreach (array_keys(array_diff_key($one, array_flip($words))) as $word) {
                throw NotBuilt::because((self::WORDS['dataset'][$word] ?? null) === self::FILE ? "left_to_a_file:{$word}" : 'word_of_another_step:'.self::shown($word));
            }

            $all[$dataset] = array_filter($one, static fn (mixed $value): bool => $value !== null) + array_diff_key((array) ($all[$dataset] ?? []), array_flip($words));
        }

        return $all;
    }

    /**
     * What holds whoever writes: how large it may be, that no key stands in it, that a rule for what is typed is a
     * plain one, and that it names no part of the program.
     *
     * @param  array<string, mixed>  $told
     *
     * @throws NotBuilt
     */
    public static function hold(array $told): void
    {
        $text = json_encode($told, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE, self::DEEPEST);

        if ($text === false || strlen($text) > self::MOST_BYTES) {
            throw NotBuilt::because('too_much');
        }

        $key = LooksLikeAKey::in($told) ?? LooksLikeAKey::inQuestions($told);
        $key === null || throw NotBuilt::because("key_written_down:{$key}");

        foreach (array_filter((array) ($told['settings'] ?? []), is_array(...)) as $nth => $setting) {
            isset($setting['pattern']) && ! self::isPlain($setting['pattern']) && throw NotBuilt::because("pattern_not_plain:settings.{$nth}");
        }

        foreach ((array) ($told['datasets'] ?? []) as $dataset => $one) {
            $like = is_array($one) ? ($one['by']['like'] ?? null) : null;
            $like !== null && ! self::isPlain($like) && throw NotBuilt::because("pattern_not_plain:datasets.{$dataset}.by");
            $file = self::ofAFile((array) $one);
            $file === null || throw NotBuilt::because("left_to_a_file:{$file}");
        }
    }

    public static function isPlain(mixed $pattern): bool
    {
        return is_string($pattern) && strlen($pattern) <= 200 && preg_match(self::A_PLAIN_PATTERN, $pattern) === 1 && @preg_match($pattern, '') !== false;
    }

    /** The first word that names a part of the program, wherever it stands. @param array<array-key, mixed> $one */
    private static function ofAFile(array $one): ?string
    {
        foreach (['shape', 'report', 'made'] as $word) {
            if (isset($one[$word])) {
                return $word;
            }
        }

        $asks = [$one['ask'] ?? [], $one['one'] ?? [], ...array_values((array) ($one['then'] ?? [])), ...array_values((array) ($one['beside'] ?? [])), ...array_map(static fn (mixed $part): mixed => is_array($part) ? ($part['ask'] ?? []) : [], array_values((array) ($one['parts'] ?? [])))];

        foreach (array_filter($asks, is_array(...)) as $ask) {
            foreach (['format', 'bare'] as $word) {
                if (isset($ask[$word])) {
                    return $word;
                }
            }
        }

        foreach (array_filter((array) ($one['parts'] ?? []), is_array(...)) as $part) {
            if (isset($part['shape'])) {
                return 'shape';
            }
        }

        return null;
    }

    /**
     * What the contract finds against it, each fault with the step it stands in.
     *
     * @param  array<string, mixed>  $told
     * @return list<array{at: string, why: string, step: ?string}>
     */
    public static function problems(array $told): array
    {
        try {
            return array_map(static fn (array $one): array => $one + ['step' => self::of($one['at'])], ManifestCheck::problems($told));
        } catch (\TypeError|\ErrorException) {
            return [['at' => self::SYSTEM, 'why' => 'not_read_as', 'step' => null]];
        }
    }

    /** In which step a place is written. The name and the version are given and belong to none. */
    public static function of(string $at): ?string
    {
        [$first, , $third] = [...explode('.', $at), null, null, null];
        $steps = $first === 'datasets' && $third !== null
            ? array_filter(self::ALL, static fn (array $one): bool => in_array($third, $one['of_a_dataset'], true))
            : ($first === 'datasets' ? [self::QUESTIONS => 1] : array_filter(self::ALL, static fn (array $one): bool => in_array($first, $one['own'], true)));

        return array_key_first($steps);
    }

    /**
     * Text a person typed for a step, read as it stands: an amount in an invented answer keeps its places.
     *
     * @throws NotBuilt
     */
    public static function json(string $text): mixed
    {
        try {
            return Exact::json($text);
        } catch (\JsonException) {
            throw NotBuilt::because('not_json');
        }
    }

    /** What somebody sent as a word is told back only as far as it can be one. */
    private static function shown(int|string $word): string
    {
        return preg_match('/^[a-z0-9_.]{1,40}$/D', (string) $word) === 1 ? (string) $word : 'other';
    }

    /** What a proof of one dataset is about: this dataset in these very words. @param array<string, mixed> $told */
    public static function digestOf(array $told, string $dataset): string
    {
        return hash('sha256', (string) json_encode([$told['datasets'][$dataset] ?? null, $told['settings'] ?? null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
