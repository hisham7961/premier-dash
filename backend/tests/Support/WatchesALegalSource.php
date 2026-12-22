<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Fetch\HostResolver;
use App\Domain\Legal\Fetch\SourceFetcher;
use App\Domain\Legal\SourceRegistry;
use App\Jobs\CheckLegalSource;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

/**
 * An official source this platform may read, and what it answers on the day it is read.
 *
 * The network is faked and the text is invented: `Article 1` of nothing.
 */
trait WatchesALegalSource
{
    private ?User $watcher = null;

    private function watcher(): User
    {
        return $this->watcher ??= $this->userWithEverything();
    }

    private function allowTheNetwork(): void
    {
        config(['premier.legal.fetch.allowed_hosts' => ['tax.example.gov']]);

        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    /** @param  array<string, mixed>  $overrides */
    private function watchedSource(array $overrides = [], bool $mayFetch = true): LegalSource
    {
        $registry = app(SourceRegistry::class);

        [$source, $problems] = $registry->register($overrides + [
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Fixture authority',
            'name_ar' => 'جهة اختبارية',
            'url' => 'https://tax.example.gov/law/'.bin2hex(random_bytes(3)),
            'original_language' => 'en',
            'trust_tier' => 'official',
            'text_is_permitted' => true,
        ], $this->watcher());

        self::assertSame([], $problems);
        [$source] = $registry->review($source, $this->watcher(), LegalSource::ACCEPTED);

        if ($mayFetch) {
            [$source] = $registry->allowFetch($source, $this->watcher(), true);
        }

        self::assertInstanceOf(LegalSource::class, $source);

        return $source;
    }

    /** Words somebody took through the approval gate, so that they are in force. */
    private function textInForce(LegalSource $source, string $words, string $from = '2026-01-01'): LegalSourceVersion
    {
        $registry = app(SourceRegistry::class);
        [$version, $problems] = $registry->recordVersion($source, [
            'version_label' => 'v'.bin2hex(random_bytes(2)),
            'original_text' => $words,
            'effective_from' => $from,
            'verification_state' => 'human_verified',
        ], $this->watcher());
        self::assertSame([], $problems);

        [$version] = $registry->submitForReview($version);
        [$approval] = $registry->requestAcceptance($version, $this->watcher());
        [$approval] = app(ApprovalGate::class)->approve((int) $approval->id, $this->watcher(), (string) $approval->payload_digest, null, 'fixture');
        [$accepted, $problems] = $registry->accept($version, $this->watcher(), (int) $approval->id);
        self::assertSame([], $problems);

        return $accepted;
    }

    private function lookAt(LegalSource $source, string $body, int $status = 200, string $type = 'text/html; charset=utf-8'): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response($body, $status, ['Content-Type' => $type])]);

        (new CheckLegalSource((int) $source->id))->handle(app(SourceFetcher::class), app(SourceRegistry::class));
    }

    private static function page(string ...$paragraphs): string
    {
        return '<html><head><title>Law</title></head><body><nav>Menu</nav><main>'
            .implode('', array_map(static fn (string $p): string => '<p>'.$p.'</p>', $paragraphs))
            .'</main><footer>Visitors today: '.random_int(1, 9999).'</footer></body></html>';
    }
}
