<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Documents\Correspondence\StatementSupport;
use PHPUnit\Framework\Attributes\Test;
use SplFileInfo;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Every refusal the documents and the letters can give is worded on both clients, in both languages.
 *
 * A writer answers with a key and the client words it. A key nobody worded is told as "this was not
 * saved", and the person who has to put it right is left to guess at what.
 */
final class DocumentRefusalWordsTest extends TestCase
{
    /** Keys that no client is ever answered with, each with the reason. */
    private const NEVER_TOLD = [
        'document:renewal' => 'the name of a duty',
        'retention:letter_open' => 'told to the nightly purge, which counts it',
        'not_recordable:verified' => 'neither client sends a date as already checked',
        'not_a_proposal:expiry_confidence' => 'neither client sends a certainty',
        'missing:reason' => 'the case page asks for the reason before it asks the server',
    ];

    #[Test]
    public function every_refusal_has_its_words_on_both_clients_in_both_languages(): void
    {
        $keys = $this->refusals();
        self::assertGreaterThan(60, count($keys));
        self::assertSame([], array_diff_key(self::NEVER_TOLD, array_flip($keys)), 'excused here and given nowhere');

        foreach ($this->dictionaries('legal.problem') as $where => $words) {
            $unsaid = array_filter(
                array_diff($keys, array_keys(self::NEVER_TOLD)),
                // By its own name, or by the family it belongs to: "stale:draft", and then "stale".
                static fn (string $key): bool => ! in_array($key, $words, true) && ! in_array(strstr($key, ':', true), $words, true),
            );
            self::assertSame([], array_values($unsaid), "{$where} has no words for these");
        }
    }

    #[Test]
    public function every_way_a_statement_can_lack_support_is_worded_too(): void
    {
        foreach ($this->dictionaries('legal.letter.reply.why') as $where => $words) {
            self::assertEqualsCanonicalizing(StatementSupport::REASONS, $words, $where);
        }
    }

    /** @return list<string> every key written in the code that refuses */
    private function refusals(): array
    {
        $files = Finder::create()->files()->name('*.php')->in(app_path('Domain/Legal/Documents'));
        $said = array_map(static fn (SplFileInfo $file): string => (string) file_get_contents($file->getPathname()), iterator_to_array($files, false));
        // Comments name keys as examples, and an example is given to nobody.
        $code = preg_replace('~/\*.*?\*/|//[^\n]*~s', '', implode("\n", $said));
        preg_match_all("/'([a-z_]+:[a-z_]+)'/", (string) $code, $found);

        return array_values(array_unique($found[1]));
    }

    /**
     * The keys under one place in each dictionary, by where the dictionary is.
     *
     * @return array<string, list<string>>
     */
    private function dictionaries(string $under): array
    {
        $file = tempnam(sys_get_temp_dir(), 'words').'.mjs';
        file_put_contents($file, sprintf(
            "for (const one of ['en', 'ar']) { const words = (await import(`%s/\${one}.js`)).default;"
            ." console.log(JSON.stringify(Object.keys('%s'.split('.').reduce((at, key) => at[key], words)))); }",
            resource_path('js/i18n'), $under,
        ));
        $read = array_filter(explode("\n", (string) shell_exec('node '.escapeshellarg($file).' 2>/dev/null')));
        @unlink($file);
        self::assertCount(2, $read, 'the dictionaries of the web could not be read: is node here?');

        // One file on the handset holds both, English first, and the same key is in each once.
        preg_match_all("/^  '".preg_quote($under, '/')."\\.([^']+)':/m", (string) file_get_contents(base_path('../mobile/lib/l10n/strings.dart')), $found);
        $times = array_count_values($found[1]);
        self::assertSame([], array_filter($times, static fn (int $count): bool => $count !== 2), 'worded in one language of the handset only');

        return [
            'en.js' => json_decode($read[0], true, flags: JSON_THROW_ON_ERROR),
            'ar.js' => json_decode($read[1], true, flags: JSON_THROW_ON_ERROR),
            'strings.dart' => array_map(strval(...), array_keys($times)),
        ];
    }
}
