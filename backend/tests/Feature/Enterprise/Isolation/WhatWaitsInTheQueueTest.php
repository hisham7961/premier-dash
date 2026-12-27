<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Isolation;

use App\Domain\Access\Permissions as P;
use App\Jobs\Enterprise\CarryAFile;
use App\Models\LegalEntity;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryCompany;
use Tests\TestCase;

/**
 * Work about what is connected that waits in a queue: for whom it is done when it is its turn, and what it reaches.
 *
 * The kinds of work are read from their folder, so one added tomorrow is tried tomorrow.
 */
final class WhatWaitsInTheQueueTest extends TestCase
{
    use FillsEveryCompany;
    use RefreshDatabase;

    /** What a kind of work calls whoever asked for it. */
    private const NAMES_A_PERSON = '/^by$|user|asked|person/i';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(static fn () => self::fail('Something was asked for outside.'));
        Queue::fake();
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheEnterpriseToEveryRight();
        array_map($this->fillCompany(...), ['ours', 'theirs']);
    }

    /** @return iterable<string, array{0: class-string}> */
    public static function kindsOfWork(): iterable
    {
        foreach (glob(__DIR__.'/../../../../app/Jobs/Enterprise/*.php') ?: [] as $file) {
            $kind = 'App\\Jobs\\Enterprise\\'.basename($file, '.php');

            if (class_exists($kind) && (new \ReflectionClass($kind))->isInstantiable()) {
                yield basename($file, '.php') => [$kind];
            }
        }
    }

    /** @param  class-string  $kind */
    #[Test]
    #[DataProvider('kindsOfWork')]
    public function work_that_names_the_records_of_another_company_reaches_none_of_them(string $kind): void
    {
        $theirs = self::rowsOf($this->theirs);

        for ($nth = 1; $nth <= self::FEW; $nth++) {
            $this->done($this->jobOf($kind, (int) $this->ours->id, self::FROM['theirs'] + $nth));
        }

        self::assertSame([], array_diff_assoc(self::rowsOf($this->theirs), $theirs));
    }

    /** @param  class-string  $kind */
    #[Test]
    #[DataProvider('kindsOfWork')]
    public function work_for_a_company_that_was_turned_off_meanwhile_takes_nothing_in_and_works_nothing_out(string $kind): void
    {
        $this->turnTheEnterprise(false, $this->ours);
        $before = self::rowsOf($this->ours);
        $states = [...self::statesOf('connect_deliveries', $this->ours), ...self::statesOf('fabric_event_turns', $this->ours)];

        for ($nth = 1; $nth <= self::FEW; $nth++) {
            $this->done($this->jobOf($kind, (int) $this->ours->id, self::FROM['ours'] + $nth));
        }

        // Where a reading, a file or a documentation is told that it ended is all that may be written.
        $changed = array_keys(array_diff_assoc(self::rowsOf($this->ours), $before));
        self::assertSame([], array_values(array_diff($changed, ['connect_runs', 'connect_imports', 'connect_proposals', 'connect_deliveries', 'fabric_event_turns'])));
        // What waits for its turn goes on waiting, or is let go of.
        self::assertSame([], array_diff([...self::statesOf('connect_deliveries', $this->ours), ...self::statesOf('fabric_event_turns', $this->ours)], $states, ['held_back', 'dropped']));
    }

    #[Test]
    public function a_file_somebody_gave_is_carried_on_only_while_they_may_still_give_one(): void
    {
        $kinds = [];

        foreach (self::kindsOfWork() as [$kind]) {
            foreach ((new \ReflectionMethod($kind, '__construct'))->getParameters() as $one) {
                preg_match(self::NAMES_A_PERSON, $one->getName()) === 1 && $kinds[] = $kind;
            }
        }

        self::assertSame([CarryAFile::class], $kinds, 'Another kind of work is given a person: it has to ask again whether they may, and be tried here.');
        $import = (int) DB::table('connect_imports')->where('legal_entity_id', $this->ours->id)->min('id');
        DB::table('connect_imports')->where('id', $import)->update(['state' => 'taking']);

        foreach ([
            fn () => $this->ofOne->permissionOverrides()->detach(DB::table('permissions')->where('key', P::ENTERPRISE_CONNECT)->pluck('id')->all()),
            fn () => $this->ofOne->companies()->detach(),
            fn () => $this->ofOne->forceFill(['is_active' => false])->save(),
        ] as $nth => $taken) {
            DB::beginTransaction();
            $taken();
            $before = self::rowsOf($this->ours);
            $this->done(new CarryAFile((int) $this->ours->id, $import, (int) $this->ofOne->id));
            $changed = array_keys(array_diff_assoc(self::rowsOf($this->ours), $before));
            self::assertSame(['connect_imports'], array_values(array_diff($changed, ['user_entity_permissions'])));
            self::assertStringContainsString('not_allowed_any_more', (string) json_encode(DB::table('connect_imports')->find($import)), "after {$nth}");
            DB::rollBack();
        }
    }

    /** @return list<string> */
    private static function statesOf(string $table, LegalEntity $company): array
    {
        return DB::table($table)->where('legal_entity_id', $company->id)->distinct()->pluck('state')->all();
    }

    private function done(object $job): void
    {
        DB::beginTransaction();

        try {
            $this->app->call([$job, 'handle']);
        } catch (ModelNotFoundException) {
            // It is not there for this company, and the work ends with that.
        }

        method_exists($job, 'failed') && $job->failed(new \RuntimeException('Cut off'));
        DB::commit();
    }

    /** With the number of a record in the place of every number it takes. */
    private function jobOf(string $kind, int $company, int $record): object
    {
        $given = [];

        foreach ((new \ReflectionMethod($kind, '__construct'))->getParameters() as $at => $one) {
            $given[$one->getName()] = match (true) {
                $at === 0 => $company,
                preg_match(self::NAMES_A_PERSON, $one->getName()) === 1 => (int) $this->insider->id,
                $one->getName() === 'days', $one->getName() === 'since' => null,
                $one->getName() === 'seen' => 1,
                $one->getName() === 'things', $one->getName() === 'kinds' => [],
                (string) $one->getType() === 'int' => $record,
                $one->getName() === 'process' => 'told:returns',
                $one->getName() === 'from' => '2027-05-01',
                $one->getName() === 'to' => '2027-05-31',
                $one->getName() === 'turn' => 'invented',
                default => self::fail($kind.' takes '.$one->getName().', and this test has none. Add one that means something.'),
            };
        }

        return new $kind(...$given);
    }
}
