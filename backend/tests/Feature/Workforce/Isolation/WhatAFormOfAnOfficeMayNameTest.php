<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Isolation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryOffice;
use Tests\TestCase;

/** The numbers a form or a filter of the center takes, one after the other, with a record of another office in each. */
final class WhatAFormOfAnOfficeMayNameTest extends TestCase
{
    use FillsEveryOffice;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        // The clock stands still: what is looked at once a second or once a minute is asked for in no answer and not in another.
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheOffices();
    }

    #[Test]
    public function the_number_of_another_offices_record_says_no_more_in_a_form_or_a_filter_than_one_that_never_was(): void
    {
        $this->fillOffice($this->oursOffice, 100_000, $this->owner);
        $this->fillOffice($this->theirsOffice, 200_000, $this->owner);
        $this->signIn($this->owner);
        $theirs = self::rowsOfOffice($this->theirsOffice);
        $told = [];
        $sent = 0;

        foreach (self::addressesOf('offices/{office}/', 'workforce') as [$verb, , $route, $names]) {
            foreach (self::fewOf(array_values(array_diff($names, ['office'])), 100_000) as $numbers) {
                $numbers = array_replace($numbers, array_intersect_key(['user' => (int) $this->insider->id, 'number' => isset(self::wordsIn($route)['what']) ? 100_001 : 1], $numbers));
                $address = self::at($route, $numbers + ['office' => (int) $this->oursOffice->id, 'who' => 'd100001']);
                DB::beginTransaction();
                [$answer, $body, $fields] = $this->askInFull($verb, $address, 100_001);
                DB::rollBack();

                if ($answer->status() !== 404) {
                    break;
                }
            }

            $answer->status() < 500 || $told[] = $verb.' '.$route->uri().' breaks: '.mb_substr((string) $answer->getContent(), 0, 600);

            foreach ($fields as $field) {
                $said = [];

                foreach ([200_001, self::NEVER] as $number) {
                    $with = $body;
                    str_ends_with($field, '.*') ? Arr::set($with, substr($field, 0, -2), [$number]) : Arr::set($with, str_replace('*', '0', $field), $number);
                    DB::beginTransaction();
                    $answer = $this->asked($verb, $address, $with);
                    $said[] = $answer->status().' '.preg_replace('/\d+/', '#', (string) $answer->getContent());
                    $changed = array_keys(array_diff_assoc(self::rowsOfOffice($this->theirsOffice), $theirs));
                    DB::rollBack();
                    $sent++;
                    $changed === [] || $told[] = $verb.' '.$address.' changes '.implode(', ', $changed).' of theirs by '.$field;
                }

                $said[0] === $said[1] || $told[] = $verb.' '.$address.' tells by '.$field.': '.mb_substr($said[0], 0, 160).' and not '.mb_substr($said[1], 0, 160);
            }
        }

        $this->assertSame([], $told);
        $this->assertGreaterThan(200, $sent);
    }
}
