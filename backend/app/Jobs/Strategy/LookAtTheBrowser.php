<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Research\Search\AdapterDesk;
use App\Domain\Research\Way\BrowserService;
use App\Domain\Research\Why;
use App\Models\ResearchAdapter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Asks the browser of the research whether it is there and keeps its pages apart. No page is opened for it. */
final class LookAtTheBrowser implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> */
    public array $backoff = [];

    public int $timeout = 30;

    public function __construct()
    {
        $this->onQueue('research');
    }

    public function uniqueFor(): int
    {
        return 60;
    }

    public function handle(BrowserService $browser, AdapterDesk $desk): void
    {
        $why = $browser->why();
        $why === null ? $desk->wentWell(ResearchAdapter::BROWSER) : $desk->wentWrong(ResearchAdapter::BROWSER, $why);
    }

    public function failed(?Throwable $e): void
    {
        app(AdapterDesk::class)->wentWrong(ResearchAdapter::BROWSER, Why::BROWSER_DOWN);
    }
}
