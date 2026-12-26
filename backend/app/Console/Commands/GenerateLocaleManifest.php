<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Platform\LocaleLibrary;
use Illuminate\Console\Command;

/**
 * Writes the list of keys the clients ask for — V4-OPS.
 *
 * The owner can add a language from the dashboard, and the server has to know which keys that
 * language is expected to fill. That list exists already, in the English dictionary the web app
 * ships; this command reads it rather than asking anybody to maintain a copy.
 *
 * Two lists of one fact is how they come to disagree, and here the disagreement has a shape: a key
 * in the manifest and not in the client is a key the owner translates and nothing reads, and a key
 * in the client and not in the manifest is one the owner cannot translate at all and discovers as a
 * label that never changes.
 *
 * ## Why the English dictionary and not the Arabic one
 *
 * English is the fallback of last resort in `i18n/index.js`, so it is the one dictionary that is
 * complete by construction: a key missing from it renders as the key itself, which somebody would
 * have noticed. Arabic is the default language and may legitimately be missing a key that was added
 * in a hurry.
 *
 * Run with `--check` in CI: it then writes nothing and fails if the committed manifest is stale,
 * which is the same contract `premier:openapi --check` keeps.
 */
final class GenerateLocaleManifest extends Command
{
    protected $signature = 'premier:locale-manifest {--check : Fail if the committed manifest is out of date}';

    protected $description = 'Write the list of translation keys the clients ask for.';

    public function handle(): int
    {
        $source = resource_path('js/i18n/en.js');

        if (! is_file($source)) {
            $this->error('The English dictionary is missing: '.$source);

            return self::FAILURE;
        }

        $webKeys = [...$this->keysIn((string) file_get_contents($source)), ...$this->keysOfTheCenters()];

        /*
         * The handset's keys too, and the union of the two.
         *
         * The web dictionary and the handset's English table overlap by about half: each surface
         * has screens the other does not. A manifest covering only the web would leave the owner
         * unable to translate hundreds of handset strings, and they would meet that as
         * `unknown_key` with nothing to tell them which client the key belonged to.
         */
        $handsetKeys = [];
        $handset = base_path('../mobile/lib/l10n/strings.dart');

        if (is_file($handset)) {
            $handsetKeys = [...$this->dartKeysIn((string) file_get_contents($handset)), ...$this->keysOfTheCentersOnTheHandset()];
        } else {
            $this->warn('The handset dictionary was not found, so its keys are not in the manifest: '.$handset);
        }

        $keys = array_values(array_unique([...$webKeys, ...$handsetKeys]));
        sort($keys);

        if ($keys === []) {
            /*
             * A manifest of nothing would silently refuse every translation the owner writes, with
             * `unknown_key` on all of them — which reads as the owner's mistake rather than a build
             * problem. Better to fail here.
             */
            $this->error('No keys were found in the English dictionary. The parser or the file shape has changed.');

            return self::FAILURE;
        }

        $manifest = [
            'generated_by' => 'premier:locale-manifest',
            'sources' => ['resources/js/i18n/en.js', 'mobile/lib/l10n/strings.dart'],
            'count' => count($keys),

            // Per surface, so the owner's screen can say which client a key belongs to — a
            // translator working through a list needs to know whether they are looking at a
            // phone screen or a desktop one.
            'web_count' => count($webKeys),
            'handset_count' => count($handsetKeys),
            'keys' => $keys,
        ];

        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
        $path = resource_path('js/i18n/'.LocaleLibrary::KEY_MANIFEST);

        if ($this->option('check')) {
            $existing = is_file($path) ? (string) file_get_contents($path) : '';

            if ($existing !== $json) {
                $this->error('The committed locale manifest is out of date. Run `php artisan premier:locale-manifest`.');

                return self::FAILURE;
            }

            $this->info('The locale manifest is up to date ('.count($keys).' keys).');

            return self::SUCCESS;
        }

        file_put_contents($path, $json);

        $this->info('Wrote '.$path);
        $this->line(count($keys).' keys: '.count($webKeys).' from the web app, '
            .count($handsetKeys).' from the handset, '
            .count(array_intersect($webKeys, $handsetKeys)).' shared.');

        return self::SUCCESS;
    }

    /**
     * What each part of a center says, in a file of its own that `<center>/en.js` joins under the name of
     * the part.
     *
     * @return list<string>
     */
    private function keysOfTheCenters(): array
    {
        $keys = [];

        foreach (['strategy', 'workforce', 'enterprise'] as $center) {
            foreach (glob(resource_path("js/i18n/{$center}/*.en.js")) ?: [] as $file) {
                foreach ($this->keysIn((string) file_get_contents($file)) as $key) {
                    $keys[] = $center.'.'.basename($file, '.en.js').'.'.$key;
                }
            }
        }

        return $keys;
    }

    /**
     * Every dotted key in a dictionary.
     *
     * The dictionary is a nested object literal, so the keys are built by walking the braces and
     * keeping the path. Parsed rather than `require`d because this is a JS module and PHP cannot
     * execute it, and parsed with a tokeniser rather than one regular expression because a regular
     * expression cannot count nesting — which is the whole of the problem.
     *
     * It walks bytes and not characters. Everything it looks for is ASCII, and no byte of another
     * script is ever one of those, while asking for the n-th character counts from the beginning
     * every time: over a dictionary of a megabyte that is minutes and not a moment.
     *
     * @return list<string>
     */
    private function keysIn(string $source): array
    {
        $keys = [];
        $path = [];
        $length = strlen($source);
        $i = 0;
        $pendingKey = null;

        while ($i < $length) {
            $char = $source[$i];

            if ($char === "'" || $char === '"' || $char === '`') {
                $end = $this->endOfString($source, $i, $char, $length);

                /*
                 * A QUOTED key, which JS requires whenever the key is not a bare identifier: one
                 * starting with a digit (`'2fa_enabled'`) or holding a colon (`'missing:reference'`,
                 * which is how this codebase names the problem keys its engines return). Those are
                 * real keys and the owner must be able to translate them, so the string is checked
                 * for a following colon before it is skipped.
                 */
                $after = ltrim(substr($source, $end, 8));

                if (str_starts_with($after, ':')) {
                    $literal = substr($source, $i + 1, $end - $i - 2);
                    $colon = strpos($source, ':', $end);
                    $i = $colon === false ? $end : $colon + 1;

                    $next = ltrim(substr($source, $i, 8));

                    if (str_starts_with($next, '{')) {
                        $pendingKey = $literal;
                    } else {
                        $keys[] = implode('.', [...$path, $literal]);
                        $pendingKey = null;
                    }

                    continue;
                }

                // Otherwise it is a value: skipped whole, so a brace or a colon inside it does not
                // move the walker.
                $i = $end;

                continue;
            }

            // And comments, for the same reason.
            if ($char === '/' && substr($source, $i + 1, 1) === '/') {
                $newline = strpos($source, "\n", $i);
                $i = $newline === false ? $length : $newline + 1;

                continue;
            }

            if ($char === '/' && substr($source, $i + 1, 1) === '*') {
                $end = strpos($source, '*/', $i);
                $i = $end === false ? $length : $end + 2;

                continue;
            }

            if ($char === '{') {
                // The key before this brace names a group, so it joins the path.
                if ($pendingKey !== null) {
                    $path[] = $pendingKey;
                    $pendingKey = null;
                }

                $i++;

                continue;
            }

            if ($char === '}') {
                array_pop($path);
                $pendingKey = null;
                $i++;

                continue;
            }

            /*
             * `someKey:` — a bare identifier before a colon, or a bare NUMBER, which JS also allows
             * unquoted: `weekday: { 0: 'Sunday', ... }` is how the days are held here, and a parser
             * that skipped them would leave seven keys the owner could not translate while every
             * date on the screen stayed in English.
             */
            if (preg_match('/\G([A-Za-z_$][A-Za-z0-9_$]*|[0-9]+)\s*:/', $source, $m, 0, $i) === 1) {
                $pendingKey = $m[1];
                $i += strlen($m[0]);

                // Whatever follows: a brace means a group (handled above), anything else means a
                // leaf, and a leaf is a key.
                $next = ltrim(substr($source, $i, 8));

                if (! str_starts_with($next, '{')) {
                    $keys[] = implode('.', [...$path, $pendingKey]);
                    $pendingKey = null;
                }

                continue;
            }

            $i++;
        }

        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    /**
     * What each part of these centers says on the handset, in a file of its own that `words.dart`
     * beside it joins: a table named after the part for each language.
     *
     * @return list<string>
     */
    private function keysOfTheCentersOnTheHandset(): array
    {
        $keys = [];

        foreach (glob(base_path('../mobile/lib/l10n/{strategy,enterprise}/*.dart'), GLOB_BRACE) ?: [] as $file) {
            $source = (string) file_get_contents($file);
            $from = strpos($source, 'En = {');

            if ($from !== false) {
                preg_match_all('/^ {2}\'([^\']+)\':/m', substr($source, $from, (int) strpos($source, '};', $from) - $from), $found);
                $keys = [...$keys, ...$found[1]];
            }
        }

        return $keys;
    }

    /**
     * Every key in the handset's English table.
     *
     * A flat `const Map<String, String>` of quoted keys, which is a much simpler shape than the web
     * dictionary's nested object — so it is read with one pattern over the slice between the English
     * table and the Arabic one. The ENGLISH table, for the same reason as the web: it is the
     * fallback of last resort in `Strings.call`, so it is complete by construction.
     *
     * @return list<string>
     */
    private function dartKeysIn(string $source): array
    {
        $start = strpos($source, 'const Map<String, String> _en = {');

        if ($start === false) {
            return [];
        }

        $end = strpos($source, 'const Map<String, String> _ar = {', $start);
        $slice = substr($source, $start, $end === false ? null : $end - $start);

        preg_match_all("/^\s*'([^']+)'\s*:/mu", $slice, $matches);

        $keys = array_values(array_unique($matches[1] ?? []));
        sort($keys);

        return $keys;
    }

    /** Where a string literal ends, escapes respected. */
    private function endOfString(string $source, int $start, string $quote, int $length): int
    {
        $i = $start + 1;

        while ($i < $length) {
            $char = $source[$i];

            if ($char === '\\') {
                $i += 2;

                continue;
            }

            if ($char === $quote) {
                return $i + 1;
            }

            $i++;
        }

        return $length;
    }
}
