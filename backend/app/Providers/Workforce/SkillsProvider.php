<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Workforce\Contracts;
use App\Domain\Workforce\Skills\SkillDesk;
use App\Domain\Workforce\Skills\SkillLibrary;
use Illuminate\Support\ServiceProvider;

/** Skills: the library, who may use what of it, and the one way to use it. */
final class SkillsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SkillLibrary::class);
        $this->app->bind(Contracts\SkillCatalogue::class, SkillLibrary::class);
        $this->app->bind(Contracts\SkillDesk::class, SkillDesk::class);
    }
}
