<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Access\AuditLogger;
use App\Models\Locale;
use App\Models\LocaleMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of languages and their messages — V4-OPS.
 *
 * ## The key list is the code's, and that is enforced here
 *
 * A message whose key no client knows is a row that will never be read: it costs the owner the
 * work of translating it and tells them nothing in return. So a key is accepted only if it is in
 * the manifest the clients publish — see {@see self::KEY_MANIFEST} — and a key that is not is
 * refused by name, so the owner learns they are translating something that no longer exists rather
 * than discovering it by a label that never changes.
 *
 * ## Coverage is counted, not estimated
 *
 * A language at 60% is useful and must not look finished. The count here is of keys actually
 * present against keys the clients ask for, which is the only count that answers "will a reader see
 * English on an Arabic screen" — a percentage of rows written would answer a different question.
 */
final class LocaleLibrary
{
    public const LANGUAGE_ADDED = 'locale.added';

    public const LANGUAGE_CHANGED = 'locale.changed';

    public const LANGUAGE_OFFERED = 'locale.offered';

    public const LANGUAGE_WITHDRAWN = 'locale.withdrawn';

    public const MESSAGES_WRITTEN = 'locale.messages_written';

    public const ACTIONS = [
        self::LANGUAGE_ADDED,
        self::LANGUAGE_CHANGED,
        self::LANGUAGE_OFFERED,
        self::LANGUAGE_WITHDRAWN,
        self::MESSAGES_WRITTEN,
    ];

    /**
     * Where the clients' key list lives.
     *
     * Generated from the web dictionary by `premier:locale-manifest`, committed, and read here.
     * Generated rather than hand-written for the reason every list in this codebase is: two lists of
     * one fact is how they come to disagree, and the disagreement surfaces as a key the owner cannot
     * translate or a translation nothing reads.
     */
    public const KEY_MANIFEST = 'locale-keys.json';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PlatformState $state,
    ) {}

    /**
     * Add a language.
     *
     * @return array{0: Locale|null, 1: list<string>}
     */
    public function add(
        string $code,
        string $name,
        string $nativeName,
        string $direction,
        User $by,
    ): array {
        $code = mb_strtolower(trim($code));
        $problems = [];

        if (preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/', $code) !== 1) {
            $problems[] = 'code_is_not_a_language_tag';
        }

        if (! in_array($direction, Locale::DIRECTIONS, true)) {
            $problems[] = 'unknown_direction';
        }

        foreach (['name' => $name, 'native_name' => $nativeName] as $field => $value) {
            if (trim($value) === '') {
                $problems[] = 'missing:'.$field;
            }
        }

        if (Locale::query()->where('code', $code)->exists()) {
            $problems[] = 'already_exists';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var Locale $locale */
        $locale = Locale::query()->create([
            'code' => $code,
            'name' => trim($name),
            'native_name' => trim($nativeName),
            'direction' => $direction,

            /*
             * Off. A language with no messages in it would otherwise appear in the menu the moment
             * it is created, and the first reader to pick it would get an entirely English screen
             * under its native name.
             */
            'is_enabled' => false,
            'is_built_in' => false,
            'added_by' => $by->id,
        ]);

        $this->audit->log(self::LANGUAGE_ADDED, $locale, [
            'code' => $code,
            'direction' => $direction,
        ], [], $by);

        $this->state->forget();

        return [$locale, []];
    }

    /**
     * Offer a language to readers, or withdraw it.
     *
     * @return array{0: Locale|null, 1: list<string>}
     */
    public function setOffered(Locale $locale, bool $offered, User $by): array
    {
        if ($locale->isBuiltIn() && ! $offered) {
            /*
             * `ar` and `en` are compiled into every client, so withdrawing one would leave the
             * server denying a language the screen is already rendering.
             */
            return [null, ['a_built_in_language_is_always_offered']];
        }

        if ($offered && ! $locale->isBuiltIn()) {
            $coverage = $this->coverageOf($locale);

            if ($coverage['translated'] === 0) {
                // A language with nothing in it is an entirely English screen under a native name.
                return [null, ['nothing_translated_yet']];
            }
        }

        $locale->is_enabled = $offered;
        $locale->save();

        $this->audit->log(
            $offered ? self::LANGUAGE_OFFERED : self::LANGUAGE_WITHDRAWN,
            $locale,
            ['code' => $locale->code],
            [],
            $by,
        );

        $this->state->forget();

        return [$locale, []];
    }

    /**
     * Write messages into a language.
     *
     * @param  array<string, string>  $messages
     * @return array{0: int, 1: list<string>}
     */
    public function write(Locale $locale, array $messages, User $by): array
    {
        if ($locale->isBuiltIn()) {
            /*
             * A built-in language's words come from the client bundle, and a row here would create
             * two sources for one string — with the server's copy silently winning on a surface
             * nobody tested. Correcting `ar` or `en` is a code change, which is also where the
             * review happens.
             */
            return [0, ['a_built_in_language_is_written_in_the_code']];
        }

        $known = $this->knownKeys();
        $problems = [];
        $clean = [];

        foreach ($messages as $key => $value) {
            $key = trim((string) $key);

            if (! isset($known[$key])) {
                /*
                 * Refused BY NAME. A message whose key no client knows is a row nothing will read:
                 * it costs the owner the work of translating it and tells them nothing back, and
                 * they would discover it as a label that never changes.
                 */
                $problems[] = 'unknown_key:'.$key;

                continue;
            }

            if (! is_string($value) || trim($value) === '') {
                // An empty translation renders as a blank label; a missing one falls back to text
                // that reads. So an empty value DELETES the row rather than storing nothing.
                $clean[$key] = null;

                continue;
            }

            $clean[$key] = trim($value);
        }

        if ($problems !== []) {
            return [0, $problems];
        }

        $written = DB::transaction(function () use ($locale, $clean, $by): int {
            $count = 0;

            foreach ($clean as $key => $value) {
                if ($value === null) {
                    LocaleMessage::query()
                        ->where('locale_id', $locale->id)
                        ->where('key', $key)
                        ->delete();

                    continue;
                }

                LocaleMessage::query()->updateOrCreate(
                    ['locale_id' => $locale->id, 'key' => $key],
                    ['value' => $value, 'written_by' => $by->id],
                );

                $count++;
            }

            return $count;
        });

        if ($written > 0 || $clean !== []) {
            $this->audit->log(self::MESSAGES_WRITTEN, $locale, [
                'code' => $locale->code,

                // How many, and which keys — never the words. A translation is text the owner wrote
                // for their own screens, and an audit trail is not where a dictionary belongs.
                'written' => $written,
                'removed' => count(array_filter($clean, static fn (?string $v): bool => $v === null)),
                'keys' => array_slice(array_keys($clean), 0, 50),
            ], [], $by);

            $this->state->forget();
        }

        return [$written, []];
    }

    /**
     * The bundle a client merges over its own dictionary.
     *
     * @return array<string, string>
     */
    public function bundleFor(Locale $locale): array
    {
        if ($locale->isBuiltIn()) {
            /*
             * Nothing. The client already has every word of a built-in language compiled in, and
             * sending them again would be sending the largest payload on the platform to say what
             * the client already knew.
             */
            return [];
        }

        /** @var array<string, string> $bundle */
        $bundle = LocaleMessage::query()
            ->where('locale_id', $locale->id)
            ->orderBy('key')
            ->pluck('value', 'key')
            ->all();

        return $bundle;
    }

    /**
     * How much of a language is actually written.
     *
     * Counted against the keys the CLIENTS ask for, not against the rows that exist: the question a
     * reader has is whether they will see English on an Arabic screen, and a percentage of rows
     * written would answer a different one.
     *
     * @return array{translated: int, expected: int, percent: int, missing_sample: list<string>}
     */
    public function coverageOf(Locale $locale): array
    {
        $known = $this->knownKeys();
        $expected = count($known);

        if ($locale->isBuiltIn()) {
            // Its coverage is whatever shipped, and the client is the only thing that can report on
            // it. Claiming 100% here would be claiming something this table cannot see.
            return ['translated' => $expected, 'expected' => $expected, 'percent' => 100, 'missing_sample' => []];
        }

        /** @var list<string> $have */
        $have = LocaleMessage::query()
            ->where('locale_id', $locale->id)
            ->pluck('key')
            ->all();

        $present = array_intersect_key($known, array_flip($have));
        $translated = count($present);
        $missing = array_keys(array_diff_key($known, $present));

        sort($missing);

        return [
            'translated' => $translated,
            'expected' => $expected,

            /*
             * Rounded DOWN. A language at 99.6% is not 100%, and a screen that says 100% while one
             * label is still English is a screen that has told the owner the work is finished.
             */
            'percent' => $expected === 0 ? 0 : (int) floor($translated / $expected * 100),

            // A sample, so the owner can start, without serving a 900-key list in every response.
            'missing_sample' => array_slice($missing, 0, 25),
        ];
    }

    /**
     * The keys the clients ask for.
     *
     * @return array<string, true>
     */
    private function knownKeys(): array
    {
        /** @var array<string, true>|null $cached */
        static $cached = null;

        if ($cached !== null) {
            return $cached;
        }

        $path = resource_path('js/i18n/'.self::KEY_MANIFEST);

        if (! is_file($path)) {
            return $cached = [];
        }

        $raw = json_decode((string) file_get_contents($path), true);

        if (! is_array($raw)) {
            return $cached = [];
        }

        $keys = [];

        foreach ($raw['keys'] ?? [] as $key) {
            if (is_string($key) && $key !== '') {
                $keys[$key] = true;
            }
        }

        return $cached = $keys;
    }
}
