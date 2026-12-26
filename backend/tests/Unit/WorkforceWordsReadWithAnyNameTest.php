<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Many companies are called "شركة …", and an office may be called "مكتب …". A word of the same kind right before the
 * name would then stand there twice, so no sentence of the workforce center puts one before a name.
 */
final class WorkforceWordsReadWithAnyNameTest extends TestCase
{
    #[Test]
    public function no_sentence_puts_the_word_company_before_the_name_of_a_company(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [...(glob($root.'/lang/ar/workforce*.php') ?: []), ...(glob($root.'/resources/js/i18n/workforce/*.ar.js') ?: []), ...(glob($root.'/../mobile/lib/l10n/workforce/*.dart') ?: [])];
        self::assertGreaterThan(20, count($files));

        foreach ($files as $file) {
            preg_match_all('/(?:شركة|لشركة|الشركة) ?(?:«|")?(?:\{\w+\}|:[a-z_]+)[^\'\n]{0,30}/u', (string) file_get_contents($file), $found);
            self::assertSame([], $found[0], basename($file));
        }
    }
}
