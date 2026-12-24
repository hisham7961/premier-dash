<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\LinkRule;
use App\Domain\Research\Observations;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\SiteReader;
use Illuminate\Console\Command;

/** Reads one public page as the center would, and says what came of it. For whoever sets the server up. */
class ResearchLook extends Command
{
    protected $signature = 'premier:research-look {address : A public address, with https} {--browser : Let a page that needs a script be opened in the browser} {--follow= : Read on along links whose path matches this expression} {--pages=5 : Pages at the most when reading on}';

    protected $description = 'Read one public page by all the rules, and say what was found or why not';

    public function handle(PageReader $reader, SiteReader $site, Observations $facts): int
    {
        $most = min(50, max(1, (int) $this->option('pages')));
        $allowance = BoundedAllowance::forPages($most + 6, $this->option('browser') ? $most + 1 : 0);
        $read = $reader->read(new PageRequest((string) $this->argument('address'), 'set_up', 0, (bool) $this->option('browser')), $allowance);
        $this->tell($read, $facts);

        if ($read->version !== null && $this->option('follow') !== null) {
            foreach ($site->follow($read->version, new LinkRule([(string) $this->option('follow')], 'set_up', 2, $most, 0, (bool) $this->option('browser')), $allowance) as $one) {
                $this->tell($one, $facts);
            }
        }

        return $read->hasAPage() ? self::SUCCESS : self::FAILURE;
    }

    private function tell(PageRead $read, Observations $facts): void
    {
        $this->line(($read->page->address ?? (string) $this->argument('address')).': '.__('strategy_fetch.states.'.$read->state));

        if ($read->version === null) {
            $this->line('  '.__('strategy_fetch.why.'.$read->reason));

            return;
        }

        $all = $facts->of($read->version);
        $this->line(sprintf('  %s, %s, %d facts, %d links: %s', $read->version->kind, $read->version->access, count($all), count((array) $read->version->links), $read->version->title));

        foreach (array_slice(array_filter($all, static fn ($one): bool => in_array($one->kind, ['price', 'rating', 'published', 'name'], true)), 0, 6) as $one) {
            $this->line(sprintf('  %s: %s %s (%s)', $one->kind, $one->value, $one->currency, $one->method));
        }
    }
}
