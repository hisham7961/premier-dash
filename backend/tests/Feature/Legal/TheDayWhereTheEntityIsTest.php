<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\DocumentExpiry;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * Half past midnight in Dubai is half past eleven in the evening in Kuwait, and the server still has the
 * day before. Whatever ends, falls late or has not come yet is counted where the entity is.
 */
final class TheDayWhereTheEntityIsTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;

    private LegalEntity $kuwait;

    private LegalEntity $dubai;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-22 20:30:00', 'UTC'));
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $place = static fn (string $code, string $country, string $zone): int => (int) Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $country, 'name' => "Example {$code}", 'name_ar' => "مثال {$code}",
            'timezone' => $zone, 'coverage_status' => 'active',
        ])->id;
        $this->kuwait = $this->legalEntity($first, ['jurisdiction_id' => $place('KW-X', 'KW', 'Asia/Kuwait')]);
        $this->dubai = $this->legalEntity($second, ['jurisdiction_id' => $place('AE-X', 'AE', 'Asia/Dubai')]);
        $this->owner = $this->userWith([], [], isOwner: true);
        app(LegalEntityContext::class)->resolve($this->owner);
    }

    #[Test]
    public function a_paper_that_ends_today_has_lapsed_where_it_is_already_tomorrow(): void
    {
        self::assertSame(['2026-12-22', '2026-12-23'], [app(EntityClock::class)->date($this->kuwait)->toDateString(), app(EntityClock::class)->date($this->dubai)->toDateString()]);

        foreach ([$this->kuwait, $this->dubai] as $entity) {
            LegalDocument::query()->create([
                'legal_entity_id' => $entity->id, 'classification' => 'commercial_licence', 'title' => 'Example licence', 'title_ar' => 'رخصة مثال',
                'expires_on' => '2026-12-22', 'expiry_provenance' => 'observed',
            ]);
        }

        $expiry = new DocumentExpiry;
        $stands = LegalDocument::query()->orderBy('id')->get()->map(static fn (LegalDocument $paper): string => (string) $expiry->of($paper)['position'])->all();

        self::assertSame([DocumentExpiry::LAPSING, DocumentExpiry::LAPSED], $stands);
        // The list that is asked for the lapsed ones brings what its rows say.
        self::assertSame([(int) $this->dubai->id], $expiry->standing(LegalDocument::query(), DocumentExpiry::LAPSED)->pluck('legal_entity_id')->all());
        self::assertSame([(int) $this->kuwait->id], $expiry->standing(LegalDocument::query(), DocumentExpiry::LAPSING)->pluck('legal_entity_id')->all());
    }

    #[Test]
    public function what_was_due_today_is_late_only_where_today_is_over(): void
    {
        $late = static fn (LegalEntity $entity): bool => LegalRisk::query()->make([
            'legal_entity_id' => $entity->id, 'remediation_state' => RiskVocabulary::OPEN, 'statutory_deadline' => '2026-12-22',
        ])->isOverdue();

        self::assertSame([false, true], [$late($this->kuwait), $late($this->dubai)]);
    }

    #[Test]
    public function a_day_that_has_begun_where_the_entity_is_is_not_a_day_to_come(): void
    {
        $clock = app(EntityClock::class);

        self::assertSame([true, false], [$clock->isYetToCome($this->kuwait, '2026-12-23'), $clock->isYetToCome($this->dubai, '2026-12-23')]);
        self::assertTrue($clock->isYetToCome($this->dubai, '2026-12-24'));
    }
}
