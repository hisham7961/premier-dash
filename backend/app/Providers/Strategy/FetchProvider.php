<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Ai\Attachments\PublicPaper;
use App\Domain\Ai\Research\PublicPageTranslator;
use App\Domain\Ai\Research\PublicWebSearch;
use App\Domain\Research\Languages\Translates;
use App\Domain\Research\Observations;
use App\Domain\Research\PageReader;
use App\Domain\Research\Reading\Approach;
use App\Domain\Research\Reading\KeptObservations;
use App\Domain\Research\Reading\PageKeeper;
use App\Domain\Research\Reading\SiteFollower;
use App\Domain\Research\Reading\WebPageReader;
use App\Domain\Research\ReadsDocuments;
use App\Domain\Research\RendersPages;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Rules\OwnSystems;
use App\Domain\Research\Rules\Pace;
use App\Domain\Research\Rules\RobotsDesk;
use App\Domain\Research\Search\AdapterDesk;
use App\Domain\Research\Search\AdapterStates;
use App\Domain\Research\Search\NamedAddresses;
use App\Domain\Research\Search\PublicLists;
use App\Domain\Research\Search\Searches;
use App\Domain\Research\Search\SearchService;
use App\Domain\Research\SiteReader;
use App\Domain\Research\Way\BrowserService;
use App\Domain\Research\WebSearch;
use App\Models\ResearchAdapter;
use App\Providers\Research\DoorsOfThisBusiness;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** What reading the public web is made of, and what it asks of the rest of the platform. */
final class FetchProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReadsDocuments::class, PublicPaper::class);
        $this->app->bind(OwnSystems::class, DoorsOfThisBusiness::class);
        $this->app->bind(Observations::class, KeptObservations::class);
        $this->app->bind(SiteReader::class, SiteFollower::class);
        $this->app->bind(Translates::class, PublicPageTranslator::class);
        $this->app->bind(WebSearch::class, static fn (Application $app): WebSearch => new Searches(
            $app->make(KillSwitch::class), $app->make(HostRules::class),
            [$app->make(PublicLists::class), $app->make(NamedAddresses::class)],
            [$app->make(SearchService::class), $app->make(PublicWebSearch::class)],
        ));
        $this->app->bind(AdapterStates::class, static fn (Application $app): AdapterStates => new AdapterStates(
            $app->make(KillSwitch::class), $app->make(AdapterDesk::class), $app->make(BrowserService::class),
            [$app->make(PublicLists::class), $app->make(NamedAddresses::class), $app->make(SearchService::class), $app->make(PublicWebSearch::class)],
        ));
        $this->app->bind(PageReader::class, static fn (Application $app): PageReader => new WebPageReader(
            $app->make(KillSwitch::class), $app->make(HostRules::class), $app->make(RobotsDesk::class), $app->make(Pace::class),
            $app->make(Approach::class), $app->make(PageKeeper::class),
            // A page that needs a script is told as such where no browser is bound.
            self::browser($app),
        ));
    }

    private static function browser(Application $app): ?RendersPages
    {
        return match (true) {
            $app->bound(RendersPages::class) => $app->make(RendersPages::class),
            BrowserService::isSetUp() && $app->make(AdapterDesk::class)->of(ResearchAdapter::BROWSER)->is_on => $app->make(BrowserService::class),
            default => null,
        };
    }
}
