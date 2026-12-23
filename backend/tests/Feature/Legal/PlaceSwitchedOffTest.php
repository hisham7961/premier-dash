<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\JurisdictionRegistry;
use App\Domain\Legal\Obligations\NotWorkedOut;
use App\Domain\Legal\Status\UncoveredRegister;
use App\Jobs\ReevaluateLegalEntity;
use App\Models\AuditLog;
use App\Models\Jurisdiction;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LegalRuleHarness;
use Tests\TestCase;

/**
 * A place somebody switched off brings nobody a new duty, and that is said wherever a duty would have
 * been expected. Nothing it brought before is lost.
 *
 * The law is invented and says so.
 */
final class PlaceSwitchedOffTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->entity();
        $this->activeFilingRule(['always' => true]);
    }

    private function switchOff(Jurisdiction $place): void
    {
        [, $problems] = app(JurisdictionRegistry::class)->update(
            $place,
            ['is_active' => false, 'switched_off_because' => 'Nobody here reads its law yet.'],
            $this->curator(),
        );

        self::assertSame([], $problems);
    }

    #[Test]
    public function its_rules_bring_no_duty_and_the_walk_says_it_was_passed_over(): void
    {
        $this->switchOff($this->jurisdiction());

        $walk = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(0, $walk['recorded']);
        self::assertSame(0, $this->obligations()->count());
        self::assertContains(
            ['rule' => '', 'jurisdiction_id' => (int) $this->jurisdiction()->id, 'reason' => NotWorkedOut::SWITCHED_OFF],
            $walk['declined'],
        );
        // Nothing owed is not nothing to owe: every subject there counts as one nobody has spoken for.
        self::assertSame(0, app(UncoveredRegister::class)->subjectsSpokenFor([(int) $this->jurisdiction()->id], '2026-12-20')[(int) $this->jurisdiction()->id]);
    }

    #[Test]
    public function what_it_brought_before_stays_and_no_later_period_joins_it(): void
    {
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        $before = $this->only();
        $this->switchOff($this->jurisdiction());

        $this->engine()->evaluateEntity($this->entity(), CarbonImmutable::parse('2027-02-10'));

        self::assertSame([(int) $before->id], $this->obligations()->pluck('id')->map(intval(...))->all());
    }

    #[Test]
    public function a_place_inside_it_is_off_with_it(): void
    {
        $inside = $this->subJurisdiction();
        $this->switchOff($this->jurisdiction());

        self::assertEqualsCanonicalizing([(int) $this->jurisdiction()->id, (int) $inside->id], Jurisdiction::idsSwitchedOff());
        self::assertTrue($inside->fresh()?->switchedOffWith()?->is($this->jurisdiction()));
        self::assertSame([], Jurisdiction::query()->inUse()->whereKey([$this->jurisdiction()->id, $inside->id])->get()->all());
    }

    #[Test]
    public function it_takes_a_permission_and_a_reason_and_leaves_both_on_the_trail(): void
    {
        $address = "/api/v1/legal/jurisdictions/{$this->jurisdiction()->id}";

        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->patchJson($address, ['is_active' => false, 'switched_off_because' => 'Because'])
            ->assertForbidden();
        $this->actingAs($this->curator())
            ->patchJson($address, ['is_active' => false])
            ->assertUnprocessable();
        self::assertTrue($this->jurisdiction()->is_active);

        $this->actingAs($this->curator())
            ->patchJson($address, ['is_active' => false, 'switched_off_because' => 'Nobody here reads its law yet.'])
            ->assertOk()
            ->assertJsonPath('data.switched_off.because', 'Nobody here reads its law yet.')
            ->assertJsonPath('data.switched_off.by', $this->curator()->name);

        self::assertSame(1, AuditLog::query()->where('action', 'legal.jurisdiction.switched_off')->count());
    }

    #[Test]
    public function switched_on_again_the_companies_there_are_gone_through_once_more(): void
    {
        $this->switchOff($this->jurisdiction());
        Queue::fake([ReevaluateLegalEntity::class]);

        $this->actingAs($this->curator())
            ->patchJson("/api/v1/legal/jurisdictions/{$this->jurisdiction()->id}", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.switched_off', null)
            ->assertJsonPath('meta.entities_asked_again', 1);

        Queue::assertPushed(ReevaluateLegalEntity::class, 1);
        self::assertNull($this->jurisdiction()->switched_off_because);
    }
}
