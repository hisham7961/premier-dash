<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\Page;
use App\Domain\Navigation\PageAccess;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\StrategyCompany;
use App\Models\StrategyProfileVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** The center is off until somebody turns it on, for everybody and then company by company. */
final class StrategySwitchTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private const SWITCH = '/api/v1/strategy/center/switch';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_ADMINISTER]);
    }

    #[Test]
    public function it_is_off_for_an_installation_and_for_a_company_nobody_has_turned_it_on_for(): void
    {
        StrategyCompany::query()->withoutLegalEntityScope()->delete();
        $this->assertFalse($this->switch()->isOnFor($this->ours));

        $this->turnFor($this->ours, true);
        AppSetting::query()->where('key', 'strategy.center')->delete();
        cache()->flush();

        $this->assertFalse($this->switch()->isOn());
        $this->assertFalse($this->switch()->isOnFor($this->ours));
        $this->assertFalse($this->switch()->worksFor($this->ours));
        $this->assertSame([], $this->switch()->among([$this->ours->id]));
    }

    #[Test]
    public function turning_it_on_or_off_takes_the_permission_and_a_password(): void
    {
        $reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $one = "/api/v1/strategy/center/companies/{$this->ours->id}/switch";

        foreach ([self::SWITCH, $one] as $address) {
            $this->callAs($reader, 'PUT', $address, ['on' => false])->assertForbidden();
            $this->callAs($this->insider, 'PUT', $address, ['on' => false], freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        }

        $this->assertTrue($this->switch()->isOnFor($this->ours));
        $this->callAs($this->insider, 'PUT', $one, ['on' => false, 'reason' => 'The season is over'])->assertOk();
        $this->assertFalse($this->switch()->isOnFor($this->ours));
        $this->assertTrue($this->switch()->isOnFor($this->twoBooks));
    }

    #[Test]
    public function a_company_is_turned_on_at_its_own_address_while_it_is_off_and_only_once_the_center_is_on(): void
    {
        $this->turnFor($this->ours, false);
        $this->turnTheCenter(false);
        $one = "/api/v1/strategy/center/companies/{$this->ours->id}/switch";

        $this->callAs($this->insider, 'PUT', $one, ['on' => true])->assertStatus(422)->assertJsonPath('problems', ['center_is_off']);
        $this->callAs($this->insider, 'PUT', self::SWITCH, ['on' => true])->assertOk();
        $this->callAs($this->insider, 'PUT', $one, ['on' => true])->assertOk();

        $this->assertTrue($this->switch()->isOnFor($this->ours));
    }

    #[Test]
    public function a_strangers_company_and_one_held_in_part_are_not_turned_whatever_was_sent(): void
    {
        $this->callAs($this->insider, 'PUT', "/api/v1/strategy/center/companies/{$this->theirs->id}/switch", ['on' => 'nonsense'])->assertNotFound();

        $half = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_ADMINISTER], [$this->books['gulf']->id]);
        $this->callAs($half, 'PUT', "/api/v1/strategy/center/companies/{$this->twoBooks->id}/switch", ['on' => false])
            ->assertForbidden()->assertJsonPath('error', 'part_of_the_books');

        $this->assertSame(['not_permitted'], $this->switch()->turn($this->theirs, false, $this->insider));
        $this->assertTrue($this->switch()->isOnFor($this->theirs));
        $this->assertTrue($this->switch()->isOnFor($this->twoBooks));
    }

    #[Test]
    public function the_page_of_the_switch_names_the_companies_its_reader_holds_whole_and_no_other(): void
    {
        $some = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id, $this->books['gulf']->id]);

        $answer = $this->callAs($some, 'GET', self::SWITCH)->assertOk();
        $this->assertSame([$this->ours->id], $answer->json('data.companies.*.id'));
        $this->assertTrue($answer->json('data.companies.0.is_on'));
    }

    #[Test]
    public function turning_it_off_keeps_every_record_and_is_written_down_once_with_its_company(): void
    {
        $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [], $this->owner));

        $this->assertSame([], $this->switch()->turn($this->ours, false, $this->insider, 'Later'));
        $this->assertSame([], $this->switch()->turn($this->ours, false, $this->insider, 'Later'));

        $said = AuditLog::query()->where('action', 'strategy.company.turned_off')->sole();
        $this->assertSame((int) $this->ours->id, (int) $said->context['legal_entity_id']);
        $this->assertSame((int) $this->books['ours']->id, (int) $said->company_id);

        $this->switch()->turn($this->ours, true, $this->insider);
        $this->assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyProfileVersion::query()->count()));
    }

    #[Test]
    public function a_company_that_is_paused_is_read_and_not_worked_for(): void
    {
        $row = StrategyCompany::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->ours->id)->sole();
        $row->update(['is_paused' => true, 'paused_at' => now(), 'paused_by' => $this->owner->id]);

        $this->assertTrue($this->switch()->isOnFor($this->ours));
        $this->assertFalse($this->switch()->worksFor($this->ours));
        $this->assertTrue($this->switch()->worksFor($this->twoBooks));
    }

    #[Test]
    public function its_pages_are_off_while_no_company_of_the_reader_has_it_on_and_the_one_to_turn_it_on_stays(): void
    {
        $this->assertSame(Page::STRATEGY, (new Page('strategy.brands', '/strategy/brands', [P::STRATEGY_VIEW], []))->capability());
        $this->assertSame(Page::STRATEGY, (new Page('strategy', '/strategy', [P::STRATEGY_VIEW], []))->capability());
        $this->assertNull((new Page('strategy.settings', '/strategy/settings', [P::STRATEGY_VIEW], []))->capability());
        $this->assertNull((new Page('sales', '/sales', [P::SALES_VIEW], []))->capability());

        $this->assertFalse($this->switch()->isOffFor($this->insider));

        foreach ([$this->ours, $this->twoBooks, $this->ownBooks, $this->planned] as $company) {
            $this->turnFor($company, false);
        }

        // It is on for somebody else's company, which opens nothing here.
        $this->assertTrue($this->switch()->isOffFor($this->insider));

        // The clients of the release before read which parts of the compliance center are off from this list.
        $this->assertNotContains(Page::STRATEGY, $this->callAs($this->insider, 'GET', '/api/v1/auth/me')->assertOk()->json('data.legal_parts_off') ?? []);
        $this->assertNotNull(app(PageAccess::class));
    }

    private function switch(): StrategySwitch
    {
        return app(StrategySwitch::class);
    }
}
