<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Domain\Access\LastOnTheTrail;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/**
 * Some pages keep their answer until something happens to a company, and find that out on its trail. An employee of its
 * AI office leaves entries there with every step: they are no reason to work such a page out again.
 */
final class KeptAnswersStandTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;
    use WorkInAnOffice;

    #[Test]
    public function an_employee_at_work_throws_away_nothing_that_another_page_keeps(): void
    {
        $this->openTheWork();
        $layla = $this->employ($this->oursOffice);
        $company = (int) $this->ours->id;
        $entries = static fn (): array => AuditLog::query()->withoutGlobalScopes()->where('legal_entity_id', $company)->orderBy('id')->pluck('action')->all();
        [$before, $had] = [LastOnTheTrail::of([$company]), count($entries())];

        $this->complete($this->take($this->given($layla)));
        $this->giveWork($this->insider, ['title' => 'Look at it yourself']);

        $left = array_slice($entries(), $had);
        self::assertGreaterThan(1, count($left));
        self::assertSame([], array_filter($left, static fn (string $act): bool => ! str_starts_with($act, 'workforce.')));
        self::assertSame($before, LastOnTheTrail::of([$company]));
    }
}
