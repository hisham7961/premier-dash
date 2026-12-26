<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Isolation;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Notifications\CentersThatAreOff;
use App\Models\Approval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** What the center puts on the pages everybody shares is there for whoever its own pages are open to, asked anew each time. */
final class WhatIsAskedElsewhereTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheEnterprise([P::LEGAL_VIEW]);
        $this->turnTheEnterprise(true, $this->twoBooks);

        foreach ([$this->ours, $this->twoBooks, $this->ownBooks] as $company) {
            DB::table('approvals')->insert([
                'operation' => 'enterprise.authority.approve', 'status' => 'pending', 'payload' => '{}', 'payload_digest' => str_repeat('0', 64),
                'scope_kind' => Approval::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $company->id,
            ]);
        }
    }

    #[Test]
    public function what_waits_for_a_yes_is_seen_where_the_center_is_open_and_nowhere_else(): void
    {
        [$ours, $two, $own] = [(int) $this->ours->id, (int) $this->twoBooks->id, (int) $this->ownBooks->id];
        self::assertSame([$ours, $two, $own], $this->waitingFor($this->insider));
        self::assertSame([$ours], $this->waitingFor($this->half), 'half of the books opens nothing');
        self::assertSame([], $this->waitingFor($this->stranger));

        $this->turnTheEnterprise(false, $this->twoBooks);
        self::assertSame([$ours, $own], $this->waitingFor($this->insider));
        $this->turnTheEnterprise(false);
        self::assertSame([], $this->waitingFor($this->insider));
        $this->turnTheEnterprise(true);
        self::assertSame([$ours, $own], $this->waitingFor($this->insider), 'on again, everything is there as it was');
        // Everybody of a test has one role: made without the right, somebody else than the insider is asked.
        self::assertSame([], $this->waitingFor($this->userWith([P::LEGAL_VIEW, P::STRATEGY_VIEW], [$this->books['ours']->id])));
    }

    #[Test]
    public function work_asks_again_whether_it_may_go_on_in_the_name_of_somebody(): void
    {
        $id = (int) $this->ours->id;
        self::assertNull(OpenCompanies::whyNot($this->ofOne, $id));
        self::assertSame('not_permitted', OpenCompanies::whyNot($this->ofOne, $id, P::ENTERPRISE_CONNECT));
        self::assertSame([$id], OpenCompanies::of($this->ofOne));
        self::assertSame([], OpenCompanies::of($this->ofOne, P::ENTERPRISE_CONNECT));
        self::assertSame([], OpenCompanies::of($this->adviser));

        $this->ofOne->companies()->detach();
        self::assertSame(['not_there', []], [OpenCompanies::whyNot($this->ofOne->fresh(), $id), OpenCompanies::of($this->ofOne->fresh())]);
        self::assertSame(['part_of_the_books', 'not_there'], [OpenCompanies::whyNot($this->half, (int) $this->twoBooks->id), OpenCompanies::whyNot($this->insider, (int) $this->theirs->id)]);
    }

    #[Test]
    public function a_notice_of_it_is_about_the_whole_company_and_rests_with_the_center(): void
    {
        self::assertTrue(CompanyAuthority::isAboutTheWhole(P::ENTERPRISE_VIEW_TREASURY));
        self::assertFalse(app(CentersThatAreOff::class)->isOff(P::ENTERPRISE_VIEW));
        $this->turnTheEnterprise(false);
        self::assertTrue(app(CentersThatAreOff::class)->isOff(P::ENTERPRISE_VIEW));
        self::assertFalse(app(CentersThatAreOff::class)->isOff(P::STRATEGY_VIEW));
    }

    /** @return list<int> the companies whose question this reader is shown */
    private function waitingFor(User $reader): array
    {
        return $this->readingAs($reader->fresh(), static fn (): array => Approval::query()->where('operation', 'enterprise.authority.approve')->orderBy('legal_entity_id')->pluck('legal_entity_id')->map(intval(...))->all());
    }
}
