<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Models\Approval;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\TestCase;

/** A page asks for a thing once, however long its list is, and what is told a second time is told out of what was worked out. */
final class EachThingIsAskedOnceTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;

    #[Test]
    public function which_companies_somebody_reaches_is_one_question_with_the_answer_of_one_at_a_time(): void
    {
        $this->openTheStrategy();
        $readers = [$this->insider, $this->userWith([P::STRATEGY_VIEW], [$this->books['gulf']->id]), $this->userWith([P::STRATEGY_VIEW], [$this->books['theirs']->id, $this->books['riyadh']->id])];

        foreach ($readers as $reader) {
            $one = array_values(array_filter(
                LegalEntityContext::grantedTo($reader), static fn (int $id): bool => CompaniesInReach::whyNot($reader, $id) === null,
            ));
            $this->assertEqualsCanonicalizing($one, CompaniesInReach::of($reader));
        }

        $this->assertLessThanOrEqual(1, count($this->asked(fn (): array => CompanyAuthority::withAllTheirBooks($this->insider, LegalEntityContext::grantedTo($this->insider)), 'from "legal_entity_companies" where "legal_entity_id" in')));
    }

    #[Test]
    public function the_list_of_what_can_be_done_asks_as_much_for_all_its_incidents_as_for_one(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        $this->look();
        $this->unattended($this->ours, function (): void {
            $like = StrategyRemedy::query()->with('incident')->orderBy('id')->firstOrFail();

            foreach (range(1, 30) as $n) {
                $incident = $like->incident->replicate()->forceFill(['key' => 'another-'.$n]);
                $incident->save();
                $like->replicate()->forceFill(['incident_id' => $incident->id])->save();
            }

            StrategyIncident::query()->update(['holder_id' => $this->insider->id]);
        });
        $list = fn (int $long): TestResponse => $this->actingAs($this->insider)->getJson($this->guardAt('/remedies?state=all&per_page='.$long))->assertOk();
        $this->assertGreaterThan(30, count(array_unique(array_column(array_column($list(50)->json('data'), 'incident'), 'id'))));

        $this->assertSame(count($this->asked(fn () => $list(10))), count($this->asked(fn () => $list(50))));
    }

    #[Test]
    public function what_waits_for_somebody_asks_once_for_the_books_of_the_company_it_is_all_about(): void
    {
        $this->openTheStrategy();
        $ask = function (int $note): void {
            $payload = ['fixture' => $note];
            Approval::query()->create([
                'operation' => ApprovalOperation::RISK_CLOSE, 'scope_kind' => Approval::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->ours->id, 'payload' => $payload,
                'payload_digest' => ApprovalDigest::of($payload), 'status' => Approval::PENDING, 'requested_by' => $this->insider->id, 'requested_at' => now(),
            ]);
        };
        $read = fn (): TestResponse => $this->actingAs($this->owner)->getJson('/api/v1/auth/me')->assertOk();
        $behind = 'from "legal_entity_companies" where "legal_entity_id" = ?';
        $before = $read()->json('user.legal_waiting');
        $ask(1);
        $of = count($this->asked($read, $behind));

        foreach (range(2, 6) as $n) {
            $ask($n);
        }

        $this->assertSame($of, count($this->asked($read, $behind)));
        $this->assertSame($before + 6, $read()->json('user.legal_waiting'));
    }

    /** @return list<string> the statements of a piece of work */
    private function asked(Closure $work, string $with = ''): array
    {
        $all = [];
        $counting = true;
        Event::listen(QueryExecuted::class, static function (QueryExecuted $one) use (&$all, &$counting, $with): void {
            if ($counting && ($with === '' || str_contains($one->sql, $with))) {
                $all[] = $one->sql;
            }
        });
        $work();
        $counting = false;

        return $all;
    }
}
