<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Isolation;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\KnocksOnDoors;
use Tests\TestCase;

/**
 * Who comes in at the addresses of the center, asked at every one of them as the router has them. An address a later
 * piece adds is knocked on without anybody writing it down here.
 */
final class TheDoorOfEveryCompanyTest extends TestCase
{
    use EnterpriseWorld;
    use KnocksOnDoors;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->openTheEnterprise([P::ENTERPRISE_ADMINISTER]);

        // What stands behind the second door today is a matter of the pieces; that it is a door is tried here.
        Route::middleware(['api', 'auth:sanctum', 'enterprise.scope', 'permission:'.P::ENTERPRISE_VIEW])->get('api/v1/enterprise/views/tried-here', static fn (EnterpriseScope $scope): array => [
            'data' => $scope->told() + ['in_scope' => LegalEntity::query()->orderBy('id')->pluck('id')->all(), 'sources' => ConnectSource::query()->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id')->all()],
        ]);
        Route::getRoutes()->refreshNameLookups();
    }

    /** @return iterable<string, array{0: string, 1: string, 2: int, 3: string}> who, which company, the answer, and what stands in it */
    public static function whoeverDoesNotComeIn(): iterable
    {
        yield 'somebody who holds every right in another company is told that it is not there' => ['stranger', 'ours', 404, 'not_found'];
        yield 'of another company nobody is told more than that' => ['insider', 'theirs', 404, 'not_found'];
        yield 'an adviser it engaged' => ['adviser', 'ours', 403, 'outside_engagement'];
        yield 'who holds one of its two sets of books is told that' => ['half', 'twoBooks', 403, 'part_of_the_books'];
        yield 'its owner, while it is off for the company' => ['owner', 'twoBooks', 403, 'enterprise_is_off'];
        yield 'its owner, while it is off for everybody' => ['off', 'ours', 403, 'enterprise_is_off'];
        yield 'who may read the company and not the center' => ['without', 'ours', 403, 'connectivity'];
        yield 'who reaches the company no more' => ['takenAway', 'ours', 404, 'not_found'];
    }

    #[Test]
    #[DataProvider('whoeverDoesNotComeIn')]
    public function every_address_about_a_company_has_the_same_answer_for(string $who, string $which, int $status, string $says): void
    {
        $person = $this->someone($who);
        $id = (int) $this->{$which}->id;
        $other = [];
        $asked = 0;

        foreach ([...self::doorsUnder('enterprise/companies/'), ...self::doorsUnder('enterprise/views')] as [$verb, $address, $route]) {
            $isAboutOne = str_contains($route->uri(), '{entity}');
            $address = $isAboutOne ? preg_replace('#companies/1(?=/|$)#', 'companies/'.$id, $address) : $address.'?companies='.$id;

            if ($says === 'enterprise_is_off' && in_array('while_off', array_map(static fn (string $one): string => Arr::last(explode(':', $one)), array_filter($route->gatherMiddleware(), is_string(...))), true)) {
                continue;
            }

            $answer = $this->callAs($person, $verb, $address, []);
            $asked++;

            if ($answer->status() !== $status || ! str_contains(mb_strtolower((string) $answer->getContent()), $says)) {
                $other[] = $verb.' '.$route->uri().' '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 160);
            }
        }

        self::assertSame([], $other);
        self::assertGreaterThan(0, $asked);
    }

    #[Test]
    public function several_companies_ask_for_the_right_to_see_them_together_and_what_is_closed_is_left_out_by_name(): void
    {
        foreach ([$this->ours, $this->ownBooks, $this->theirs, $this->twoBooks] as $company) {
            $this->sources($company);
        }

        $ask = fn (User $reader, string $companies) => $this->callAs($reader, 'GET', '/api/v1/enterprise/views/tried-here?companies='.$companies);
        [$ours, $own, $theirs, $two, $planned] = array_map(static fn (LegalEntity $one): int => (int) $one->id, [$this->ours, $this->ownBooks, $this->theirs, $this->twoBooks, $this->planned]);

        $told = $ask($this->insider, 'all')->assertOk()->json('data');
        self::assertSame([[$ours, $own], [$ours, $own], [$ours, $own]], [array_column($told['companies'], 'id'), $told['in_scope'], $told['sources']]);
        self::assertSame([[$two, 'Gulf Harbour', 'off'], [$planned, 'Not Founded Yet', 'off']], array_map(static fn (array $one): array => [$one['id'], $one['name'], $one['why']], $told['left_out']));
        self::assertNotSame('', $told['left_out'][0]['says']['ar']);

        self::assertSame(['part_of_the_books'], array_column($ask($this->half, "{$ours},{$two}")->assertOk()->json('data.left_out'), 'why'));
        self::assertSame([$own], $ask($this->insider, (string) $own)->assertOk()->json('data.in_scope'));
        // One that is not theirs among those that are: not there, and nothing of the others either.
        $ask($this->insider, "{$ours},{$theirs}")->assertNotFound();
        $ask($this->insider, "{$two},{$planned}")->assertForbidden()->assertJsonPath('error', 'enterprise_is_off');
        $ask($this->insider, '')->assertUnprocessable();
        $ask($this->insider, '0,-1,x')->assertUnprocessable();

        // Everybody of a test has one role, so whoever lacks it is made last.
        $alone = $this->letInto($this->userWith([P::ENTERPRISE_VIEW], [$this->books['ours']->id]), $this->ownBooks);
        $ask($alone, (string) $ours)->assertOk();
        self::assertStringContainsString('View combined reports', (string) $ask($alone, "{$ours},{$own}")->assertForbidden()->getContent());
        $ask($alone, 'all')->assertForbidden();
    }

    #[Test]
    public function what_a_reader_chose_elsewhere_does_not_widen_or_narrow_what_an_address_names(): void
    {
        $this->sources($this->ours);
        $other = (int) $this->books['gulf']->id;
        $told = $this->callAs($this->insider, 'GET', "/api/v1/enterprise/views/tried-here?companies={$this->ours->id}&company_ids={$other}&entities={$this->twoBooks->id}")->assertOk()->json('data');
        self::assertSame([[(int) $this->ours->id], [(int) $this->ours->id]], [$told['in_scope'], $told['sources']]);
    }

    private function someone(string $who): User
    {
        return match ($who) {
            'off' => $this->afterwards($this->owner, fn () => $this->turnTheEnterprise(false)),
            'without' => $this->userWith([P::STRATEGY_VIEW, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id]),
            // It was theirs a moment ago, and they stay signed in.
            'takenAway' => $this->afterwards($this->ofOne, function (): void {
                $this->callAs($this->ofOne, 'GET', "/api/v1/enterprise/views/tried-here?companies={$this->ours->id}")->assertOk();
                $this->ofOne->companies()->detach();
                $this->ofOne = $this->ofOne->fresh();
            }),
            default => $this->{$who},
        };
    }

    private function afterwards(User $person, \Closure $first): User
    {
        $first();

        return $person->fresh();
    }
}
