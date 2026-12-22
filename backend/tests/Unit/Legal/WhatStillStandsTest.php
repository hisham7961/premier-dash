<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Monitoring\SourceHealth;
use App\Domain\Legal\Status\EvidenceStanding;
use App\Domain\Legal\Status\RuleStanding;
use App\Models\CountryPackVersion;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\TestCase;

/**
 * The last day a rule, a piece of evidence or a source may still be relied on, and the day after it.
 *
 * Being a day out here is a duty called met that is not, or a law asked about a time it was not in
 * force.
 */
final class WhatStillStandsTest extends TestCase
{
    use DecidesWithoutADatabase;

    /** @return iterable<string, array{0: string|null, 1: string|null, 2: string}> from, to, and how it stands for the first quarter */
    public static function rulesRoundAPeriod(): iterable
    {
        yield 'begins on the last day of the period' => ['2026-03-31', null, RuleStanding::IN_FORCE];
        yield 'begins the day after the period' => ['2026-04-01', null, RuleStanding::OUTSIDE_ITS_DATES];
        yield 'ends on the first day of the period' => ['2025-01-01', '2026-01-01', RuleStanding::IN_FORCE];
        yield 'ends the day before the period' => ['2025-01-01', '2025-12-31', RuleStanding::OUTSIDE_ITS_DATES];
        yield 'nobody said when it begins' => [null, null, RuleStanding::OUTSIDE_ITS_DATES];
    }

    #[Test]
    #[DataProvider('rulesRoundAPeriod')]
    public function a_rule_answers_for_a_period_it_was_in_force_in_even_for_a_day(?string $from, ?string $to, string $standing): void
    {
        $quarter = (new LegalObligation)->forceFill(['origin' => LegalObligation::DERIVED, 'period_start' => '2026-01-01', 'period_end' => '2026-03-31']);
        $in = static fn (string $status, ?string $withdrawnAt = null): string => RuleStanding::of(
            $quarter,
            (new LegalRuleVersion)->forceFill(['status' => $status, 'effective_from' => $from, 'effective_to' => $to])
                ->setRelation('packVersion', (new CountryPackVersion)->forceFill(['withdrawn_at' => $withdrawnAt])),
            '2026-12-20',
        );

        self::assertSame($standing, $in(LegalRuleVersion::ACTIVE));
        self::assertSame($standing, $in(LegalRuleVersion::SUPERSEDED), 'a version that was replaced still answers for its own time');
        self::assertSame(RuleStanding::NOT_APPROVED, $in(LegalRuleVersion::DRAFT), 'a draft answers for no time at all');
        self::assertSame(RuleStanding::NOT_APPROVED, $in(LegalRuleVersion::REVIEWED));
        self::assertSame(RuleStanding::WITHDRAWN, $in(LegalRuleVersion::ACTIVE, '2026-06-01 00:00:00'));
    }

    #[Test]
    public function evidence_proves_something_until_the_end_of_its_last_day(): void
    {
        $obligation = (new LegalObligation)->setRelation('determinedByVersion', null);
        $accepted = static fn (?string $validUntil): LegalObligationEvidence => (new LegalObligationEvidence)
            ->forceFill(['review_state' => LegalObligationEvidence::ACCEPTED, 'sha256' => null, 'valid_until' => $validUntil])
            ->setRelation('acceptedRuleVersion', null);

        self::assertSame(EvidenceStanding::STANDS, EvidenceStanding::of($accepted('2026-06-30'), $obligation, '2026-06-30'));
        self::assertSame(EvidenceStanding::EXPIRED, EvidenceStanding::of($accepted('2026-06-30'), $obligation, '2026-07-01'));
        self::assertSame(EvidenceStanding::STANDS, EvidenceStanding::of($accepted(null), $obligation, '2036-07-01'));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string, 2: bool}> the source, how it is, and whether what rests on it is warned about */
    public static function sources(): iterable
    {
        $read = ['fetch_allowed' => true, 'monitoring_state' => 'healthy', 'staleness_days' => 30];

        // It is nine in the morning of 20 December, and the source is to be read every thirty days.
        yield 'read thirty days ago to the minute' => [$read + ['last_succeeded_at' => '2026-11-20 09:00:00'], SourceHealth::CURRENT, false];
        yield 'read a minute before that' => [$read + ['last_succeeded_at' => '2026-11-20 08:59:00'], SourceHealth::OVERDUE, true];
        yield 'to be read every so often, and nobody said how often' => [['staleness_days' => null, 'last_succeeded_at' => '2020-01-01 09:00:00'] + $read, SourceHealth::CURRENT, false];
        yield 'watched, and never read' => [$read + ['last_succeeded_at' => null], SourceHealth::NEVER_READ, false];
        // Read this morning by a person and watched by nobody: that is no news that nothing changed.
        yield 'watched by nobody' => [['fetch_allowed' => false, 'monitoring_state' => 'not_monitored', 'staleness_days' => 30, 'last_succeeded_at' => '2026-12-20 08:00:00'], SourceHealth::NOT_WATCHED, false];
        yield 'out of reach since this morning' => [['monitoring_state' => 'unreachable'] + $read + ['last_succeeded_at' => '2026-12-20 08:00:00'], SourceHealth::OUT_OF_REACH, true];
        yield 'withdrawn by its publisher' => [['monitoring_state' => 'withdrawn'] + $read + ['last_succeeded_at' => '2026-12-20 08:00:00'], SourceHealth::WITHDRAWN, true];
    }

    /** @param  array<string, mixed>  $source */
    #[Test]
    #[DataProvider('sources')]
    public function a_source_past_its_age_is_not_called_current(array $source, string $health, bool $isWarnedAbout): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00'));
        $source = (new LegalSource)->forceFill($source);

        self::assertSame($health, SourceHealth::of($source));
        self::assertSame($isWarnedAbout, SourceHealth::isStale($source));
    }
}
