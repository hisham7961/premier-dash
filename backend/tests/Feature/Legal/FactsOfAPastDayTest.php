<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Intelligence\Audit\RelatedParty;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\FactRegister;
use App\Domain\Legal\Profile\Statement;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use App\Providers\Audit\RecordedRelatedParties;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * An answer about a past day rests on what held that day, though something else has followed it since. What
 * was recorded in error held on no day.
 */
final class FactsOfAPastDayTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private LegalEntity $entity;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->company);
        $this->owner = $this->userWith([], [], isOwner: true);
        app(LegalEntityContext::class)->resolve($this->owner);
    }

    #[Test]
    public function what_was_followed_since_held_until_then_and_what_was_wrong_never_did(): void
    {
        $held = fn (string $day): array => LegalEntityFact::query()->where('legal_entity_id', $this->entity->id)
            ->ofKind(LegalFactKey::EMPLOYEE_COUNT)->standingOn($day)->orderBy('id')->pluck('value')->pluck('count')->all();

        $this->recorded(LegalFactKey::EMPLOYEE_COUNT, ['count' => 10], '2026-01-01');
        $second = $this->recorded(LegalFactKey::EMPLOYEE_COUNT, ['count' => 14], '2026-09-01');
        self::assertSame([[10], [14]], [$held('2026-05-01'), $held('2026-10-01')]);

        $this->recorded(LegalFactKey::EMPLOYEE_COUNT, ['count' => 15], '2026-09-01', $second, 'It was read off last year\'s list');
        self::assertSame([[10], [15]], [$held('2026-05-01'), $held('2026-10-01')]);

        // Next month's figure is already on record, and today's is still today's.
        $this->recorded(LegalFactKey::EMPLOYEE_COUNT, ['count' => 20], '2027-02-01');
        self::assertSame([[15], [20]], [$held('2026-12-20'), $held('2027-02-01')]);
    }

    #[Test]
    public function a_proposal_somebody_answered_held_on_no_day(): void
    {
        $proposed = LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'value' => ['count' => 40],
            'provenance' => LegalFactKey::AI_PROPOSED, 'confidence' => '0.6000', 'effective_from' => '2026-01-01', 'recorded_at' => now(),
        ]);
        $answered = $this->recorded(LegalFactKey::EMPLOYEE_COUNT, ['count' => 12], '2026-01-01');
        $standing = fn (): array => LegalEntityFact::query()->standingOn('2026-06-01')->orderBy('id')->pluck('id')->all();
        self::assertSame([(int) $proposed->id, $answered], $standing());

        $proposed->forceFill(['superseded_by_id' => $answered])->save();
        self::assertSame([$answered], $standing());
    }

    #[Test]
    public function a_related_party_replaced_since_was_one_in_the_months_before_and_a_wrong_one_was_never(): void
    {
        $relations = fn (string $from, string $to): array => array_map(
            static fn (RelatedParty $party): ?string => $party->basis,
            app(RecordedRelatedParties::class)->of((int) $this->company->id, $from, $to) ?? [],
        );
        $party = static fn (string $relationship): array => ['name' => 'Example Holding', 'relationship' => $relationship, 'identifier' => 'ZZ-1'];

        $first = $this->recorded(LegalFactKey::RELATED_PARTY, $party('parent'), '2026-01-01');
        $second = $this->recorded(LegalFactKey::RELATED_PARTY, $party('sister'), '2026-09-01', $first);
        self::assertSame([['parent'], ['sister']], [$relations('2026-03-01', '2026-03-31'), $relations('2026-10-01', '2026-10-31')]);

        app(FactRegister::class)->withdraw((int) $this->entity->id, $second, 'It was another company', $this->owner);
        self::assertSame([['parent'], ['parent']], [$relations('2026-03-01', '2026-03-31'), $relations('2026-10-01', '2026-10-31')]);
    }

    /** @param  array<string, mixed>  $value */
    private function recorded(string $key, array $value, string $from, ?int $replaces = null, ?string $wrongBecause = null): int
    {
        [$fact, $problems] = app(FactRegister::class)->record(
            (int) $this->entity->id, $key, $value,
            new Statement($from, isCorrection: $wrongBecause !== null, reason: $wrongBecause), $this->owner, $replaces,
        );
        self::assertSame([], $problems);

        return (int) $fact->id;
    }
}
