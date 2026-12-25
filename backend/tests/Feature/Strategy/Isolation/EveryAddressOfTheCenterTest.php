<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Isolation;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsTheCenter;
use Tests\TestCase;

final class EveryAddressOfTheCenterTest extends TestCase
{
    use FillsTheCenter;
    use RefreshDatabase;

    /** Pages about something no company here has: it takes more than a row to come to it. */
    private const NOTHING_OF_IT = [
        'decisions/{decision}/changes' => 'two versions of a decision',
        'decisions/{decision}/differences' => 'two versions of a decision',
        'markets/{market}/stock' => 'an offer of a profile that was approved',
        'office/meetings/{meeting}' => 'a meeting is of whoever opened it, and that was somebody else',
        'papers/{paper}' => 'a paper somebody brought, with its file',
        'plan-comparison' => 'two plans that were approved',
        'plans/{plan}/difference' => 'two versions of a plan',
        'presence/channels/{place}' => 'a channel, and theirs is a site',
        'presence/channels/{place}/exports' => 'a channel, and theirs is a site',
        'profile/evidence' => 'an entry of a profile that was approved',
        'rival-comparisons/series' => 'an offer that is compared',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->openTheStrategy();
    }

    /**
     * Their record by itself, and under a parent that is this company's own. The other company is one the
     * reader holds as well, so nothing but the address keeps the two apart.
     */
    #[Test]
    public function the_record_of_another_company_is_answered_as_one_that_never_was_at_every_address(): void
    {
        $this->fill($this->ours, 100_000);
        $this->fill($this->twoBooks, 200_000);
        $this->signIn($this->reader());
        $theirs = self::rowsOf($this->twoBooks);
        $told = [];
        $walked = 0;

        foreach (self::addressesOf('companies/{entity}/') as [$verb, , $route, $names]) {
            if ($names === []) {
                continue;
            }

            $last = $names[count($names) - 1];
            $parents = array_slice($names, 0, -1);
            $walks = [array_fill_keys($parents, 200_001)];

            for ($nth = 1; $parents !== [] && $nth <= self::FEW; $nth++) {
                $walks[] = array_fill_keys($parents, 100_000 + $nth);
            }

            foreach ($walks as $above) {
                $above += ['entity' => (int) $this->ours->id];
                [$never, $body] = $this->askInFull($verb, self::at($route, $above + [$last => self::NEVER]), 100_001);

                for ($nth = 1; $nth <= self::FEW; $nth++) {
                    $answer = $this->asked($verb, $address = self::at($route, $above + [$last => 200_000 + $nth]), $body);
                    $walked++;

                    if ($answer->status() < 400 || $answer->status() >= 500 || $answer->status() !== $never->status() || $answer->json() !== $never->json()) {
                        $told[] = $verb.' '.$address.' '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 160);
                    }
                }
            }
        }

        $this->assertSame([], $told);
        $this->assertGreaterThan(800, $walked);
        $this->assertSame($theirs, self::rowsOf($this->twoBooks), 'asking changed something of theirs');
    }

    /** So that a walk that finds nothing of theirs says something. */
    #[Test]
    public function what_is_on_file_opens_for_whoever_holds_the_company(): void
    {
        $this->fill($this->ours, 100_000);
        $this->signIn($this->reader());
        $closed = array_keys(array_filter($this->answersOf($this->ours, 100_000), static fn (array $answer): bool => $answer[0] !== 200));

        $this->assertEqualsCanonicalizing(array_keys(self::NOTHING_OF_IT), array_map(static fn (string $uri): string => substr($uri, strlen('api/v1/strategy/companies/{entity}/')), $closed));
    }

    /**
     * A number that is sent along, in a filter or a form, instead of standing in the address: a company's own
     * record is named by it, and one of another company is as one that never was.
     */
    #[Test]
    public function the_number_of_another_companys_record_says_no_more_in_a_form_or_a_filter_than_one_that_never_was(): void
    {
        $this->fill($this->ours, 100_000);
        $this->fill($this->twoBooks, 200_000);
        $this->signIn($this->reader());
        // A person as well: somebody who holds that company and nothing of this one.
        DB::statement("select setval('users_id_seq', 200000)");
        $this->userWith([], [$this->books['riyadh']->id]);
        $theirs = self::rowsOf($this->twoBooks);
        $told = [];
        $sent = 0;

        foreach (self::addressesOf('companies/{entity}/') as [$verb, , $route, $names]) {
            foreach (self::fewOf($names, 100_000) as $numbers) {
                $address = self::at($route, $numbers + ['entity' => (int) $this->ours->id]);
                DB::beginTransaction();
                [$answer, $body, $fields] = $this->askInFull($verb, $address, 100_001);
                DB::rollBack();

                if ($answer->status() !== 404) {
                    break;
                }
            }
            $verb === 'GET' || self::assertNotSame(500, $answer->status(), $verb.' '.$route->uri());

            // How old an answer may be is a number of seconds, and names nothing.
            foreach (array_filter($fields, static fn (string $one): bool => ! str_ends_with($one, '_seconds')) as $field) {
                $said = [];

                foreach ([200_001, self::NEVER] as $number) {
                    $with = $body;
                    str_ends_with($field, '.*') ? Arr::set($with, substr($field, 0, -2), [$number]) : Arr::set($with, str_replace('*', '0', $field), $number);
                    DB::beginTransaction();
                    $answer = $this->asked($verb, $address, $with);
                    $said[] = $answer->status().' '.preg_replace('/\d+/', '#', (string) $answer->getContent());
                    $changed = array_keys(array_diff_assoc(self::rowsOf($this->twoBooks), $theirs));
                    DB::rollBack();
                    $sent++;

                    if ($changed !== []) {
                        $told[] = $verb.' '.$address.' changes '.implode(', ', $changed).' of theirs by '.$field;
                    }
                }

                if ($said[0] !== $said[1]) {
                    $told[] = $verb.' '.$address.' tells by '.$field.': '.mb_substr($said[0], 0, 160).' and not '.mb_substr($said[1], 0, 160);
                }
            }
        }
        $this->assertSame([], $told);
        $this->assertGreaterThan(450, $sent);
    }

    private function reader(): User
    {
        return $this->letInto($this->userWithEverything([$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id]), $this->ownBooks, $this->planned);
    }
}
