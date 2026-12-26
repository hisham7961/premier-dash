<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Isolation;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryOffice;
use Tests\TestCase;

/**
 * What was answered, written, told or counted before a right was taken away: asked for again it is gone, whichever
 * right it was and wherever it was kept.
 */
final class WhatIsKeptAndRepeatedTest extends TestCase
{
    use FillsEveryOffice;
    use RefreshDatabase;

    private const WORD = 'Zanjabil';

    /** Every address of the center that writes a file. */
    private const WRITTEN_AT = ['costs/files' => ['format' => 'csv', 'by' => 'deployment'], 'results/{result}/files' => ['format' => 'csv', 'part' => 'all']];

    /** Nobody loses a right by it: what was handed over before stays with whoever the office is open to. */
    private const RESTS = ['the office, turned off' => true, 'the center, turned off' => true];

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        Storage::fake(ReportExport::disk());
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheOffices();
        $this->reader = $this->holds('ours', 'gulf', 'riyadh');
    }

    /** @return array<string, Closure(): mixed> what is taken away, by its name. Each closes the whole office. */
    private function takings(WorkforceOffice $office): array
    {
        $right = static fn (string $one): int => (int) DB::table('permissions')->where('key', $one)->value('id');

        return [
            'one of the two sets of books' => fn () => $this->reader->companies()->detach($this->books['riyadh']->id),
            'the right to the center' => fn () => $this->reader->permissionOverrides()->detach($right(Permissions::WORKFORCE_VIEW)),
            ...($office->isOfAGroup() ? [
                'one company of the group' => fn () => $this->reader->companies()->detach($this->books['ours']->id),
                'the right to the office of a group' => fn () => $this->reader->permissionOverrides()->detach($right(Permissions::WORKFORCE_VIEW_GROUP)),
                'the right to add companies up' => fn () => $this->reader->permissionOverrides()->detach($right(Permissions::REPORTS_VIEW_COMBINED)),
            ] : []),
            'the office, turned off' => fn () => $this->putOffice($office->refresh(), WorkforceOffice::OFF),
            'the center, turned off' => fn () => $this->turnTheWorkforce(false),
            'the account' => fn () => $this->reader->forceFill(['is_active' => false])->save(),
        ];
    }

    /**
     * @param  Closure(): mixed  $asks
     * @return array<string, mixed> what it answers after each of them was taken away, and given back again
     */
    private function afterEach(WorkforceOffice $office, Closure $asks): array
    {
        $said = [];

        foreach ($this->takings($office) as $what => $taken) {
            DB::beginTransaction();
            $taken();
            $said[$what] = $asks();
            DB::rollBack();
            $this->reader->refresh();
            // The switch of the center is kept beside the database.
            $this->turnTheWorkforce(true);
        }

        return $said;
    }

    /** @return iterable<string, array{0: string}> */
    public static function offices(): iterable
    {
        yield 'an office of a company with two sets of books' => ['twoBooksOffice'];
        yield 'the office of a group' => ['groupOffice'];
    }

    #[Test]
    #[DataProvider('offices')]
    public function every_page_that_was_open_a_moment_ago_is_closed_with_any_of_the_rights_it_rests_on(string $which): void
    {
        $office = $this->{$which};
        $this->fillOffice($office, 100_000, $this->reader, self::WORD);
        $this->signIn($this->reader);
        $pages = [];

        foreach (self::addressesOf('offices/{office}/', 'workforce') as [$verb, , $route, $names]) {
            $address = $verb !== 'GET' ? '' : self::at($route, array_replace(array_fill_keys($names, 100_001), ['number' => 1, 'user' => (int) $this->reader->id, 'office' => (int) $office->id, 'who' => 'd100001']));

            if ($address !== '' && $this->ask('GET', $address)->status() === 200) {
                $pages[] = $address;
            }
        }

        $open = $this->afterEach($office, function () use ($pages): array {
            return array_values(array_filter($pages, function (string $page): bool {
                $answer = $this->ask('GET', $page);

                return ! in_array($answer->status(), [401, 403, 404], true) || str_contains((string) $answer->getContent(), self::WORD) || str_contains((string) $answer->getContent(), 'Harbour');
            }));
        });

        $this->assertSame([], array_filter($open));
        $this->assertGreaterThan(90, count($pages));
    }

    #[Test]
    #[DataProvider('offices')]
    public function a_notice_that_waits_is_gone_with_any_of_the_rights_and_the_count_with_it(string $which): void
    {
        $office = $this->{$which};
        $this->tellOf($office, self::WORD);
        $this->signIn($this->reader);
        $kinds = count(self::noticesOfTheWorkforce());
        $told = function (): array {
            $answer = $this->ask('GET', '/api/v1/notifications?companies=all');

            return $answer->status() === 200 ? [(int) $answer->json('meta.total'), (int) $answer->json('meta.unread'), str_contains((string) $answer->getContent(), self::WORD)] : [0, 0, false];
        };

        $this->assertSame([$kinds, $kinds, true], $told());
        // What was told of an office before it was turned off stays with whoever it is open to, as its trail does.
        $left = array_diff_key($this->afterEach($office, $told), self::RESTS);
        $this->assertSame(array_fill_keys(array_keys($left), [0, 0, false]), $left);
        $this->assertSame([$kinds, $kinds, true], $told());
    }

    #[Test]
    public function every_address_of_the_center_that_writes_a_file_is_known_here(): void
    {
        $writes = [];

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/workforce/') && array_filter($route->gatherMiddleware(), static fn (mixed $one): bool => is_string($one) && preg_match('/export|'.preg_quote(Permissions::REPORTS_EXPORT, '/').'/', $one) === 1) !== []) {
                $writes[] = substr($route->uri(), strlen('api/v1/workforce/offices/{office}/'));
            }
        }

        $this->assertEqualsCanonicalizing(array_keys(self::WRITTEN_AT), $writes);
    }

    #[Test]
    #[DataProvider('offices')]
    public function a_file_is_handed_out_only_while_its_reader_holds_everything_it_was_written_with(string $which): void
    {
        $office = $this->{$which};
        $this->fillOffice($office, 100_000, $this->reader, self::WORD);
        // A result that may leave as a file is one that counts.
        $this->pastTheDoors(static fn () => WorkforceDeliverable::query()->whateverItNeeds()->whereKey(100_001)->update(['state' => WorkforceDeliverable::PASSED, 'checked_at' => now(), 'settled_at' => now()]));
        $this->signIn($this->reader);

        foreach (self::WRITTEN_AT as $at => $asks) {
            $made = $this->ask('POST', '/api/v1/workforce/offices/'.$office->id.'/'.str_replace('{result}', '100001', $at), $asks);
            $this->assertSame(201, $made->status(), $at.' '.mb_substr((string) $made->getContent(), 0, 300));
            $file = '/api/v1/exports/download/'.ReportExport::query()->latest('id')->value('download_token');
            $this->ask('GET', $file)->assertOk();

            // A file its reader has already been given is theirs for its short while when the office rests, as a notice is.
            $given = array_diff_key($this->afterEach($office, fn (): bool => in_array($this->ask('GET', $file)->getStatusCode(), [401, 403, 404], true)), self::RESTS);
            $this->assertSame(array_fill_keys(array_keys($given), true), $given, $at);
        }
    }

    #[Test]
    public function what_happened_since_is_told_by_what_the_reader_may_see_now_whatever_number_was_seen_before(): void
    {
        $office = $this->groupOffice;
        $this->fillOffice($office, 100_000, $this->reader, self::WORD);
        $this->signIn($this->reader);
        $picture = $this->ask('GET', '/api/v1/workforce/offices/'.$office->id.'/now')->assertOk()->json('data');
        $since = '/api/v1/workforce/offices/'.$office->id.'/events?'.http_build_query(['after' => $picture['seq'], 'known' => $picture['known']]);
        $this->ask('GET', $since)->assertOk()->assertJsonPath('data.resync', false);

        $closed = $this->afterEach($office, fn (): bool => in_array($this->ask('GET', $since)->status(), [401, 403, 404], true));
        $this->assertSame(array_fill_keys(array_keys($closed), true), $closed);

        // The mark of a picture is of its reader and its office: to anybody else, and anywhere else, it says nothing.
        $here = fn (WorkforceOffice $one): string => '/api/v1/workforce/offices/'.$one->id.'/events?'.http_build_query(['after' => $picture['seq'], 'known' => $picture['known']]);
        $this->ask('GET', $here($this->oursOffice))->assertOk()->assertJsonPath('data.resync', true);
        $this->signIn($this->insider);
        $this->ask('GET', $here($office))->assertOk()->assertJsonPath('data.resync', true);
    }

    /** Every kind of event there is, told in the office of somebody else and in a sister office. */
    #[Test]
    public function an_event_of_another_office_is_no_event_here_and_moves_no_number(): void
    {
        $this->fillOffice($this->oursOffice, 100_000, $this->reader);
        $this->signIn($this->reader);
        $picture = $this->ask('GET', '/api/v1/workforce/offices/'.$this->oursOffice->id.'/now')->assertOk()->json('data');
        $since = '/api/v1/workforce/offices/'.$this->oursOffice->id.'/events?'.http_build_query(['after' => $picture['seq'], 'known' => $picture['known']]);
        $before = $this->ask('GET', $since)->assertOk()->json();

        foreach ([$this->theirsOffice, $this->twoBooksOffice, $this->groupOffice] as $other) {
            $this->pastTheDoors(function () use ($other): void {
                foreach (EventType::cases() as $type) {
                    DB::transaction(fn () => app(OfficeEvents::class)->tell($other, new OfficeEvent($type, Actor::person($this->owner), facts: [])));
                }
            });
        }

        $this->assertSame($before, $this->ask('GET', $since)->assertOk()->json());
        $this->assertGreaterThan(20, count(EventType::cases()));
    }

    /** Where something is kept beside the database, and what keeps one reader's from another. */
    private const KEPT = [
        'Academy/Place/TakenBack.php' => 'nothing: a place of practice has a store of its own, which goes with it',
        'Office/Projection.php' => 'by office, reader, what of the house and the rights it stood on, and a mark of the picture itself',
        'Office/Seats.php' => 'by office: that its seats were made up a moment ago, yes or no',
        'Quality/Auditing.php' => 'by office: up to when its results were looked through',
        'Tower/HealthOfRunning.php' => 'when each round of the clock went, of no office',
    ];

    #[Test]
    public function everything_that_is_kept_beside_the_database_is_known_here(): void
    {
        $keeps = [];
        $root = app_path('Domain/Workforce');

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            preg_match('/\bCache::|\bcache\(|Illuminate\\\\Contracts\\\\Cache/', (string) file_get_contents((string) $file)) === 1 && $keeps[] = substr((string) $file, strlen($root) + 1);
        }

        $this->assertEqualsCanonicalizing(array_keys(self::KEPT), $keeps);
    }
}
