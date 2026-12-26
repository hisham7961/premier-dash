<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Analytics\Kpi\CompaniesOfTheCenter;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Metrics\CompaniesInAFigure;
use App\Domain\Enterprise\Metrics\FiguresPage;
use App\Domain\Enterprise\Metrics\OfTheEngines;
use App\Domain\Enterprise\Metrics\TellsItsFigures;
use App\Domain\Intelligence\Told\CountsASaleOnce;
use App\Domain\Intelligence\Told\OnlyWhatOneSideNames;
use App\Domain\Intelligence\Told\ReadAsFarAsItTells;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Intelligence\Told\TheUsualVoices;
use Illuminate\Support\ServiceProvider;

/** Which companies a figure is about, and whom it asks. */
final class MetricsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CompaniesOfTheCenter::class, CompaniesInAFigure::class);
        // The pieces that keep the runs, the ties and the decided speakers bind their own, before this or after it.
        $this->app->bindIf(SaysHowFarItIsRead::class, ReadAsFarAsItTells::class);
        $this->app->bindIf(SaysWhoSpeaks::class, TheUsualVoices::class);
        $this->app->bindIf(CountsASaleOnce::class, OnlyWhatOneSideNames::class);
        $this->app->tag(OfTheEngines::class, TellsItsFigures::TAG);
        $this->app->tag(FiguresPage::class, Areas::VIEWS);
    }
}
