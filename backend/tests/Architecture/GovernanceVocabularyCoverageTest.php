<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every value §18's register can send has a sentence in both languages.
 *
 * The existing `i18n.test.mjs` reads the literal keys a template asks for, so it catches
 * `t('invoices.creditNote')` with no such key. It cannot catch
 * `` t(`legal.governance.kind.${act.kind}`) ``, because the key does not exist until a row does —
 * and that is the form every vocabulary on this screen uses. The first render of the governance
 * register printed `incorporation`, `share_transfer` and `delegation_of_authority` on screen, in
 * Arabic, under headings that were otherwise perfectly translated.
 *
 * So this walks the other way: from the server's own vocabularies to the dictionaries, asserting
 * a string for every value either of them can produce. A kind added to `GovernanceActKind` and not
 * to the two dictionaries fails here rather than appearing as a machine key on an owner's screen.
 *
 * ## The one entry that is checked for what it says rather than that it exists
 *
 * `recorded` must not be «مسجَّل» in Arabic. That word means *registered with an authority*, which
 * is precisely the thing §18 separates a recorded act FROM — so the distinction would hold in
 * English and collapse in the default locale, with every other test still green. The hazard is not
 * theoretical: `lang/ar/legal.php` already uses «المُدخلات المسجَّلة» for locally recorded entries
 * and «تسجيل» for registering with an authority, so the two senses are fused in strings that have
 * shipped.
 */
final class GovernanceVocabularyCoverageTest extends TestCase
{
    /**
     * The vocabularies the register renders through a dynamic key, and where each one lives.
     *
     * @return iterable<string, array{string, list<string>}>
     */
    public static function vocabularies(): iterable
    {
        yield 'kinds' => ['kind', GovernanceActKind::all()];
        yield 'record states' => ['state', LegalGovernanceAct::RECORD_STATES];
        yield 'bodies' => ['body', GovernanceActKind::BODIES];
        yield 'requirements' => ['requirement', GovernanceActKind::REQUIREMENTS];
        yield 'entity statuses' => ['entityStatus', LegalEntity::STATUSES];
    }

    /**
     * @param  list<string>  $values
     */
    #[Test]
    #[DataProvider('vocabularies')]
    public function every_value_the_server_can_send_has_a_sentence_in_both_languages(
        string $group,
        array $values,
    ): void {
        self::assertNotSame([], $values, $group.' is empty, so this check passed over nothing');

        foreach (['en', 'ar'] as $locale) {
            $dictionary = $this->governance($locale);

            self::assertArrayHasKey($group, $dictionary, $locale.' has no '.$group.' dictionary at all');

            foreach ($values as $value) {
                self::assertArrayHasKey(
                    $value,
                    $dictionary[$group],
                    $locale.' prints the machine key "'.$value.'" where a sentence belongs',
                );

                self::assertNotSame(
                    '',
                    trim((string) $dictionary[$group][$value]),
                    $locale.'.'.$group.'.'.$value.' is blank',
                );
            }
        }
    }

    /**
     * The one translation this test reads rather than counts.
     *
     * A recorded act is this platform's record of a decision. «مسجَّل» is the word for registered
     * with an authority, and §18's whole separation is that the first does not imply the second.
     */
    #[Test]
    public function a_recorded_act_is_not_described_in_arabic_as_registered(): void
    {
        $recorded = (string) $this->governance('ar')['state']['recorded'];

        self::assertStringNotContainsString(
            'مسجَّل',
            $recorded,
            'the Arabic for a recorded act reads as registered with an authority, which collapses '
            .'§18 in the default locale while every other test stays green',
        );

        // And the proof's own phrase is where that word belongs.
        self::assertStringContainsString('مسجَّل', (string) $this->governance('ar')['registeredWithAuthority']);
    }

    /**
     * The governance block of one locale's dictionary.
     *
     * Read out of the real file by evaluating it as a module, so the test cannot drift from what
     * the application loads. The dictionaries are plain `export default` objects.
     *
     * @return array<string, mixed>
     */
    private function governance(string $locale): array
    {
        $path = base_path('resources/js/i18n/'.$locale.'.js');

        self::assertFileExists($path);

        $script = <<<JS
            import dictionary from '{$path}';
            process.stdout.write(JSON.stringify(dictionary.legal.governance));
        JS;

        $file = tempnam(sys_get_temp_dir(), 'i18n').'.mjs';
        file_put_contents($file, $script);

        $json = (string) shell_exec('node '.escapeshellarg($file).' 2>/dev/null');

        @unlink($file);

        self::assertNotSame('', $json, 'could not read '.$locale.'.js — is node available?');

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
