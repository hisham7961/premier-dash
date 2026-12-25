<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Workforce\Contracts\Keeper;
use App\Domain\Workforce\Contracts\Recall;
use App\Domain\Workforce\Knowledge\KnowledgeDesk;
use App\Domain\Workforce\Knowledge\Recalling;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\Sources;
use App\Domain\Workforce\Knowledge\Sources\CompanyProfile;
use App\Domain\Workforce\Knowledge\Sources\DecisionsTaken;
use App\Domain\Workforce\Knowledge\Sources\HistoryOfTheCompany;
use App\Domain\Workforce\Knowledge\Sources\LawInForce;
use App\Domain\Workforce\Knowledge\Sources\LessonsOfDecisions;
use App\Domain\Workforce\Knowledge\Sources\PlansInForce;
use App\Domain\Workforce\Knowledge\Sources\WorkDone;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** What is known and who may recall it. Another piece adds a source by tagging it with `Source::class`. */
final class MemoryProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Recall::class, Recalling::class);
        $this->app->bind(Keeper::class, KnowledgeDesk::class);
        $this->app->tag([CompanyProfile::class, PlansInForce::class, DecisionsTaken::class, LessonsOfDecisions::class, LawInForce::class, HistoryOfTheCompany::class, WorkDone::class], Source::class);
        $this->app->bind(Sources::class, static fn (Application $app): Sources => new Sources(static fn (): iterable => $app->tagged(Source::class)));
    }
}
