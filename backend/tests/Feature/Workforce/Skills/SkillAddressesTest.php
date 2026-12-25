<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Skills;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\Search\AdapterDesk;
use App\Domain\Research\Search\SearchService;
use App\Domain\Workforce\Contracts\Purses;
use App\Domain\Workforce\Contracts\SaysWhatIsLeft;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\SkillShown;
use App\Models\ResearchAdapter;
use App\Models\WorkforceDeployment;
use App\Models\WorkforcePurse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\SignsInAfresh;
use Tests\Support\SkillWorld;
use Tests\TestCase;

final class SkillAddressesTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;
    use SignsInAfresh;
    use SkillWorld;

    private const CENTER = '/api/v1/workforce/center/skills';

    #[Test]
    public function the_library_tells_what_each_skill_does_and_whether_it_is_on(): void
    {
        $this->openTheOffices();
        $answer = $this->callAs($this->insider, 'GET', self::CENTER)->assertOk()->assertJsonPath('data.may', []);
        $rows = collect($answer->json('data.skills'))->keyBy('key');
        $counts = $answer->json('data.counts');
        $this->assertSame($rows->count(), array_sum($counts));
        $this->assertSame(['on' => true, 'why' => null], array_intersect_key($rows['financial_analysis'], ['on' => 1, 'why' => 1]));
        $this->assertSame(SkillRegister::WAITS, $rows['decision_draft']['why']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $rows['decision_draft']['said']['ar'].$rows['decision_draft']['name_ar']);

        $one = $this->callAs($this->insider, 'GET', self::CENTER.'/financial_analysis')->assertOk()->json('data');
        $this->assertSame([true, []], [$one['check']['passed'], $one['check']['found']]);
        $this->assertContains(P::FINANCE_VIEW, array_column($one['rights'], 'key'));
        $this->assertContains(P::FINANCE_VIEW_PROFIT, array_column($one['more_with'], 'key'));
        $this->assertFalse($one['input']['additionalProperties']);
        $this->assertSame(['period', 'company'], array_column($one['takes'], 'key'), 'A period is one thing to whoever asks, however its fields are called');
        $this->assertSame([['key' => 'finance', 'name' => 'Finance', 'name_ar' => 'المالية']], array_slice($one['works_for'], 0, 1));
        $this->assertSame('Finance', $answer->json('data.departments.0.name'));
        $this->callAs($this->insider, 'GET', self::CENTER.'/fly_away')->assertNotFound();
        $this->callAs($this->userWith([P::SALES_VIEW]), 'GET', self::CENTER)->assertForbidden();
    }

    #[Test]
    public function what_a_skill_takes_and_gives_is_told_in_words_in_both_languages(): void
    {
        $this->openTheOffices();
        $shown = app(SkillShown::class);

        foreach (app(SkillLibrary::class)->all() as $key => $skill) {
            $one = $shown->whole($skill);
            $required = array_column(array_filter($one['takes'], static fn (array $field): bool => $field['required']), 'key');
            $this->assertSame(array_values(array_diff($skill->definition()->input['required'], ['from', 'to'])), array_values(array_diff($required, ['period', 'to'])), $key);

            foreach ([...$one['takes'], ...$one['works_for'], ...$one['suits'], ...$one['gives']['figures'] ?? [], ...$one['gives']['tables'] ?? []] as $named) {
                $this->assertStringNotContainsString('workforce_skills.', $named['name'], $key);
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $named['name_ar'], $key.': '.$named['key']);
            }
        }

        $told = $shown->whole(app(SkillLibrary::class)->get('financial_reports'));
        $this->assertContains('Balance sheet', array_column($told['gives']['tables'], 'name'));
        $message = $shown->whole(app(SkillLibrary::class)->get('message_a_colleague'));
        $this->assertSame('To which colleague', array_column($message['takes'], 'name', 'key')['to']);
    }

    #[Test]
    public function reviewing_and_turning_off_is_for_who_governs_and_with_a_password(): void
    {
        $this->openTheOffices();
        $body = ['skills' => [['key' => 'decision_draft', 'version' => 1]], 'note' => 'Read by an invented person'];
        $this->callAs($this->insider, 'POST', self::CENTER.'/reviews', $body)->assertForbidden();
        $this->callAs($this->insider, 'GET', self::CENTER.'/reviews')->assertForbidden();
        $waits = collect($this->callAs($this->owner, 'GET', self::CENTER.'/reviews')->assertOk()->json('data.skills'))->keyBy('key');
        $this->assertSame([SkillRegister::WAITS, false], [$waits['decision_draft']['why'], $waits->has('financial_analysis')], 'What is on does not wait');
        $this->callAs($this->owner, 'POST', self::CENTER.'/reviews', $body, false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->callAs($this->owner, 'POST', self::CENTER.'/reviews', ['skills' => [['key' => 'decision_draft', 'version' => 1, 'on' => true]]])->assertUnprocessable()->assertJsonValidationErrors(['skills.0', 'note']);
        $this->callAs($this->owner, 'POST', self::CENTER.'/reviews', ['skills' => [['key' => 'decision_draft', 'version' => 7], ['key' => 'plan_draft', 'version' => 1]], 'note' => 'Invented'])
            ->assertUnprocessable()->assertJsonPath('problems', ['another_version:decision_draft'])->assertJsonStructure(['message', 'message_ar', 'details']);

        $rows = collect($this->callAs($this->owner, 'POST', self::CENTER.'/reviews', $body)->assertOk()->json('data.skills'))->keyBy('key');
        $this->assertSame([true, false], [$rows['decision_draft']['on'], $rows['plan_draft']['on']]);
        $this->callAs($this->owner, 'GET', self::CENTER.'/decision_draft')->assertJsonPath('data.versions.0.reviewed_by', $this->owner->name)->assertJsonPath('data.versions.0.note', 'Read by an invented person')->assertJsonPath('data.may', ['review', 'turn_off']);
        // Who it was is not told to everybody who may open the page.
        $this->callAs($this->insider, 'GET', self::CENTER.'/decision_draft')->assertJsonPath('data.versions.0.reviewed_by', null)->assertJsonPath('data.versions.0.note', null)->assertJsonPath('data.versions.0.on', true);

        $this->callAs($this->owner, 'POST', self::CENTER.'/decision_draft/off', [])->assertUnprocessable();
        $this->callAs($this->insider, 'POST', self::CENTER.'/decision_draft/off', ['reason' => 'Invented'])->assertForbidden();
        $this->callAs($this->owner, 'POST', self::CENTER.'/fly_away/off', ['reason' => 'Invented'])->assertNotFound();
        $this->callAs($this->owner, 'POST', self::CENTER.'/decision_draft/off', ['reason' => 'Invented'])->assertOk()->assertJsonPath('data.on', false)->assertJsonPath('data.why', SkillRegister::IS_OFF);
    }

    #[Test]
    public function an_office_tells_what_can_be_used_there_who_holds_it_and_what_does_part_of_it_instead(): void
    {
        $this->openTheSkills();
        $this->mirror('ours')->invoice('S/1', '2026-05-04', ['untaxed' => '1000.500']);
        $analyst = $this->employeeWith($this->oursOffice, ['financial_analysis']);
        $this->useAs($analyst, $this->oursOffice, 'financial_analysis', ['from' => '2026-05-01', 'to' => '2026-05-31']);
        $at = '/api/v1/workforce/offices/'.$this->oursOffice->id.'/skills';

        $rows = collect($this->callAs($this->insider, 'GET', $at)->assertOk()->json('data.skills'))->keyBy('key');
        $this->assertSame([true, null, 1], [$rows['financial_analysis']['ready'], $rows['financial_analysis']['why'], $rows['financial_analysis']['held_by']]);
        $this->assertSame([false, 'something_is_missing', 'a_group'], [$rows['group_portfolio']['ready'], $rows['group_portfolio']['why'], $rows['group_portfolio']['missing'][0]['key']]);

        // Nothing that is not ready is offered in place of something that is not ready.
        foreach ($rows as $row) {
            foreach ($row['use_instead'] as $other) {
                $this->assertTrue($rows[$other['key']]['ready'], $row['key'].' '.$other['key']);
            }
        }

        $one = $this->callAs($this->insider, 'GET', $at.'/financial_analysis')->assertOk()->json('data');
        $this->assertSame([(int) $analyst->id, 1, false, WorkforceDeployment::ACTIVE], [$one['holders'][0]['deployment'], $one['holders'][0]['version'], $one['holders'][0]['is_older'], $one['holders'][0]['state']]);
        $this->assertSame(['everybody', 1, 'done'], [$one['uses']['of'], $one['uses']['count'], $one['uses']['recent'][0]['state']]);

        // A colleague without the right sees why, and none of the uses of another person.
        $few = $this->userWith([P::WORKFORCE_VIEW, P::SALES_VIEW], [$this->books['ours']->id]);
        $this->letInto($few, $this->ours);
        $one = $this->callAs($few, 'GET', $at.'/financial_analysis')->assertOk()->json('data');
        $this->assertSame([false, 'not_permitted', [P::FINANCE_VIEW], 0], [$one['ready'], $one['why'], array_column($one['lacks'], 'key'), $one['uses']['count']]);
        $this->assertSame(['yours', []], [$one['uses']['of'], $one['uses']['recent']]);
    }

    #[Test]
    public function a_review_holds_only_for_what_the_page_showed(): void
    {
        $this->openTheOffices();
        $shown = fn (string $key): array => collect($this->callAs($this->owner, 'GET', self::CENTER.'/reviews')->json('data.skills'))->firstWhere('key', $key);
        $review = fn (array ...$skills) => $this->callAs($this->owner, 'POST', self::CENTER.'/reviews', ['note' => 'Read by an invented person', 'skills' => array_map(static fn (array $one): array => array_intersect_key($one, ['key' => 1, 'version' => 1, 'seen' => 1]), $skills)]);
        [$decision, $plan] = [$shown('decision_draft'), $shown('plan_draft')];
        $this->assertNull($decision['seen']);

        // Somebody else turns it off while the page is open. The review is of all of them or of none.
        $this->callAs($this->owner, 'POST', self::CENTER.'/decision_draft/off', ['reason' => 'Invented'])->assertOk();
        $review($decision, $plan)->assertUnprocessable()->assertJsonPath('problems', ['another_state:decision_draft']);
        $this->assertSame([SkillRegister::IS_OFF, SkillRegister::WAITS], [$shown('decision_draft')['why'], $shown('plan_draft')['why']]);

        // Read again, with the reason in front of them, it is theirs to put on. Neither the old page nor the daily check gets in the way.
        $again = $shown('decision_draft');
        $this->assertSame($again['seen'], $this->callAs($this->owner, 'GET', self::CENTER.'/decision_draft')->json('data.seen'));
        app(SkillRegister::class)->settle();
        $review($again, $plan)->assertOk();
        $review($again)->assertUnprocessable()->assertJsonPath('problems', ['another_state:decision_draft']);
    }

    #[Test]
    public function a_skill_that_has_to_be_paid_for_is_ready_only_where_the_desk_would_begin_it(): void
    {
        $this->openTheSkills();
        $this->assertInstanceOf(SaysWhatIsLeft::class, app(Purses::class), 'Whoever opens the purses also says what is left, without opening one');
        $at = '/api/v1/workforce/offices/'.$this->oursOffice->id.'/skills';
        $paid = ['public_research', 'legal_research', 'product_and_price_research'];
        $rows = fn (): Collection => collect($this->callAs($this->insider, 'GET', $at)->assertOk()->json('data.skills'))->keyBy('key');

        // Lists and the sites themselves are looked through for nothing, and nothing else is turned on.
        $this->assertSame([null, null, null], $rows()->only($paid)->pluck('why')->all());

        app(AdapterDesk::class)->change(ResearchAdapter::SERVICE, ['is_on' => true, 'service' => SearchService::BRAVE, 'secret' => 'invented', 'price' => '0.005'], $this->owner);
        $shown = $rows();

        foreach ($paid as $key) {
            $this->assertSame([false, 'budget', ['budget']], [$shown[$key]['ready'], $shown[$key]['why'], array_column($shown[$key]['missing'], 'key')], $key);
            $this->assertSame('budget', $this->use($this->oursOffice, $key, self::somethingFor($key))->why, $key);
        }

        $offered = $shown->flatMap(static fn (array $row): array => array_column($row['use_instead'], 'key'))->unique()->all();
        $this->assertSame([], array_values(array_intersect($paid, $offered)));

        // Where a budget of the office has room for it, it stands, and nothing was written down for having asked.
        $this->budget($this->oursOffice, '10', ['paid_sources' => ['brave']]);
        $opened = WorkforcePurse::query()->whateverTheOffice()->count();
        $this->assertSame([[true, null], [true, null], [true, null]], $rows()->only($paid)->map(static fn (array $row): array => [$row['ready'], $row['why']])->values()->all());
        $this->assertSame($opened, WorkforcePurse::query()->whateverTheOffice()->count());

        // Eight searches come to four cents. A budget with less than that begins none of them.
        $this->budget($this->oursOffice, '0.03', ['paid_sources' => ['brave']]);
        $this->assertSame(['budget', null], [$rows()['public_research']['why'], $rows()['legal_research']['why']]);
    }

    #[Test]
    public function nothing_of_one_office_is_told_in_another(): void
    {
        $this->openTheSkills();
        $this->employeeWith($this->theirsOffice, ['financial_analysis']);
        $this->use($this->theirsOffice, 'financial_analysis', [], $this->stranger);

        foreach (['', '/financial_analysis'] as $path) {
            $this->callAs($this->insider, 'GET', '/api/v1/workforce/offices/'.$this->theirsOffice->id.'/skills'.$path)->assertNotFound();
        }

        $one = $this->callAs($this->owner, 'GET', '/api/v1/workforce/offices/'.$this->twoBooksOffice->id.'/skills/financial_analysis')->assertOk()->json('data');
        $this->assertSame([[], 0], [$one['holders'], $one['uses']['count']]);
        $this->callAs($this->insider, 'GET', '/api/v1/workforce/offices/'.$this->oursOffice->id.'/skills/fly_away')->assertNotFound();
    }
}
