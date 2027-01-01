<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Domain\Support\Figures;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A date after an Arabic word is drawn back to front unless it is fenced off from it. */
final class FiguresInASentenceTest extends TestCase
{
    #[Test]
    public function each_figure_is_fenced_off_once_and_the_words_are_left_alone(): void
    {
        $fenced = static fn (string $figure): string => "\u{2066}".$figure."\u{2069}";

        self::assertSame(
            'من '.$fenced('2026-11-01').' إلى '.$fenced('2026-11-30'),
            Figures::inSentence('من 2026-11-01 إلى 2026-11-30'),
        );
        self::assertSame(
            'الصافي '.$fenced('-1,250.500 KWD').'، أي '.$fenced('12.5%').'.',
            Figures::inSentence('الصافي -1,250.500 KWD، أي 12.5%.'),
        );

        // A mark of letters and digits is one word, or its number is drawn before its letters.
        self::assertSame('الدفتر: '.$fenced('BNK1').'؛ السجل: '.$fenced('BNK/2026-11/P0044').'، '.$fenced('3 KWD'), Figures::inSentence('الدفتر: BNK1؛ السجل: BNK/2026-11/P0044، 3 KWD'));

        // What is fenced already is not fenced again, and what has no figure is what it was.
        $once = 'الصافي '.Figures::inline('39.000 KWD').' في '.$fenced('2026');
        self::assertSame($once, Figures::inSentence('الصافي '.Figures::inline('39.000 KWD').' في 2026'));
        self::assertSame($once, Figures::inSentence($once));
        self::assertSame('لا شيء هنا', Figures::inSentence('لا شيء هنا'));
    }
}
