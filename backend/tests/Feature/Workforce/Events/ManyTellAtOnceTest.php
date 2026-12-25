<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Events;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOfficeMember;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** Five processes write into one office at once, some of them for nothing: the numbers have no gap and no double. */
final class ManyTellAtOnceTest extends TestCase
{
    use WorkersOfTheirOwn;

    private const EACH = 20;

    #[Test]
    public function the_numbers_of_an_office_have_no_gap_and_no_double_under_parallel_writes(): void
    {
        $user = User::factory()->create();
        $company = LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Rosalie Trading', 'country_code' => 'KW', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft', 'created_by' => $user->id]);
        $office = app(OfficeContext::class)->upkeep(static function () use ($company): WorkforceOffice {
            $office = WorkforceOffice::query()->create(['kind' => 'company', 'legal_entity_id' => $company->id, 'companies_count' => 1]);
            WorkforceOfficeMember::query()->create(['office_id' => $office->id, 'legal_entity_id' => $company->id]);

            return $office;
        });

        $said = $this->atOnce(self::class, array_fill(0, 5, [(string) $office->id]));

        // Of twenty each, every fourth was taken back: five times fifteen stand.
        $this->assertSame([15, 15, 15, 15, 15], array_column($said, 'told'));
        $this->assertSame(range(1, 75), DB::table('workforce_events')->where('office_id', $office->id)->orderBy('seq')->pluck('seq')->all());
        $this->assertSame(75, (int) DB::table('workforce_offices')->where('id', $office->id)->value('last_seq'));
    }

    /** @return array{told: int} */
    public static function work(string ...$with): array
    {
        $office = app(OfficeContext::class)->upkeep(static fn (): WorkforceOffice => WorkforceOffice::query()->findOrFail((int) $with[0]));
        $told = 0;

        for ($i = 1; $i <= self::EACH; $i++) {
            try {
                DB::transaction(static function () use ($office, $i): void {
                    app(OfficeEvents::class)->tell($office, new OfficeEvent(EventType::ScheduleMissed, Actor::platform(), facts: ['slot' => 'n'.$i]));

                    if ($i % 4 === 0) {
                        throw new RuntimeException('Invented');
                    }
                });
                $told++;
            } catch (RuntimeException) {
            }
        }

        return ['told' => $told];
    }
}
