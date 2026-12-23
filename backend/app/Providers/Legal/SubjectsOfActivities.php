<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Legal\Industries\UsualSubjects;

/** The subjects of law the business profiles name for each activity, for the module that looks the law up. */
final class SubjectsOfActivities implements UsualSubjects
{
    public function of(array $activities): array
    {
        return array_values(array_unique(array_merge(...array_map(
            static fn (string $code): array => ActivityRegistry::get($code)?->obligationFamilies ?? [],
            $activities,
        ))));
    }
}
