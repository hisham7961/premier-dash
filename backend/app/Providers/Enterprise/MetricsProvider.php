<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Analytics\Kpi\CompaniesOfTheCenter;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Metrics\CompaniesInAFigure;
use App\Domain\Enterprise\Metrics\FiguresPage;
use App\Domain\Enterprise\Metrics\OfTheEngines;
use App\Domain\Enterprise\Metrics\OneSaleIsLinked;
use App\Domain\Enterprise\Metrics\ReadAsTheRunsSay;
use App\Domain\Enterprise\Metrics\TellsItsFigures;
use App\Domain\Enterprise\Metrics\ThingsOfTheBooks;
use App\Domain\Intelligence\Told\CountsASaleOnce;
use App\Domain\Intelligence\Told\JoinsToThings;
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
        $this->app->bind(SaysHowFarItIsRead::class, ReadAsTheRunsSay::class);
        $this->app->bind(CountsASaleOnce::class, OneSaleIsLinked::class);
        $this->app->bind(JoinsToThings::class, ThingsOfTheBooks::class);
        // Whoever keeps what was decided about the speakers binds their own, before this or after it.
        $this->app->bindIf(SaysWhoSpeaks::class, TheUsualVoices::class);
        $this->app->tag(OfTheEngines::class, TellsItsFigures::TAG);
        $this->app->tag(FiguresPage::class, Areas::VIEWS);
    }
}
