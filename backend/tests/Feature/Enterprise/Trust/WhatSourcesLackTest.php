<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Trust;

use App\Domain\Fabric\Contracts\Agreement;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\SaysWhatAgrees;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Quality\Checks\CasesWithoutEvidence;
use App\Domain\Quality\Checks\FactsWithoutAnApprovedSource;
use App\Domain\Quality\Checks\HolesInReadings;
use App\Domain\Quality\Checks\ReadingsThatStand;
use App\Domain\Quality\Checks\RecordsThatContradict;
use App\Domain\Quality\Checks\RowsNotUsed;
use App\Domain\Quality\Checks\SourcesThatChanged;
use App\Domain\Quality\Checks\SourcesWithoutACompany;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Quality\QualityScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\TrustWorld;
use Tests\TestCase;

/** The quality page says of connected sources what the pages of trust say, with who answers for it, what was expected and where it is mended. */
final class WhatSourcesLackTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;
    use TrustWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-05-21 09:00', 'UTC'));
        $this->openTheTrust();
        $this->sold('store', ['1' => ['2026-05-04', '10']]);
        $this->sold('store', ['1' => ['2026-05-04', '12']]);
        $at = static fn (string $day): CarbonImmutable => CarbonImmutable::parse($day, 'UTC');
        $this->readings(
            new Covered((int) $this->at['store']->id, 'orders', Covered::HOLES, $at('2026-01-01'), $at('2026-05-21'), [], $at('2026-05-21'), $at('2026-05-21'), $at('2026-05-21'), 60, 3, 60),
            new Covered((int) $this->at['gateway']->id, 'charges', Covered::HALTED, $at('2026-01-01'), $at('2026-05-01'), [], $at('2026-05-01'), $at('2026-05-01'), $at('2026-05-01'), 1728000, 0, 60),
        );
    }

    #[Test]
    public function each_lack_is_counted_with_whose_it_is_and_the_way_to_mend_it(): void
    {
        $found = $this->found($this->insider);
        $counted = array_map(static fn (Finding $one): ?int => $one->evidence['found'] ?? null, $found);
        $this->assertSame(['sources_standing' => 1, 'sources_holes' => 1, 'sources_refused' => 3, 'sources_conflicts' => 1], array_intersect_key($counted, array_flip(['sources_standing', 'sources_holes', 'sources_refused', 'sources_conflicts'])));
        $this->assertSame([Finding::WARNING, 0, '/enterprise/questions?entity='.$this->ours->id], [$found['sources_conflicts']->state, $found['sources_conflicts']->evidence['expected'], $found['sources_conflicts']->link]);
        $this->assertSame('/enterprise/integrations?entity='.$this->ours->id, $found['sources_standing']->link);
        $this->assertStringContainsString('Answers for it: whoever may connect sources.', $found['sources_standing']->detail['en']);
        $this->assertStringContainsString('المسؤول: من يحق له ربط الحسابات والمصادر.', $found['sources_standing']->detail['ar']);
        $this->assertStringContainsString((string) $this->ours->displayName('en'), $found['sources_standing']->title['en']);
        // It is done where it leads to, never here.
        $this->assertSame([false], array_values(array_unique(array_map(static fn (Finding $one): bool => $one->retryAvailable, $found))));
    }

    /** Who matches records does not say it yet: not known is told as that and never as nothing. */
    #[Test]
    public function what_nobody_counted_is_not_known_and_never_clean(): void
    {
        $this->assertSame(Finding::UNKNOWN, $this->found($this->insider)['sources_no_evidence']->state);
        $this->app->instance(SaysWhatAgrees::class, new class implements SaysWhatAgrees
        {
            public function of(int $company, string $dataset, ?Span $days = null): ?Agreement
            {
                return null;
            }

            public function withoutEvidence(int $company): ?int
            {
                return 2;
            }
        });
        $this->app->forgetScopedInstances();
        $this->assertSame(2, $this->found($this->insider)['sources_no_evidence']->evidence['found']);
    }

    #[Test]
    public function nobody_is_told_of_the_company_of_another_nor_without_the_right(): void
    {
        $named = json_encode(array_values($this->found($this->stranger)), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString((string) $this->ours->displayName('en'), (string) $named);
        $this->app->forgetScopedInstances();
        $page = fn (string ...$more): string => (string) $this->actingAs($this->userWith(['strategy.view', 'enterprise.view', 'admin.view', 'admin.view_sync_health', ...$more], [$this->books['ours']->id]))->getJson('/api/v1/admin/data-quality')->assertOk()->getContent();
        $this->assertStringNotContainsString('sources_conflicts', $page());
        $this->app->forgetScopedInstances();
        $this->assertStringContainsString('sources_conflicts', $page('enterprise.view_trust'));
    }

    /** @return array<string, Finding> by check, the first one of each */
    private function found(User $reader): array
    {
        $scope = QualityScope::of($reader, [(int) $this->books['ours']->id, (int) $this->books['theirs']->id]);
        $found = [];

        foreach ([new SourcesWithoutACompany, new ReadingsThatStand, new HolesInReadings, new RowsNotUsed, new RecordsThatContradict, new FactsWithoutAnApprovedSource, new SourcesThatChanged, new CasesWithoutEvidence] as $check) {
            $this->assertSame($check::class, QualityRegistry::find($check->key()) === null ? null : QualityRegistry::find($check->key())::class);
            $found[$check->key()] = $check->run($scope)[0];
        }

        return $found;
    }
}
