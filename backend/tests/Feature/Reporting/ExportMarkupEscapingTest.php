<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\ReportWriter;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The two strings in a PDF that come from a person rather than from the application.
 *
 * A report's title can be one a reader typed for an ad-hoc view, and the companies line is
 * built from `Company::displayName()`, which returns `display_name_override` — a column an
 * administrator sets through a settings form and that is validated only as a string of at
 * most 120 characters. Everything else in the document is the application's own words.
 *
 * Both were once interpolated into the document raw while the notes beside them, the column
 * headers and every cell went through `e()`. Chromium then parsed whatever was in those two
 * fields as part of the HTML, from a `file://` document, which can reach sibling `file://`
 * resources — so a settings field reached a rendering engine's parser with nothing in
 * between, and the audit recovered a marker from a local file out of an exported PDF.
 *
 * The escaping is there now, and has been since that was found. What was missing is this:
 * nothing failed if somebody took it out again. Both `e()` calls are one word each, in a
 * heredoc beside a dozen interpolations that need no escaping because the application wrote
 * them, and that is exactly the shape of edit that gets undone by accident.
 *
 * The document builder is a pure function of its inputs, so this asserts on the markup
 * rather than on a rendered file: it then runs on every machine, including a CI runner with
 * no browser installed, which is where a silently skipped security test is worth nothing.
 */
final class ExportMarkupEscapingTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $meta
     * @param  list<string>  $headers
     */
    private function document(string $title, array $meta, array $headers = ['Customer']): string
    {
        $method = new ReflectionMethod(ReportWriter::class, 'pdfHead');

        return (string) $method->invoke(app(ReportWriter::class), $title, $headers, $meta);
    }

    #[Test]
    public function a_company_name_carrying_markup_is_text_in_the_document_and_not_markup(): void
    {
        // The audit's own chain: an administrator sets this on the company, it is joined into
        // the companies line, and the line is printed under the title of every export.
        $html = $this->document('Invoice register', [
            'companies' => 'First Company<iframe src="file:///etc/passwd">',
            'period' => '2026-06-01 to 2026-06-30',
            'currency' => 'KWD',
        ]);

        self::assertStringNotContainsString('<iframe', $html);
        self::assertStringContainsString('&lt;iframe', $html);

        // And the harmless part of the name still reads as the name.
        self::assertStringContainsString('First Company', $html);
    }

    #[Test]
    public function a_title_carrying_markup_is_text_in_both_places_it_appears(): void
    {
        // The title is printed twice — once in <title>, once in <h1> — and an escape applied
        // to one of the two would read as fixed while leaving the document injectable.
        $html = $this->document('<img src=x onerror="fetch(\'file:///etc/hosts\')">Sales', [
            'companies' => 'First Company',
        ]);

        self::assertStringNotContainsString('<img src=x', $html);
        self::assertSame(2, substr_count($html, '&lt;img src=x'), 'Both the tab title and the heading.');

        // `onerror=` survives as literal text, and that is correct: `e()` escapes the angle
        // brackets and the quotes, not the equals sign, so the words are inert prose in a
        // <title> and an <h1>. What must not survive is the quote that would close an
        // attribute and the bracket that would open a tag.
        self::assertStringNotContainsString('onerror="fetch', $html);
        self::assertStringContainsString('onerror=&quot;fetch(&#039;file:///etc/hosts&#039;)&quot;', $html);
    }

    #[Test]
    public function a_note_a_header_and_a_quote_in_any_of_them_are_escaped_too(): void
    {
        $html = $this->document('Register', [
            'companies' => 'Acme "Holdings" & Sons',
            'notes' => ['Methodology <b>matters</b>', 'Tax presentation: Excluding tax'],
        ], ['Customer <script>', "O'Brien & Co"]);

        self::assertStringNotContainsString('<b>matters</b>', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&amp;', $html);
        self::assertStringContainsString('&quot;Holdings&quot;', $html);

        // The application's own markup is still markup: this is an escaping test, not a test
        // that the document is inert.
        self::assertStringContainsString('<div class="subtitle">', $html);
        self::assertStringContainsString('<p class="note">', $html);
    }

    #[Test]
    public function the_renderer_is_given_no_way_out_to_the_network(): void
    {
        // SEC-03's half of the chain. Escaping stops the markup; these stop what markup that
        // got through could reach. Read from the source rather than from a launched browser,
        // because the flags are the claim and a test that needs Chromium cannot check them
        // on a machine that has none.
        $source = (string) file_get_contents(app_path('Domain/Reporting/ReportWriter.php'));

        self::assertStringContainsString("'--host-resolver-rules=MAP * ~NOTFOUND'", $source);
        self::assertStringContainsString("'--block-new-web-contents'", $source);
        self::assertStringContainsString("'--disable-background-networking'", $source);

        // And --no-sandbox is a fallback for a machine that cannot sandbox, never the default.
        self::assertStringContainsString("...(\$sandboxed ? [] : ['--no-sandbox'])", $source);
    }
}
