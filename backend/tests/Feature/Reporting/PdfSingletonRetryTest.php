<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\ReportWriter;
use Generator;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCase;

/**
 * The third way a headless render fails: it succeeds.
 *
 * Chromium holds a singleton lock on its user data directory. A second instance started
 * against the same profile hands its command line to the first and exits **0**, having
 * printed nothing — no exit code to read, no signal, no stderr. Every render in this
 * application shares the default profile, and in production the `exports` supervisor runs
 * more than one worker on one host, so two renders at once is the ordinary state rather than
 * a corner. The pre-V4 review recorded the consequence as a 500 from `POST /api/v1/exports`
 * on three different reports (`docs/pre-v4-review/evidence/PHASE_D_FINDINGS.md`, D3).
 *
 * `ReportWriter::render()` already retries — that is how the unsandboxed fallback works — and
 * it used to treat only a thrown exception or a non-zero exit as a failed attempt. "Exited 0
 * and wrote nothing" escaped the loop and became `RuntimeException: Chromium reported success
 * but wrote no PDF.` on the first occurrence.
 *
 * These cases drive that condition deterministically, with the same stand-in binary
 * `PdfSandboxFallbackTest` uses: a script that answers `--version` (which is what
 * `ReportWriter::runnable()` probes with) and then behaves like a forwarding instance for a
 * chosen number of launches before behaving like the one that holds the lock. A real browser
 * cannot be asked to lose the race on demand.
 */
final class PdfSingletonRetryTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/premier-pdf-singleton-'.bin2hex(random_bytes(6));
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
    public function a_render_whose_command_line_was_forwarded_is_retried_rather_than_failed(): void
    {
        // One swallowed launch, which is what a sibling worker that is already exiting costs.
        config(['premier.exports.chromium_binary' => $this->fakeBrowser(swallow: 1)]);

        $path = $this->dir.'/report.pdf';

        $result = (new ReportWriter)->write('pdf', $path, 'Title', ['A', 'B'], $this->oneRow(), []);

        self::assertSame($path, $result['path']);
        self::assertStringStartsWith('%PDF-', (string) file_get_contents($path));
        self::assertGreaterThan(0, $result['bytes'], 'A report of nought bytes is not a report.');
        self::assertSame(2, $this->launchCount(), 'The swallowed launch and the one that printed.');
    }

    #[Test]
    public function a_zero_byte_file_left_by_a_forwarded_render_is_not_mistaken_for_a_report(): void
    {
        // `--print-to-pdf` creates the file before it writes to it, so the losing instance can
        // leave an empty one behind. `is_file()` would call that a finished report.
        config(['premier.exports.chromium_binary' => $this->fakeBrowser(swallow: 1, touchOutput: true)]);

        $path = $this->dir.'/report.pdf';

        $result = (new ReportWriter)->write('pdf', $path, 'Title', ['A'], $this->oneRow(), []);

        self::assertGreaterThan(0, $result['bytes']);
        self::assertStringStartsWith('%PDF-', (string) file_get_contents($path));
    }

    #[Test]
    public function a_render_that_is_still_empty_after_every_pass_is_reported_not_returned(): void
    {
        // Three passes is the bound. A render still empty on the third is not waiting on a
        // lock, and the caller has to hear about it rather than receive an absent file.
        config(['premier.exports.chromium_binary' => $this->fakeBrowser(swallow: 99)]);

        $path = $this->dir.'/report.pdf';

        try {
            (new ReportWriter)->write('pdf', $path, 'Title', ['A'], $this->oneRow(), []);
            self::fail('An export that produced no PDF must not return as a finished one.');
        } catch (\RuntimeException $e) {
            // The browser's own stderr is appended when it said anything, which is how a
            // reader of a 500 learns why; the stand-in says nothing, so the sentence is whole.
            self::assertStringStartsWith('Chromium reported success but wrote no PDF.', $e->getMessage());
        }

        self::assertSame(3, $this->launchCount(), 'Three passes, then the error.');
        self::assertFileDoesNotExist($path, 'An empty leftover must not be served as a report.');
    }

    #[Test]
    public function a_forwarded_render_does_not_change_this_machines_sandbox_verdict(): void
    {
        // The process launched and exited cleanly, so the sandbox is exactly as usable as it
        // looked. Dropping to --no-sandbox because a profile was locked would weaken every
        // later render of the worker for a reason that has nothing to do with sandboxing.
        config(['premier.exports.chromium_binary' => $this->fakeBrowser(swallow: 1)]);

        (new ReportWriter)->write('pdf', $this->dir.'/report.pdf', 'Title', ['A'], $this->oneRow(), []);

        self::assertTrue($this->sandboxUsable());

        $launches = (string) file_get_contents($this->dir.'/launches.log');

        self::assertStringNotContainsString(
            '--no-sandbox',
            $launches,
            'A locked profile is not a reason to render unsandboxed.',
        );
    }

    /** @return Generator<int, list<string>> */
    private function oneRow(): Generator
    {
        yield ['first', 'second'];
    }

    /**
     * A stand-in that forwards its command line the way a second Chromium instance does.
     *
     * `swallow` launches exit 0 having written nothing — optionally creating the output file
     * and leaving it empty, which is what `--print-to-pdf` does before it writes. Every launch
     * after that prints.
     */
    private function fakeBrowser(int $swallow, bool $touchOutput = false): string
    {
        $path = $this->dir.'/chromium';
        $log = $this->dir.'/launches.log';
        $counter = $this->dir.'/swallowed';
        $touch = $touchOutput ? '1' : '0';

        $script = <<<SH
        #!/bin/sh
        for a in "\$@"; do
          case "\$a" in
            --version) echo "Chromium 999.0.0.0"; exit 0 ;;
          esac
        done
        echo "launch \$*" >> '{$log}'
        out=""
        for a in "\$@"; do
          case "\$a" in
            --print-to-pdf=*) out="\${a#--print-to-pdf=}" ;;
          esac
        done
        n=0
        [ -f '{$counter}' ] && n=\$(cat '{$counter}')
        if [ "\$n" -lt {$swallow} ]; then
          echo \$((n + 1)) > '{$counter}'
          # Exactly what the losing instance does: hand the arguments over and exit happy.
          [ '{$touch}' = 1 ] && : > "\$out"
          exit 0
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

    /** Both caches are per-worker by design, which is wrong between tests. */
    private function forgetBrowserState(): void
    {
        (new ReflectionProperty(ReportWriter::class, 'sandboxUsable'))->setValue(null, null);
        (new ReflectionProperty(ReportWriter::class, 'resolvedBrowser'))->setValue(null, []);
    }
}
