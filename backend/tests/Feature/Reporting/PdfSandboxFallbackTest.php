<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\ReportWriter;
use Generator;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCase;

/**
 * What happens when the headless browser cannot open a sandbox.
 *
 * The renderer tries the sandbox first and keeps `--no-sandbox` as the fallback, so that a
 * machine which can sandbox is never quietly downgraded. The fallback only works if the
 * renderer recognises a refusal, and a refusal arrives in two shapes that look nothing alike
 * from PHP:
 *
 * - As root, Chromium declines before it forks and exits 1. Symfony returns an unsuccessful
 *   process, `isSuccessful()` is false, and the loop moves on to the next attempt. This is
 *   the shape the container these tests usually run in produces, which is why the defect
 *   below was invisible here.
 * - As an ordinary user on a kernel that forbids unprivileged user namespaces -- Ubuntu
 *   24.04's default, so every current GitHub Actions runner -- the zygote gets further,
 *   aborts, and the kernel signals the process. Symfony throws ProcessSignaledException out
 *   of `run()`. The loop never reached its own failure branch, so the fallback never ran, the
 *   answer was never remembered, and `ReportRunner` saw an exception it does not catch: the
 *   four Arabic PDF assertions failed on CI with a 500 while passing locally.
 *
 * A real browser cannot be made to pick one shape over the other on demand, and a test that
 * depends on the host's kernel settings proves nothing on the host that has the other setting.
 * So these drive the renderer through a stand-in binary that answers `--version` -- which is
 * what `ReportWriter::runnable()` probes with -- and then dies the chosen way. The arguments
 * it inspects are the real ones: it looks for `--no-sandbox` in the command line the renderer
 * actually built, and writes its output to the `--print-to-pdf=` path the renderer actually
 * chose.
 */
final class PdfSandboxFallbackTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/premier-pdf-sandbox-'.bin2hex(random_bytes(6));
        mkdir($this->dir, 0o700, true);

        $this->forgetBrowserState();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->dir);

        $this->forgetBrowserState();

        parent::tearDown();
    }

    #[Test]
    public function a_browser_killed_by_a_signal_falls_back_to_an_unsandboxed_render(): void
    {
        config(['premier.exports.chromium_binary' => $this->fakeBrowser(abortWhenSandboxed: true)]);

        $path = $this->dir.'/report.pdf';

        $result = (new ReportWriter)->write('pdf', $path, 'Title', ['A', 'B'], $this->oneRow(), []);

        self::assertSame($path, $result['path']);
        self::assertFileExists($path);
        self::assertSame(1, $result['rows']);
        self::assertStringStartsWith('%PDF-', (string) file_get_contents($path));
    }

    #[Test]
    public function a_machine_that_cannot_sandbox_is_remembered_rather_than_retried(): void
    {
        config(['premier.exports.chromium_binary' => $this->fakeBrowser(abortWhenSandboxed: true)]);

        self::assertNull($this->sandboxUsable(), 'The renderer should start with no opinion.');

        (new ReportWriter)->write('pdf', $this->dir.'/first.pdf', 'Title', ['A'], $this->oneRow(), []);

        self::assertFalse(
            $this->sandboxUsable(),
            'One doomed launch is the price of finding out; a second one is a bug.',
        );

        // The stand-in records every launch, so the second export's line count says whether
        // the sandboxed attempt was made again.
        $before = $this->launchCount();

        (new ReportWriter)->write('pdf', $this->dir.'/second.pdf', 'Title', ['A'], $this->oneRow(), []);

        self::assertSame(
            1,
            $this->launchCount() - $before,
            'The second export should launch the browser once, unsandboxed.',
        );
    }

    #[Test]
    public function a_browser_that_dies_either_way_reports_why_instead_of_crashing(): void
    {
        config(['premier.exports.chromium_binary' => $this->fakeBrowser(abortAlways: true)]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('PDF rendering failed.');

        (new ReportWriter)->write('pdf', $this->dir.'/report.pdf', 'Title', ['A'], $this->oneRow(), []);
    }

    /** @return Generator<int, list<string>> */
    private function oneRow(): Generator
    {
        yield ['first', 'second'];
    }

    /**
     * A shell script that behaves like the browser in the respect under test and in no other.
     */
    private function fakeBrowser(bool $abortWhenSandboxed = false, bool $abortAlways = false): string
    {
        $path = $this->dir.'/chromium';
        $log = $this->dir.'/launches.log';
        $abortUnlessNoSandbox = $abortWhenSandboxed ? '1' : '0';
        $abortEverything = $abortAlways ? '1' : '0';

        $script = <<<SH
        #!/bin/sh
        for a in "\$@"; do
          case "\$a" in
            --version) echo "Chromium 999.0.0.0"; exit 0 ;;
          esac
        done
        echo "launch \$*" >> '{$log}'
        sandboxed=1
        out=""
        for a in "\$@"; do
          case "\$a" in
            --no-sandbox) sandboxed=0 ;;
            --print-to-pdf=*) out="\${a#--print-to-pdf=}" ;;
          esac
        done
        if [ '{$abortEverything}' = 1 ] || { [ '{$abortUnlessNoSandbox}' = 1 ] && [ "\$sandboxed" = 1 ]; }; then
          echo "FATAL: cannot create a user namespace" >&2
          kill -ABRT \$\$
          sleep 5
        fi
        printf '%%PDF-1.4\\n%%stand-in\\n' > "\$out"
        exit 0
        SH;

        file_put_contents($path, $script);
        chmod($path, 0o700);

        return $path;
    }

    private function launchCount(): int
    {
        $log = $this->dir.'/launches.log';

        return is_file($log) ? count(file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : 0;
    }

    private function sandboxUsable(): ?bool
    {
        return (new ReflectionProperty(ReportWriter::class, 'sandboxUsable'))->getValue();
    }

    /**
     * Both caches are per-worker by design, which is right in production and wrong between
     * tests: a suite that has already rendered a PDF would otherwise decide these cases
     * before they run.
     */
    private function forgetBrowserState(): void
    {
        (new ReflectionProperty(ReportWriter::class, 'sandboxUsable'))->setValue(null, null);
        (new ReflectionProperty(ReportWriter::class, 'resolvedBrowser'))->setValue(null, []);
    }
}
