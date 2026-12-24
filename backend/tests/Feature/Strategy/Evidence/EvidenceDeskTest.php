<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Evidence;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyEvidenceSighting;
use App\Models\StrategyProfileVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What a conclusion rests on is kept once, belongs to one company, and is read by whoever may read it. */
final class EvidenceDeskTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
    }

    #[Test]
    public function the_same_evidence_kept_twice_is_one_row_and_the_same_words_about_another_company_are_another(): void
    {
        [$first, $again] = [$this->keep($this->ours), $this->keep($this->ours)];
        $other = $this->keep($this->twoBooks);

        $this->assertSame($first->id, $again->id);
        $this->assertNotSame($first->id, $other->id);
        $this->assertSame($first->digest, $other->digest);
    }

    #[Test]
    public function evidence_a_reader_may_not_see_is_not_there_and_the_record_says_that_there_is_more(): void
    {
        $desk = app(EvidenceDesk::class);
        $record = $this->unattended($this->ours, function () use ($desk): StrategyProfileVersion {
            $version = StrategyProfileVersion::make($this->ours, [], $this->owner);
            $desk->attach($version, $this->keep($this->ours), EvidenceKind::SUPPORTS);
            $desk->attach($version, $this->keep($this->ours, 'The margin fell', [P::FINANCE_VIEW_PROFIT]), EvidenceKind::CONTRADICTS);

            return $version;
        });

        $read = $this->readingAs($this->insider, fn () => $desk->of($record, $this->insider));
        $this->assertCount(1, $read->rows);
        $this->assertTrue($read->withheld);
        $this->assertSame(EvidenceKind::SUPPORTS, $read->rows->first()->getAttribute('role'));

        // The rows themselves are held to it too, for a list that does not go through the desk.
        $this->assertSame(1, $this->readingAs($this->insider, static fn (): int => StrategyEvidence::query()->count()));

        $all = $this->userWith([P::STRATEGY_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT], [$this->books['ours']->id]);
        $read = $this->readingAs($all, fn () => $desk->of($record, $all));
        $this->assertCount(2, $read->rows);
        $this->assertFalse($read->withheld);
    }

    #[Test]
    public function evidence_of_one_company_is_never_put_to_a_record_of_another(): void
    {
        $record = $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [], $this->owner));
        $foreign = $this->keep($this->theirs);

        $this->expectException(LogicException::class);
        app(EvidenceDesk::class)->attach($record, $foreign, EvidenceKind::SUPPORTS);
    }

    #[Test]
    public function evidence_that_was_corrected_or_has_aged_is_told_beside_what_rests_on_it_and_the_parts_hear_of_it(): void
    {
        $heard = new class implements HearsOfAChange
        {
            /** @var list<array{int, Change}> */
            public array $told = [];

            public function changed(LegalEntity $company, Change $change): void
            {
                $this->told[] = [(int) $company->id, $change];
                throw new \RuntimeException('One part that fails keeps nobody else from hearing.');
            }
        };
        $second = clone $heard;
        $this->app->instance('first part', $heard);
        $this->app->instance('second part', $second);
        $this->app->tag(['first part', 'second part'], HearsOfAChange::class);

        $desk = app(EvidenceDesk::class);
        $record = $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [], $this->owner));
        $keep = fn (string $words, ?string $until = null, ?int $corrects = null): StrategyEvidence => $this->unattended($this->ours, fn () => $desk->keep($this->ours, new EvidenceDraft(
            EvidenceKind::STATEMENT, ['text' => $words, 'by' => $this->owner->id], Standing::OWNER_STATED, freshUntil: $until, supersedes: $corrects,
        )));
        $rows = [$keep('Two shops'), $keep('Open on Fridays', now()->subDays(3)->toDateString()), $keep('Since 2019', now()->addDays(9)->toDateString())];

        foreach ($rows as $one) {
            $this->unattended($this->ours, fn () => $desk->attach($record, $one, EvidenceKind::SUPPORTS));
        }

        $this->assertSame([], $heard->told);
        $keep('Three shops', corrects: (int) $rows[0]->id);

        $this->assertEquals(
            [$rows[0]->id => EvidenceDesk::CORRECTED, $rows[1]->id => EvidenceDesk::OUT_OF_DATE],
            $this->unattended($this->ours, fn () => $desk->staleUnder($record)),
        );
        $read = $this->readingAs($this->insider, fn () => $desk->of($record, $this->insider));
        $this->assertEqualsCanonicalizing([EvidenceDesk::CORRECTED, EvidenceDesk::OUT_OF_DATE, null], $read->rows->pluck('stale')->all());

        foreach ([$heard, $second] as $part) {
            $this->assertCount(1, $part->told);
            [$whose, $change] = $part->told[0];
            $this->assertSame([(int) $this->ours->id, Change::EVIDENCE, (int) $rows[0]->id, ['strategy_profile_versions']], [$whose, $change->kind, $change->recordId, $change->about]);
        }

        // Nobody is told of a company the center is off for.
        $this->turnFor($this->ours, false);
        $keep('Closed on Fridays', corrects: (int) $rows[1]->id);
        $this->assertCount(1, $heard->told);
        $this->assertSame([(int) $record->id], $this->unattended($this->ours, fn () => $desk->restingOn($this->ours, (int) $rows[1]->id, 'strategy_profile_versions')));
    }

    #[Test]
    public function what_is_seen_again_unchanged_holds_from_the_day_it_was_last_seen(): void
    {
        $this->travelTo('2027-06-20 09:00:00');
        $desk = app(EvidenceDesk::class);
        $seen = fn (string $day, ?string $until): StrategyEvidence => $this->unattended($this->ours, fn () => $desk->keep($this->ours, new EvidenceDraft(
            EvidenceKind::PUBLIC_OBSERVATION, ['observation_id' => 4], Standing::OBSERVED_PUBLIC, value: '25', currency: 'KWD', freshUntil: $until, observedAt: new \DateTimeImmutable($day),
        )));
        $first = $seen('2027-05-01', '2027-06-01');
        $record = $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [], $this->owner));
        $this->unattended($this->ours, fn () => $desk->attach($record, $first, EvidenceKind::SUPPORTS));
        $stands = fn (): array => $this->unattended($this->ours, fn () => [$desk->staleUnder($record), ...$desk->of($record, $this->owner)->rows
            ->map(static fn (StrategyEvidence $one): array => [$one->observed_at->toDateString(), $one->fresh_until?->toDateString(), $one->getAttribute('stale')])->all()]);

        $this->assertSame([[$first->id => EvidenceDesk::OUT_OF_DATE], ['2027-05-01', '2027-06-01', EvidenceDesk::OUT_OF_DATE]], $stands());

        $this->assertTrue($first->is($seen('2027-06-20', '2027-07-20')));
        $this->assertSame([[], ['2027-06-20', '2027-07-20', null]], $stands());

        // Seen again the same day, on a day before, or by somebody who knows no day: nothing is lost of what is known.
        $seen('2027-06-20', '2027-07-20');
        $seen('2027-05-10', '2027-06-10');
        $seen('2027-06-20', null);
        $this->assertSame([[], ['2027-06-20', '2027-07-20', null]], $stands());
        $this->assertSame(1, $this->unattended($this->ours, fn () => StrategyEvidenceSighting::query()->count()));

        $this->travelTo('2027-07-21 09:00:00');
        $this->assertSame([$first->id => EvidenceDesk::OUT_OF_DATE], $stands()[0]);
    }

    /** 25, then 30, then 25 again. */
    #[Test]
    public function what_was_corrected_back_again_holds_and_a_correction_stands_until_somebody_corrects_it(): void
    {
        $desk = app(EvidenceDesk::class);
        $priced = fn (string $value, ?int $corrects = null): StrategyEvidence => $this->unattended($this->ours, fn () => $desk->keep($this->ours, new EvidenceDraft(
            EvidenceKind::STATEMENT, ['text' => 'The price', 'by' => $this->owner->id], Standing::OWNER_STATED, value: $value, supersedes: $corrects,
        )));
        $stale = function (StrategyEvidence $one) use ($desk): ?string {
            $record = $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [], $this->owner));

            return $this->unattended($this->ours, function () use ($desk, $record, $one): ?string {
                $desk->attach($record, $one, EvidenceKind::SUPPORTS);

                return $desk->staleUnder($record)[$one->id] ?? null;
            });
        };

        $first = $priced('25');
        $second = $priced('30', (int) $first->id);
        $this->assertTrue($first->is($priced('25')));
        $this->assertSame([EvidenceDesk::CORRECTED, null], [$stale($first), $stale($second)]);

        $third = $priced('25', (int) $second->id);
        $this->assertSame([EvidenceDesk::CORRECTED, null], [$stale($second), $stale($third)]);
        $this->assertTrue($third->is($priced('25')));
    }

    #[Test]
    public function evidence_that_speaks_for_a_record_and_against_it_is_told_as_both(): void
    {
        $desk = app(EvidenceDesk::class);
        $record = $this->unattended($this->ours, function () use ($desk): StrategyProfileVersion {
            $version = StrategyProfileVersion::make($this->ours, [], $this->owner);
            $one = $this->keep($this->ours);

            foreach (EvidenceKind::ROLES as $role) {
                $desk->attach($version, $one, $role);
            }

            return $version;
        });

        $read = $this->readingAs($this->insider, fn () => $desk->of($record, $this->insider));
        $this->assertEqualsCanonicalizing(EvidenceKind::ROLES, $read->rows->pluck('role')->all());
        $this->assertFalse($read->withheld);
    }

    #[Test]
    public function a_row_that_asks_for_a_permission_nobody_has_heard_of_is_refused(): void
    {
        $this->expectException(LogicException::class);
        $this->keep($this->ours, 'Anything', ['finance.view_profitt']);
    }

    /** @param  list<string>  $needs */
    private function keep(LegalEntity $company, string $words = 'We sell in two countries', array $needs = []): StrategyEvidence
    {
        return $this->unattended($company, fn () => app(EvidenceDesk::class)->keep($company, new EvidenceDraft(
            EvidenceKind::STATEMENT, ['text' => $words, 'by' => $this->owner->id], Standing::OWNER_STATED, needs: $needs,
        )));
    }
}
