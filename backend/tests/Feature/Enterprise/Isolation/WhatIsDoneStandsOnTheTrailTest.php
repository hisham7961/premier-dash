<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Isolation;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryCompany;
use Tests\TestCase;

/** Whatever somebody changes in the center is written on the trail with who did it, at every address that changes something. */
final class WhatIsDoneStandsOnTheTrailTest extends TestCase
{
    use FillsEveryCompany;
    use RefreshDatabase;

    #[Test]
    public function every_address_that_changed_something_wrote_who_did_it(): void
    {
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheEnterpriseToEveryRight();
        $this->fillCompany('ours');
        [$silent, $done, $wrote] = [[], [], []];
        DB::listen(static function (QueryExecuted $asked) use (&$wrote): void {
            preg_match_all('/^\s*(?:insert into|update|delete from)\s+(?:only\s+)?"?(\w+)"?/i', $asked->sql, $in);
            $wrote = [...$wrote, ...$in[1]];
        });

        foreach ([$this->insider, $this->owner] as $person) {
            $this->signIn($person);

            foreach (self::everyAddress() as [$verb, , $route, $names]) {
                foreach ($verb === 'GET' ? [] : self::fewOf($names, self::FROM['ours']) as $numbers) {
                    DB::beginTransaction();
                    $last = (int) DB::table('audit_logs')->max('id');
                    $wrote = [];
                    [$answer] = $this->askInFull($verb, $this->hereAt($route, $numbers), self::FROM['ours'] + 1);
                    $changed = array_values(array_diff(array_unique($wrote), ['personal_access_tokens', 'audit_logs', 'cache', 'cache_locks', 'user_entity_permissions']));
                    $who = DB::table('audit_logs')->where('id', '>', $last)->pluck('user_id')->unique()->all();
                    DB::rollBack();

                    if ($answer->isSuccessful() && $changed !== []) {
                        $done[$route->uri().' '.$verb] = true;
                        in_array($person->id, $who, false) || $silent[$verb.' '.$route->uri()] = implode(', ', $changed);
                    }
                }
            }
        }

        self::assertSame([], $silent);
        self::assertGreaterThan(35, count($done), 'Too few addresses did anything, so this says little.');
    }
}
