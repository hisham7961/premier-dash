<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Providers\Enterprise\Crew\ViewsForEmployees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RemembersInAnOffice;
use Tests\Support\TurnsTheEnterprise;
use Tests\TestCase;

/** The pages of the center are among what an employee knows of: for whoever may open them, in their company, while the center is on. */
final class WhereAThingIsToldIsKnownTest extends TestCase
{
    use RefreshDatabase;
    use RemembersInAnOffice;
    use TurnsTheEnterprise;

    #[Test]
    public function a_page_is_named_to_whoever_may_open_it_and_to_nobody_else(): void
    {
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheMemory([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW]);
        $this->turnTheEnterprise(true);
        $this->turnTheEnterprise(true, $this->ours);
        $this->turnTheEnterprise(true, $this->theirs);
        $me = $this->me($this->insider);
        $pages = fn (string $words): array => array_values(array_filter($this->recalled($me, $words), static fn (Known $one): bool => $one->source['kind'] === 'connected_view'));

        $known = $pages('payouts not in the bank yet');
        $this->assertNotSame([], $known);
        $this->assertContains($this->ours->id.':treasury.payouts', array_map(static fn (Known $one): string => (string) $one->source['id'], $known));
        $this->assertContains(P::ENTERPRISE_VIEW_TREASURY, $known[0]->restsOn);
        $this->assertStringContainsString('entity='.$this->ours->id, (string) $known[0]->link);
        // A page of an area whose right the reader lacks is not named, and none of another company.
        $this->assertSame([], array_filter($known, fn (Known $one): bool => ! str_starts_with((string) $one->source['id'], $this->ours->id.':') || str_contains((string) $one->source['id'], ':marketing.')));

        $ids = [$this->ours->id.':treasury.payouts', $this->ours->id.':marketing.campaigns', $this->theirs->id.':treasury.payouts', $this->ours->id.':nothing', '999999:treasury.payouts'];
        $stands = fn (): array => array_keys($this->inOffice($this->oursOffice, $this->insider, fn () => app(ViewsForEmployees::class)->stands(new SourceAsk($me, [$this->ours], [], '2026-07-06'), $ids)));
        $this->assertSame([$ids[0]], $stands());

        // The center is off for the company: nothing of it is known, also of what was kept.
        $this->turnTheEnterprise(false, $this->ours);
        $this->app->forgetScopedInstances();
        $this->assertSame([], $stands());
        $this->assertSame([], $pages('payouts not in the bank yet'));
    }
}
