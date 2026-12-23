<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The pages a link opens for somebody with no session here. The word in such a link lets in whoever
 * holds it, so what is held to is that the page passes nothing on: to a cache, to a cookie, to the
 * next page or to anybody else's script.
 */
final class OutsidePageTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{string, bool}> its address, and whether papers are drawn on it */
    public static function pages(): iterable
    {
        yield 'an invitation' => ['/invitation', false];
        yield 'a room of papers' => ['/room', true];
        yield 'being let back in' => ['/recover', false];
        yield 'stopping that' => ['/recover/stop', false];
    }

    #[Test]
    #[DataProvider('pages')]
    public function a_page_opened_by_a_link_passes_nothing_on(string $page, bool $papers): void
    {
        $this->withoutVite();
        $shown = $this->get($page.'?key=a-word-somebody-put-in-the-address')->assertOk()->assertDontSee('a-word-somebody-put-in-the-address');

        self::assertSame([], $shown->headers->getCookies());
        self::assertStringContainsString('no-store', (string) $shown->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $shown->headers->get('Referrer-Policy'));
        self::assertStringContainsString('<meta name="referrer" content="no-referrer">', (string) $shown->getContent());

        $policy = explode('; ', (string) $shown->headers->get('Content-Security-Policy'));

        foreach (["default-src 'self'", "script-src 'self'", "connect-src 'self'", "frame-ancestors 'none'", $papers ? "object-src 'self' blob:" : "object-src 'none'"] as $held) {
            self::assertContains($held, $policy);
        }
    }

    /** Nothing else is known of whoever opens it, so it speaks the language their browser asks for. */
    #[Test]
    public function it_speaks_the_language_the_browser_asks_for(): void
    {
        $this->withoutVite();

        foreach (['ar-KW,ar;q=0.9' => ['ar', 'rtl'], 'en-GB,en;q=0.9' => ['en', 'ltr'], 'fr-FR' => ['en', 'ltr']] as $asked => [$language, $direction]) {
            $this->get('/room', ['Accept-Language' => $asked])->assertOk()->assertSee('<html lang="'.$language.'" dir="'.$direction.'">', escape: false);
        }
    }
}
