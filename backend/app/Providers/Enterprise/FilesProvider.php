<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Files\Takes;
use Illuminate\Support\ServiceProvider;

/** Statements and tables that people bring. */
final class FilesProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->when(Takes::class)->needs('$holders')->giveTagged('fabric.holds');
    }
}
