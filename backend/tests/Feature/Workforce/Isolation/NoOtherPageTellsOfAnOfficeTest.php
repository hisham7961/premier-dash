<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Isolation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryOffice;
use Tests\TestCase;

/** The search, the inbox, the approvals, the work, the reports and every other page that is not of the center, for somebody whom offices with the same names are closed to. */
final class NoOtherPageTellsOfAnOfficeTest extends TestCase
{
    use FillsEveryOffice;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheOffices();
    }

    #[Test]
    public function no_other_page_of_the_application_tells_anything_of_an_office_that_is_closed_to_its_reader(): void
    {
        $reader = $this->holds('ours', 'gulf');
        $this->fillOffice($this->oursOffice, 100_000, $reader);
        $this->signIn($reader);
        $pages = fn (): array => $this->everyPageBut('workforce', 'companies=all&entities=all', ['entity' => (int) $this->ours->id, 'legalEntity' => (int) $this->ours->id, 'company' => (int) $this->books['ours']->id, 'user' => (int) $this->insider->id]);
        $before = $pages();

        foreach ([[$this->theirsOffice, 200_000, $this->stranger], [$this->twoBooksOffice, 300_000, $this->insider], [$this->groupOffice, 400_000, $this->insider]] as [$office, $from, $by]) {
            $this->fillOffice($office, $from, $by);
            $this->tellOf($office);
        }

        $this->assertSame([], self::movedIn($before, $pages()));
        $this->assertGreaterThan(200, count(array_filter($before, static fn (array $answer): bool => $answer[0] === 200)));
        // There was something to tell, to those it is told to.
        $this->assertGreaterThan(0, DB::table('notifications')->where('user_id', $this->stranger->id)->count());
        $this->assertSame(0, DB::table('notifications')->where('user_id', $reader->id)->count());
    }
}
