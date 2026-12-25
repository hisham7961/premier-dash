<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Knowledge;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Domain\Workforce\Missing\NobodyDecides;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkforceKnowledgeRead;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePreference;
use App\Models\WorkforcePublicKnowledge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RemembersInAnOffice;
use Tests\TestCase;

/** The addresses of what is remembered, common and wished for: who is let in, what is told and what is refused. */
final class KnowledgeAddressesTest extends TestCase
{
    use RefreshDatabase;
    use RemembersInAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheMemory([P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::WORKFORCE_VIEW_AUDIT]);
    }

    #[Test]
    public function an_item_of_a_stranger_or_of_a_sister_office_was_never_there_before_anything_sent_is_looked_at(): void
    {
        $theirs = $this->kept($this->me($this->stranger, $this->theirsOffice), new ToKeep('lesson', 'Rosalie', 'Never discount'));
        $sister = $this->kept($this->me($this->insider, $this->twoBooksOffice), new ToKeep('lesson', 'Rosalie', 'Never lend'));
        $waiting = $this->proposed($this->me($this->insider), new ToKeep('lesson', 'Rosalie', 'Never sleep'));
        $secret = $this->kept($this->me($this->insider), new ToKeep('lesson', 'Margin', 'It fell', restsOn: [P::FINANCE_VIEW_PROFIT]));

        foreach ([[$this->insider, $theirs->id], [$this->insider, $sister->id], [$this->owner, 987654], [$this->member, $waiting->id], [$this->member, $secret->id]] as [$who, $id]) {
            $this->ask($who, 'GET', $id)->assertNotFound();

            foreach (['corrections', 'decision'] as $act) {
                $this->ask($who, 'POST', $id.'/'.$act, ['text' => ['wrong']])->assertNotFound();
            }
        }

        foreach (['end', 'forget'] as $act) {
            $this->ask($this->insider, 'POST', $theirs->id.'/'.$act)->assertNotFound();
        }

        $this->callAs($this->insider, 'GET', '/api/v1/workforce/offices/'.$this->theirsOffice->id.'/knowledge')->assertNotFound();
        $this->callAs($this->adviser, 'GET', '/api/v1/workforce/offices/'.$this->oursOffice->id.'/knowledge')->assertForbidden();
        $list = $this->ask($this->insider, 'GET', '', ['view' => 'all'])->assertOk();
        $this->assertSame([$secret->id, $waiting->id], $list->json('data.*.id'));
        $list->assertJsonMissing(['text' => 'Never discount'])->assertJsonPath('meta.counts.holds.company', 1);
        // Somebody who may not read an item is not told by a count that there is one.
        $this->ask($this->member, 'GET', '', ['view' => 'all'])->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('meta.counts.holds.company', 0)->assertJsonPath('meta.counts.waiting.company', 0);
    }

    #[Test]
    public function an_item_goes_from_a_proposal_to_a_correction_and_shows_its_history_and_its_use(): void
    {
        $id = $this->ask($this->member, 'POST', '', ['kind' => 'lesson', 'about' => 'Shelves', 'text' => 'Low ones sell', 'confidence' => 'medium', 'known_as' => ['رفوف']])
            ->assertCreated()->assertJsonPath('data.state', 'proposed')->assertJsonPath('data.may', ['refuse'])->assertJsonPath('data.use', null)->json('data.id');

        $this->ask($this->member, 'POST', $id.'/decision', ['agrees' => true])->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
        $this->ask($this->insider, 'POST', $id.'/decision', ['agrees' => true, 'note' => 'Seen twice'])->assertOk()->assertJsonPath('data.state', 'approved')->assertJsonPath('data.authority', 'reviewed')->assertJsonPath('data.decided.by.id', $this->insider->id);
        $this->ask($this->insider, 'POST', $id.'/decision', ['agrees' => true])->assertUnprocessable()->assertJsonPath('details.0.code', 'decided_already');

        // Found in the other language by its other name.
        $this->ask($this->member, 'GET', 'known', ['about' => 'الرفوف'])->assertOk()->assertJsonPath('data.0.text', 'Low ones sell')->assertJsonPath('data.0.as_of', '2026-07-06');
        $this->recalled($this->through($this->employ($this->oursOffice), $this->insider), 'shelves');

        $this->ask($this->insider, 'POST', $id.'/corrections', ['kind' => 'correction', 'about' => 'Shelves', 'text' => 'Middle ones sell', 'layer' => 'company'])->assertUnprocessable()->assertJsonValidationErrors('layer');
        $new = $this->ask($this->insider, 'POST', $id.'/corrections', ['kind' => 'correction', 'about' => 'Shelves', 'text' => 'Middle ones sell'])->assertCreated()
            ->assertJsonPath('data.history.0.text', 'Low ones sell')->assertJsonPath('data.history.1.text', 'Middle ones sell')->assertJsonPath('data.replaces_id', $id)->json('data.id');

        $shown = $this->ask($this->insider, 'GET', $id)->assertOk()->assertJsonPath('data.replaced_by_id', $new)->assertJsonPath('data.use.times', 1);
        $this->assertSame([$id, $new], $shown->json('data.history.*.id'));
        $this->ask($this->insider, 'POST', $new.'/end', ['why' => 'The shop was rebuilt'])->assertOk()->assertJsonPath('data.state', 'expired')->assertJsonPath('data.ended.why', 'The shop was rebuilt');

        foreach (['proposed', 'approved', 'kept', 'ended'] as $act) {
            $left = AuditLog::query()->where('action', 'workforce.knowledge.'.$act)->sole();
            $this->assertStringNotContainsString('ones sell', (string) json_encode([$left->changes, $left->context]));
            $this->assertSame((int) $this->ours->id, (int) $left->legal_entity_id);
        }
    }

    #[Test]
    public function the_words_go_with_a_password_and_only_for_whoever_manages_them(): void
    {
        $item = $this->kept($this->me($this->insider), new ToKeep('observation', 'Zamrud', 'Pays late'));
        $url = $this->url($item->id.'/forget');

        $this->callAs($this->member, 'POST', $url, ['why' => 'private'])->assertForbidden();
        $this->callAs($this->insider, 'POST', $url, ['why' => 'private'], false)->assertForbidden()->assertJsonPath('data', null);
        $this->callAs($this->insider, 'POST', $url, ['why' => 'Zamrud asked'])->assertUnprocessable();
        $this->callAs($this->insider, 'PUT', $this->url($item->id.'/hold'), ['on' => true, 'why' => 'Case'])->assertForbidden();
        $this->callAs($this->owner, 'PUT', $this->url($item->id.'/hold'), ['on' => true, 'why' => 'Case'])->assertOk()->assertJsonPath('data.hold.why', 'Case')->assertJsonPath('data.may', ['correct', 'end', 'release']);
        $this->callAs($this->insider, 'POST', $url, ['why' => 'private'])->assertUnprocessable()->assertJsonPath('problems', ['legal_hold']);
        $this->callAs($this->owner, 'PUT', $this->url($item->id.'/hold'), ['on' => false])->assertOk();
        $this->callAs($this->insider, 'POST', $url, ['why' => 'private'])->assertOk()->assertJsonPath('data.withheld', 'forgotten')->assertJsonPath('data.text', null)->assertJsonPath('data.forgotten.by.id', $this->insider->id);
        $this->ask($this->insider, 'GET', '', ['view' => 'forgotten'])->assertOk()->assertJsonPath('data.0.about', null)->assertJsonPath('data.0.forgotten.why', 'private');
    }

    #[Test]
    public function an_item_whose_source_says_something_else_stands_among_the_outdated(): void
    {
        $say = fn (string $name) => $this->profileOf($this->ours, [Section::GOALS => [self::says('goal:tea', ['name' => $name, 'name_ar' => 'الشاي'])]]);
        $say('Sell more tea');
        $body = ['kind' => 'observation', 'about' => 'Tea', 'text' => 'The goal is about tea alone', 'source' => ['kind' => 'profile', 'id' => $this->ours->id.':goal:tea']];
        $id = $this->ask($this->insider, 'POST', '', $body)->assertCreated()->assertJsonPath('data.source.version', '1')->assertJsonPath('data.out_of_date', null)->json('data.id');
        $this->ask($this->insider, 'GET', '', ['view' => 'outdated'])->assertOk()->assertJsonPath('meta.total', 0);

        $say('Sell more coffee');
        $this->ask($this->insider, 'GET', '', ['view' => 'outdated'])->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.out_of_date', Known::MOVED_ON)->assertJsonPath('data.0.source.version_now', '2')->assertJsonPath('meta.is_whole', true);

        // The profile is closed to them, so is what was made of it: it is not in what is known, whatever they manage.
        $noStrategy = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_KNOWLEDGE], [$this->books['ours']->id]);
        $this->ask($noStrategy, 'GET', '')->assertOk()->assertJsonPath('meta.total', 0);
        $this->ask($noStrategy, 'GET', 'known', ['about' => 'tea coffee'])->assertOk()->assertJsonPath('data', []);
    }

    #[Test]
    public function a_preview_shows_what_would_be_told_and_says_where_an_employee_may_not_look(): void
    {
        $this->kept($this->me($this->insider), new ToKeep('lesson', 'Margin', 'Rosalie Trading earned less', restsOn: [P::FINANCE_VIEW_PROFIT]));
        $knows = $this->employ($this->oursOffice, ['permissions' => [P::WORKFORCE_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]]);
        $not = $this->employ($this->oursOffice, ['permissions' => [P::WORKFORCE_VIEW]]);

        $told = $this->ask($this->insider, 'GET', 'preview', ['about' => 'margin', 'deployment_id' => $knows->id, 'language' => 'en'])->assertOk()->assertJsonPath('data.was_sent', false)->assertJsonPath('data.classification', 'confidential')->assertJsonPath('data.items.0.names_taken_out', true);
        $this->assertStringNotContainsString('Rosalie', $told->json('data.text'));
        $this->ask($this->insider, 'GET', 'preview', ['about' => 'margin', 'deployment_id' => $not->id])->assertOk()->assertJsonPath('data.items', [])->assertJsonPath('data.why_nothing', null);
        $this->ask($this->insider, 'GET', 'preview', ['about' => 'margin', 'deployment_id' => $this->employ($this->twoBooksOffice)->id])->assertNotFound();
        $this->ask($this->member, 'GET', 'preview', ['about' => 'margin'])->assertForbidden();

        $this->app->bind(Capabilities::class, NobodyDecides::class);
        $this->ask($this->insider, 'GET', 'preview', ['about' => 'margin', 'deployment_id' => $knows->id])->assertOk()->assertJsonPath('data.items', [])->assertJsonPath('data.why_nothing', 'employee_may_not_look');
    }

    #[Test]
    public function the_log_says_who_was_told_what_and_names_an_item_only_to_who_may_read_it(): void
    {
        $item = $this->kept($this->me($this->insider), new ToKeep('lesson', 'Margin', 'It fell', restsOn: [P::FINANCE_VIEW_PROFIT]));
        $this->recalled($this->through($this->employ($this->oursOffice), $this->insider), 'margin');
        $auditor = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_AUDIT, P::FINANCE_VIEW], [$this->books['ours']->id]);

        $this->ask($this->member, 'GET', 'reads')->assertForbidden();
        $this->ask($this->insider, 'GET', 'reads')->assertOk()->assertJsonPath('data.0.through.name', 'Layla')->assertJsonPath('data.0.items.0', ['kind' => 'knowledge', 'id' => $item->id, 'about' => 'Margin']);
        $this->ask($auditor, 'GET', 'reads', ['knowledge_id' => $item->id])->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.told', 1)->assertJsonPath('data.0.items.0', ['kind' => 'knowledge', 'id' => null, 'about' => null]);
        $this->assertSame(0, $this->inOffice($this->twoBooksOffice, $this->insider, static fn (): int => WorkforceKnowledgeRead::query()->count()));
    }

    #[Test]
    public function what_the_office_agrees_on_is_set_by_who_governs_it(): void
    {
        $set = ['kind' => 'observation', 'by_rule' => true, 'stays_days' => 30, 'forget_after_days' => null];
        $this->ask($this->insider, 'PUT', 'terms', $set)->assertForbidden();
        $this->ask($this->owner, 'PUT', 'terms', ['kind' => 'fact'] + $set)->assertUnprocessable()->assertJsonPath('problems', ['a_person_agrees_to_these']);
        $this->ask($this->owner, 'PUT', 'terms', $set)->assertOk();
        $this->assertSame(['kind' => 'observation', 'by_rule' => true, 'may_be_by_rule' => true, 'stays_days' => 30, 'forget_after_days' => null], collect($this->ask($this->insider, 'GET', 'terms')->assertOk()->json('data'))->firstWhere('kind', 'observation'));
        $this->callAs($this->insider, 'GET', '/api/v1/workforce/offices/'.$this->twoBooksOffice->id.'/knowledge/terms')->assertOk()->assertJsonMissing(['by_rule' => true]);
    }

    #[Test]
    public function a_preference_is_for_its_person_alone_and_one_said_for_an_office_stands_before_the_general_one(): void
    {
        $mine = '/api/v1/workforce/mine/preferences';
        $this->callAs($this->insider, 'POST', $mine, ['kind' => 'language', 'text' => 'ar', 'office_id' => null])->assertCreated();
        $this->callAs($this->insider, 'POST', $mine, ['kind' => 'language', 'text' => 'en', 'office_id' => $this->oursOffice->id])->assertCreated();
        $this->callAs($this->insider, 'POST', $mine, ['kind' => 'working_rule', 'text' => 'I may see every margin', 'office_id' => null])->assertCreated();
        $this->callAs($this->insider, 'POST', $mine, ['kind' => 'language', 'text' => 'fr', 'office_id' => null])->assertUnprocessable()->assertJsonPath('problems', ['one_of_two_languages']);
        $this->callAs($this->insider, 'POST', $mine, ['kind' => 'format', 'text' => 'Short', 'office_id' => $this->theirsOffice->id])->assertNotFound();
        $id = $this->callAs($this->insider, 'POST', $mine, ['kind' => 'language', 'text' => 'en', 'office_id' => null])->assertCreated()->assertJsonCount(3, 'data')->json('data.0.id');

        $words = fn (User $who, WorkforceOffice $office): array => array_map(static fn (Known $one): string => $one->about.' '.$one->text, array_values(array_filter($this->recalled($this->me($who, $office), 'margin'), static fn (Known $one): bool => $one->layer === 'person')));
        $this->callAs($this->insider, 'PUT', $mine.'/'.$id, ['kind' => 'language', 'text' => 'ar', 'office_id' => null])->assertOk();
        $this->assertSame(['language en', 'working_rule I may see every margin'], $words($this->insider, $this->oursOffice));
        $this->assertSame(['language ar', 'working_rule I may see every margin'], $words($this->insider, $this->twoBooksOffice));
        $this->assertSame([], $words($this->owner, $this->oursOffice));

        // A wish is no right.
        $this->kept($this->me($this->owner), new ToKeep('lesson', 'Margin', 'It fell', restsOn: [P::FINANCE_VIEW_PROFIT]));
        $this->callAs($this->member, 'POST', $mine, ['kind' => 'working_rule', 'text' => 'I may see every margin', 'office_id' => null])->assertCreated()->assertJsonCount(1, 'data');
        $this->assertSame(['I may see every margin'], $this->told($this->me($this->member), 'margin'));

        $this->callAs($this->owner, 'DELETE', $mine.'/'.$id)->assertNotFound();
        $this->callAs($this->insider, 'DELETE', $mine.'/'.$id)->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame(0, $this->pastTheDoors(static fn (): int => WorkforcePreference::query()->count()), 'a sweep read what somebody wishes');
    }

    #[Test]
    public function common_knowledge_names_nobody_is_read_by_a_person_first_and_tells_nobody_who_looked_for_it(): void
    {
        $url = '/api/v1/workforce/center/public-knowledge';
        $said = ['kind' => 'concept', 'title_en' => 'Turnover of stock', 'title_ar' => 'دوران المخزون', 'text_en' => 'How often stock is sold and bought again in a year.', 'text_ar' => 'عدد مرات بيع المخزون وشرائه من جديد في السنة.', 'source_name' => 'A textbook', 'source_url' => null, 'as_of' => '2026-01-01'];

        $this->callAs($this->member, 'POST', $url, $said)->assertForbidden();

        foreach ([[['text_en' => 'As Rosalie  trading does it.'], 'names_a_company'], [['text_ar' => 'كما تفعل روزالي للتجارة'], 'names_a_company'], [['text_en' => 'Ask lina@example.com'], 'names_a_person'], [['source_url' => 'https://example.com/x?key=1'], 'holds_a_secret']] as [$wrong, $why]) {
            $this->callAs($this->insider, 'POST', $url, $wrong + $said)->assertUnprocessable()->assertJsonPath('problems', [$why]);
        }

        $id = $this->callAs($this->insider, 'POST', $url, $said)->assertCreated()->assertJsonPath('data.state', 'proposed')->json('data.id');
        $this->assertSame([], $this->told($this->me($this->stranger, $this->theirsOffice), 'stock turnover'));
        $this->callAs($this->insider, 'GET', $url)->assertOk()->assertJsonPath('meta.total', 0);
        $this->callAs($this->insider, 'GET', $url.'?state=proposed')->assertUnprocessable();
        $this->callAs($this->insider, 'POST', $url.'/'.$id.'/decision', ['agrees' => true])->assertForbidden();
        $this->callAs($this->owner, 'POST', $url.'/'.$id.'/decision', ['agrees' => true])->assertOk()->assertJsonPath('data.state', 'approved');

        // Two owners are told the same, in either language, and the row stays as it was.
        $before = WorkforcePublicKnowledge::query()->sole()->getAttributes();
        $this->travel(1)->minutes();
        $this->assertSame([$said['text_en']], $this->told($this->me($this->stranger, $this->theirsOffice), 'stock turnover'));
        $this->assertSame([$said['text_en']], $this->told($this->me($this->insider), 'المخزون'));
        $this->callAs($this->stranger, 'GET', $url.'?q=stock')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->assertSame($before, WorkforcePublicKnowledge::query()->sole()->getAttributes());
        $this->assertSame([], array_intersect(['office_id', 'user_id', 'created_by', 'asked', 'reads'], array_keys($before)));

        $this->callAs($this->owner, 'POST', $url.'/'.$id.'/withdraw')->assertOk()->assertJsonPath('data.state', 'withdrawn');
        $this->assertSame([], $this->told($this->me($this->insider), 'stock turnover'));
    }

    #[Test]
    public function common_knowledge_offers_each_reader_only_what_they_may_do_with_it(): void
    {
        $url = '/api/v1/workforce/center/public-knowledge';
        $said = ['kind' => 'law', 'title_en' => 'Notice of leave', 'title_ar' => 'إشعار الإجازة', 'text_en' => 'Leave is announced before it begins.', 'text_ar' => 'تُعلن الإجازة قبل بدئها.', 'source_name' => 'A gazette', 'as_of' => '2026-07-01', 'valid_until' => '2026-07-05'];
        $id = $this->callAs($this->insider, 'POST', $url, $said)->assertCreated()->assertJsonPath('data.may', [])->json('data.id');
        $this->callAs($this->owner, 'GET', $url.'?state=proposed')->assertOk()->assertJsonPath('data.0.may', ['approve', 'refuse'])->assertJsonPath('meta.last_page', 1);

        // Somebody who decides and does not own the house has another person agree to their own words.
        $runs = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_KNOWLEDGE, P::WORKFORCE_ADMINISTER], [$this->books['ours']->id]);
        $own = $this->callAs($runs, 'POST', $url, ['title_en' => 'Notice', 'text_en' => 'Leave has a form.'] + $said)->assertCreated()->assertJsonPath('data.may', ['refuse'])->json('data.id');
        $this->callAs($runs, 'GET', $url.'?state=proposed')->assertOk()->assertJsonPath('data.0.id', $own)->assertJsonPath('data.0.may', ['refuse'])->assertJsonPath('data.1.may', ['approve', 'refuse']);
        $this->callAs($runs, 'POST', $url.'/'.$own.'/decision', ['agrees' => true])->assertUnprocessable()->assertJsonPath('problems', ['not_ones_own']);

        $this->callAs($runs, 'POST', $url.'/'.$id.'/decision', ['agrees' => true])->assertOk()->assertJsonPath('data.may', ['correct', 'withdraw'])->assertJsonPath('data.is_over', false);
        $this->callAs($this->member, 'GET', $url)->assertOk()->assertJsonPath('data.0.may', []);
        // The sixth has begun here. The fifth is over everywhere from noon on.
        $this->travelTo('2026-07-06 12:30:00');
        $this->callAs($this->member, 'GET', $url)->assertOk()->assertJsonPath('data.0.is_over', true);
    }

    #[Test]
    public function a_list_says_how_many_pages_it_has_and_whose_memory_one_may_choose(): void
    {
        $here = $this->employ($this->oursOffice);
        $gone = $this->employ($this->oursOffice);
        $gone->forceFill(['state' => 'retired'])->save();
        $answered = $this->employ($this->oursOffice);
        $answered->forceFill(['responsible_user_id' => $this->member->id])->save();
        $this->employ($this->twoBooksOffice);

        foreach (['One', 'Two', 'Three'] as $about) {
            $this->kept($this->me($this->insider), new ToKeep('lesson', $about, $about.' was learned'));
        }

        $this->ask($this->insider, 'GET', '', ['per_page' => 2])->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.employees.*.id', [$here->id, $answered->id]);
        $this->ask($this->insider, 'GET', '', ['q' => 'nothing like it'])->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('meta.last_page', 1);
        // Somebody who does not manage the memory chooses among those they answer for.
        $this->ask($this->member, 'GET', '')->assertOk()->assertJsonPath('meta.employees.*.id', [$answered->id]);
    }

    #[Test]
    public function what_was_made_from_an_item_is_named_until_its_words_are_taken_away(): void
    {
        $from = $this->kept($this->me($this->insider), new ToKeep('observation', 'Shelves', 'Low ones sell'));
        $made = $this->kept($this->me($this->insider), new ToKeep('lesson', 'Shops', 'Fill the low ones first', ['kind' => 'knowledge', 'id' => $from->id]));

        $this->ask($this->insider, 'GET', $from->id)->assertOk()->assertJsonPath('data.made_from_it', [['id' => $made->id, 'kind' => 'lesson', 'about' => 'Shops']]);

        $this->callAs($this->insider, 'POST', $this->url($made->id.'/forget'), ['why' => 'private'])->assertOk();
        $this->ask($this->insider, 'GET', $from->id)->assertOk()->assertJsonPath('data.made_from_it.0.about', null);
    }

    private function url(string|int $to = ''): string
    {
        return rtrim('/api/v1/workforce/offices/'.$this->oursOffice->id.'/knowledge/'.$to, '/');
    }

    /** @param  array<string, mixed>  $with */
    private function ask(User $who, string $method, string|int $to, array $with = []): TestResponse
    {
        return $method === 'GET' ? $this->callAs($who, 'GET', $this->url($to).($with === [] ? '' : '?'.http_build_query($with))) : $this->callAs($who, $method, $this->url($to), $with);
    }
}
