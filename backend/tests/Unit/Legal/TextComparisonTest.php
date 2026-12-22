<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Monitoring\HtmlText;
use App\Domain\Legal\Monitoring\TextComparison;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What two official texts say differently, article by article and word by word. */
final class TextComparisonTest extends TestCase
{
    private const BEFORE = "Article 1\nThe rate is 5 per cent.\n\nArticle 2\nReturns are quarterly.\n\nArticle 3\nThis law applies in every emirate.";

    #[Test]
    public function only_what_differs_is_shown_and_it_is_named_by_its_article(): void
    {
        $after = "Article 1\nThe rate is 9 per cent.\n\nArticle 3\nThis law applies in every emirate.\n\nArticle 4\nRecords are kept for five years.";
        $found = TextComparison::between(self::BEFORE, $after);

        self::assertSame('articles', $found['unit']);
        self::assertSame([1, 1, 1, 1], [$found['changed'], $found['added'], $found['removed'], $found['same']]);
        self::assertSame(['changed', 'removed', 'added'], array_column($found['passages'], 'kind'));
        self::assertSame(['Article 1', 'Article 2', 'Article 4'], array_column($found['passages'], 'label'));

        $parts = $found['passages'][0]['parts'];
        self::assertContains(['do' => 'removed', 'words' => '5'], array_map(self::trimmed(...), $parts));
        self::assertContains(['do' => 'added', 'words' => '9'], array_map(self::trimmed(...), $parts));
    }

    #[Test]
    public function an_arabic_text_is_compared_by_its_articles_too(): void
    {
        $found = TextComparison::between(
            "المادة 1\nالنسبة 5 بالمئة.\n\nالمادة 2\nيُقدَّم الإقرار كل ثلاثة أشهر.",
            "المادة ١\nالنسبة ٩ بالمئة.\n\nالمادة 2\nيقدم الإقرار كل ثلاثة أشهر.",
        );

        self::assertSame('articles', $found['unit']);
        // Eastern digits and vowel marks are ways of writing the same words.
        self::assertSame([1, 0, 0, 1], [$found['changed'], $found['added'], $found['removed'], $found['same']]);
        self::assertStringContainsString('المادة', $found['passages'][0]['label']);
    }

    #[Test]
    public function a_copy_whose_words_were_not_kept_can_only_be_said_to_differ(): void
    {
        $found = TextComparison::between(null, self::BEFORE);

        self::assertSame('digests', $found['unit']);
        self::assertSame([], $found['passages']);
    }

    #[Test]
    public function the_menu_around_a_law_is_not_the_law(): void
    {
        $page = static fn (string $menu): string => '<html><head><title>x</title><script>var a=1</script></head><body>'
            .'<nav>'.$menu.'</nav><main><h1>Article 1</h1><p>The rate is 5 per cent.</p></main><footer>'.$menu.'</footer></body></html>';

        self::assertSame(HtmlText::of($page('Home')), HtmlText::of($page('Home, Contact, 14 visitors today')));
        self::assertStringContainsString('The rate is 5 per cent.', HtmlText::of($page('Home')));
        self::assertStringNotContainsString('var a', HtmlText::of($page('Home')));
    }

    /**
     * @param  array{do: string, words: string}  $part
     * @return array{do: string, words: string}
     */
    private static function trimmed(array $part): array
    {
        return ['do' => $part['do'], 'words' => trim($part['words'])];
    }
}
