<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

/** An installation where the center is on and somebody looked at its skills. Everything else is in the place of practice. */
trait ReadyToBeJudged
{
    use RefreshDatabase;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->userWith([], [], true);
        app(StrategySwitch::class)->turn(null, true, $this->owner);
        app(WorkforceSwitch::class)->turn(true, $this->owner);
        $this->assertSame([], app(SkillRegister::class)->review(array_map(static fn (Skill $one): int => $one->definition()->version, app(SkillCatalogue::class)->all()), 'Invented', $this->owner));
    }
}
