<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The deployment surface, checked where it can be checked without a Docker daemon.
 *
 * CI's `deployment` job renders the compose file and looks inside the built images, and that is
 * the authoritative check. It needs a daemon, which a remediation container does not have, and
 * it runs late. These assertions are the fast half: they read the committed files and fail on
 * the four things this review found wrong in them, so a change that undoes one is caught by
 * `php artisan test` rather than by a deployment.
 *
 * None of this proves the image builds. It proves the files still say what they were corrected
 * to say.
 */
final class DeploymentDocumentTest extends TestCase
{
    private const COMPOSE = 'infrastructure/docker-compose.prod.yml';

    /** A one-shot job that is meant to exit, and so cannot have a healthcheck. */
    private const ONE_SHOT = ['migrate'];

    private function file(string $relative): string
    {
        $path = base_path('../'.$relative);
        self::assertFileExists($path, $relative.' is the file under test');

        return (string) file_get_contents($path);
    }

    /**
     * The compose file's services, as text, keyed by name.
     *
     * No YAML parser is installed in this application, and adding a dependency to read one
     * file in one test is the wrong trade. The format being read is narrow — two-space service
     * keys under `services:` — and a change that broke the split would empty the list, which
     * the vacuity assertion in each case below catches.
     *
     * @return array<string, string>
     */
    private function services(): array
    {
        $lines = explode("\n", $this->file(self::COMPOSE));
        $services = [];
        $current = null;
        $inServices = false;

        foreach ($lines as $line) {
            if ($line === 'services:') {
                $inServices = true;

                continue;
            }

            if (! $inServices) {
                continue;
            }

            // A new top-level key ends the services block.
            if ($line !== '' && preg_match('/^[a-z]/', $line) === 1) {
                break;
            }

            if (preg_match('/^  ([a-z][a-z0-9-]*):\s*$/', $line, $m) === 1) {
                $current = $m[1];
                $services[$current] = '';

                continue;
            }

            if ($current !== null) {
                $services[$current] .= $line."\n";
            }
        }

        return $services;
    }

    /**
     * The containers are handed their settings by name, so one that a document tells the owner to
     * set and the compose file does not name is set, believed and never read. The key the audit log
     * is marked with was one.
     */
    #[Test]
    public function a_setting_the_documents_ask_for_reaches_the_application(): void
    {
        $read = [];

        foreach (glob(config_path('*.php')) ?: [] as $config) {
            preg_match_all("/env\\('([A-Z0-9_]+)'/", (string) file_get_contents($config), $found);
            $read = [...$read, ...$found[1]];
        }

        $asked = [];

        foreach (['SECURITY.md', 'DEPLOYMENT.md', 'docs/RUNBOOK.md', 'docs/NOTIFICATIONS.md'] as $document) {
            preg_match_all('/\b[A-Z][A-Z0-9]*(?:_[A-Z0-9]+)+\b/', $this->file($document), $found);

            foreach (array_intersect(array_unique($found[0]), $read) as $setting) {
                $asked[$setting] = $document;
            }
        }

        self::assertArrayHasKey('AUDIT_SEAL_KEY', $asked);
        $environment = explode("\nx-app-base:", explode("\nx-app-env:", $this->file(self::COMPOSE))[1])[0];
        $onlyWhereSet = explode("\n}", explode("\nx-app-settings:", $this->file(self::COMPOSE))[1])[0];
        $example = $this->file('infrastructure/.env.prod.example');
        $missing = [];

        foreach ($asked as $setting => $document) {
            $isHandedOver = preg_match("/^  {$setting}: \\$\\{{$setting}[:}]/m", $environment) === 1 && preg_match("/^{$setting}=/m", $example) === 1;
            // A name of the short list goes in only where the server's file gives it a value, so the example offers it.
            $isOffered = preg_match("/^(?! *#).*\\b{$setting}\\b/m", $onlyWhereSet) === 1 && preg_match("/^#?{$setting}=/m", $example) === 1;

            if (! $isHandedOver && ! $isOffered) {
                $missing[$setting] = $document;
            }
        }

        self::assertSame([], $missing, 'asked for by a document and handed to no container');

        // A path is no use to a container that has no such file, so the directory it names is mounted.
        self::assertMatchesRegularExpression('/^    - \.\/secrets:\/run\/premier:ro$/m', $this->file(self::COMPOSE));
        self::assertMatchesRegularExpression('/^FCM_SERVICE_ACCOUNT_PATH=\/run\/premier\//m', $this->file('infrastructure/.env.prod.example'));
    }

    #[Test]
    public function every_container_caps_its_own_log(): void
    {
        // Docker's json-file default is unbounded. Two services were capped — both behind
        // `profiles: [ai]`, so an ordinary `up -d` started six uncapped containers and no
        // capped one. The reachable path is a boot loop under `restart: unless-stopped`
        // writing its trace at full rate into a file nothing truncates, on the single-disk VPS
        // DEPLOYMENT.md §1 specifies.
        $services = $this->services();

        self::assertGreaterThanOrEqual(7, count($services), 'the service scan found too few services');

        $anchor = $this->file(self::COMPOSE);

        // php, worker, scheduler and migrate inherit the shared anchor rather than declaring
        // their own, so the anchor is where their cap lives.
        self::assertMatchesRegularExpression(
            '/x-app-base: &app-base.*?logging:\s*\n\s*driver: json-file\s*\n\s*options: \{max-size:/s',
            $anchor,
            'the x-app anchor carries no logging cap, so php, worker, scheduler and migrate have none',
        );

        foreach (['nginx', 'postgres', 'redis', 'litellm', 'litellm-db', 'clamav'] as $name) {
            self::assertArrayHasKey($name, $services);
            self::assertStringContainsString(
                'max-size',
                $services[$name],
                $name.' declares no logging.options.max-size',
            );
        }
    }

    #[Test]
    public function every_long_running_container_reports_on_itself(): void
    {
        // php, worker and scheduler declared no healthcheck at all, so the two containers doing
        // the work said nothing about themselves and `restart: unless-stopped` — which acts on
        // exit, not on unhealthy — was the whole of the supervision.
        $services = $this->services();
        $missing = [];

        foreach ($services as $name => $block) {
            if (in_array($name, self::ONE_SHOT, true)) {
                // And it must stay one-shot, or `service_completed_successfully` never fires.
                self::assertStringContainsString("restart: 'no'", $block, $name.' must be allowed to exit');

                continue;
            }

            if (! str_contains($block, 'healthcheck:')) {
                $missing[] = $name;
            }
        }

        self::assertSame([], $missing, 'these services declare no healthcheck: '.implode(', ', $missing));

        // And the two that run the work are checked on what they actually do, not on whether
        // the container is up.
        self::assertStringContainsString('horizon:status', $services['worker']);
        self::assertStringContainsString('premier:health', $services['php']);
    }

    #[Test]
    public function the_restore_procedure_clears_redis_before_bringing_the_stack_back(): void
    {
        // §4 replaces the database underneath a Redis instance it deliberately keeps running.
        // Jobs enqueued before the restore are popped afterwards against rolled-back ids, and
        // on the sync lanes `tries: 1` means they fail rather than retry; a held
        // ConnectionConcurrency slot (TTL 1800s) can suppress the first post-restore sync for
        // up to half an hour.
        $runbook = $this->file('docs/RUNBOOK.md');

        $sections = preg_split('/^## /m', $runbook) ?: [];
        $checked = 0;

        foreach ($sections as $section) {
            if (! str_contains($section, 'PREMIER_RESTORE_OVER_LIVE')) {
                continue;
            }

            $checked++;

            self::assertStringContainsString('cache:clear', $section);
            self::assertStringContainsString('queue:clear', $section);
            // And it does not reach for FLUSHALL, which would discard Horizon's own metrics
            // and supervisor records — how an operator loses the ability to see whether the
            // worker came back. Matched as a command rather than as a word, because the
            // section names it in prose to say it is not what to run.
            self::assertDoesNotMatchRegularExpression('/redis-cli[^\n]*flushall/i', $section);
        }

        self::assertSame(1, $checked, 'the restore-over-live section was not found');
    }

    #[Test]
    public function the_release_records_the_commit_a_rollback_would_return_to(): void
    {
        // The rollback addresses a release by `APP_VERSION` and a git tag, and nothing created
        // the tag or recorded the mapping: `git tag | wc -l` answered 0, no document created
        // one, and no image carried a label. At 2am the first command could not be run.
        $runbook = $this->file('docs/RUNBOOK.md');

        self::assertStringContainsString('git tag -a', $runbook);
        self::assertStringContainsString('git push origin', $runbook);
        self::assertStringContainsString('GIT_SHA', $runbook);

        $dockerfile = $this->file('infrastructure/Dockerfile');

        // Both stages. A rollback that restored one image and rebuilt the other from a
        // different commit is the failure the pair of labels makes visible.
        self::assertSame(
            2,
            substr_count($dockerfile, 'org.opencontainers.image.revision'),
            'both the runtime and the web stage must label their commit',
        );
        self::assertSame(2, substr_count($dockerfile, 'ARG GIT_SHA'));

        $compose = $this->file(self::COMPOSE);

        self::assertSame(2, substr_count($compose, 'GIT_SHA: ${GIT_SHA:-}'), 'both images need the build arg');
    }

    #[Test]
    public function the_pdf_export_has_a_browser_and_the_documents_say_so(): void
    {
        // No documented deployment installed one and no deployment document said which package
        // to add, so every PDF was refused for the life of the installation with a true
        // sentence and no remedy.
        $dockerfile = $this->file('infrastructure/Dockerfile');

        self::assertMatchesRegularExpression(
            '/apk add --no-cache[^\n]*chromium/',
            $dockerfile,
            'the runtime stage installs no browser, so PDF export cannot work in the image',
        );
        self::assertStringContainsString(
            'font-noto-arabic',
            $dockerfile,
            'Chromium with no Arabic font renders an Arabic report as empty boxes, which looks like a file',
        );

        $deployment = $this->file('DEPLOYMENT.md');

        self::assertStringContainsString('Chromium', $deployment);
        self::assertStringContainsString('CHROMIUM_BINARY', $deployment);
        // A host install has to add it too — §3 adds nothing by default.
        self::assertStringContainsString('chromium fonts-noto-core', $deployment);
    }
}
