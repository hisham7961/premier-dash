<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Presence;

use App\Domain\Access\Permissions as P;
use App\Models\StrategyChannelFigure;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\TestCase;

/** What a channel shows to everybody, what its owner's statistics add, and what stays unknown. */
final class ChannelsTest extends TestCase
{
    use InventedWeb;
    use PresenceWorld;
    use RefreshDatabase;

    private const FEED = 'www.youtube.com/feeds/videos.xml?channel_id=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_PREPARE]);
        $this->travelTo('2027-06-14 06:00:00');
    }

    #[Test]
    public function a_channel_is_told_by_its_rhythm_and_a_hidden_count_stays_unknown(): void
    {
        $this->web([...$this->shop(), self::FEED.'UCinvented0000000000000' => ['body' => $this->films([
            'aa1' => ['How to use the Rose shampoo 250 ml', '2027-06-10', 40], 'aa2' => ['How to use soap', '2027-05-28', 100], 'aa3' => ['Offer of the week', '2027-05-20', null], 'aa4' => ['How to store soap', '2027-05-06', 300],
        ])], 'www.instagram.com/rosalie.invented/' => ['status' => 401]]);
        $this->present($this->ours);
        $this->lookAround();
        $films = $this->placeOf('youtube');
        $told = $this->say('GET', "channels/{$films->id}")->assertOk()->json('data');

        $this->assertSame([4, '2027-05-06', '0.7', '2027-06-10'], [$told['rhythm']['posts'], $told['rhythm']['since'], $told['rhythm']['a_week'], $told['rhythm']['last_on']]);
        $this->assertSame([6, 4], [$told['rhythm']['weeks'], $told['rhythm']['weeks_with_a_post']]);
        $this->assertSame(__('strategy_presence.channel.shows_its_last_posts', ['since' => '6 May 2027'], 'en'), $told['rhythm']['said']['text']);
        // The one of last week is too young to be counted, and one of the others hides how often it was seen.
        $views = collect($told['reactions'])->where('metric', 'views')->sole();
        $this->assertSame([200, 2, 3, '2027-06-14'], [$views['middle'], $views['shown_on'], $views['of'], $views['read_on']]);
        $likes = collect($told['reactions'])->where('metric', 'likes')->sole();
        $this->assertSame([null, 0], [$likes['middle'], $likes['shown_on']]);
        $this->assertContains('reach', array_column($told['not_known'], 'metric'));
        $posts = $this->say('GET', "channels/{$films->id}/posts")->assertOk()->assertJsonCount(4, 'data')->json('data');
        $this->assertSame(['offer:1'], $posts[0]['offers']);
        $this->assertSame([], $posts[2]['figures']);
        $this->assertSame(['40', null], [$posts[0]['figures']['views']['value'], $posts[0]['figures']['views']['currency']]);

        $pictures = $this->placeOf('instagram');
        $this->say('GET', "channels/{$pictures->id}")->assertOk()->assertJsonPath('data.rhythm', null)->assertJsonPath('data.why_not_read.text', __('strategy_presence.channel.only_with_an_account', locale: 'en'))->assertJsonPath('data.reactions', []);
    }

    #[Test]
    public function a_channel_stands_beside_one_of_a_competitor_only_with_enough_posts_of_one_form(): void
    {
        $many = static fn (int $seen, string $of): array => array_combine(array_map(static fn (int $one): string => $of.$one, range(1, 5)), array_map(static fn (int $one): array => ["Behind the scenes {$one}", '2027-05-0'.$one, $seen], range(1, 5)));
        $this->web([self::FEED.'UCinvented0000000000000' => ['body' => $this->films($many(100, 'o'))], self::FEED.'UCquay00000000000000000' => ['body' => $this->films([...$many(400, 'q'), 'q9' => ['How to clean a lamp', '2027-05-09', 10], 'q8' => ['How to fix a lamp', '2027-05-08', 10], 'q7' => ['How to hang a lamp', '2027-05-07', 10]])]]);
        $this->unattended($this->ours, function (): void {
            $party = StrategyParty::query()->create(['legal_entity_id' => $this->ours->id, 'name' => 'Quay Goods', 'address' => 'https://www.youtube.com/channel/UCquay00000000000000000', 'domain' => 'www.youtube.com/channel/ucquay00000000000000000', 'state' => StrategyParty::CONFIRMED,
                'found_by' => 'person', 'confidence' => ['level' => 'low', 'because' => []], 'decided_by' => $this->owner->id, 'decided_at' => now()]);
            StrategyPartyRole::query()->create(['legal_entity_id' => $this->ours->id, 'strategy_party_id' => $party->id, 'role' => 'competitor', 'why' => []]);
        });
        $this->present($this->ours);
        $this->lookAround();
        $beside = $this->say('GET', 'channels/'.$this->placeOf('youtube')->id)->assertOk()->json('data.beside_peers');
        $this->assertSame([['Quay Goods', 8]], array_map(static fn (array $one): array => [$one['name'], $one['rhythm']['posts']], $beside));
        $this->assertTrue(collect($beside[0]['reactions'])->where('metric', 'views')->sole()['compares']);
        $this->assertFalse(collect($beside[0]['reactions'])->where('metric', 'likes')->sole()['compares']);
        // They explain how things are used and we do not. That is a thought and no order.
        $idea = collect($this->say('GET', 'advice?area=content')->assertOk()->json('data'))->firstWhere('kind', 'cover_a_topic');
        $this->assertSame(['low', 3], [$idea['confidence']['level'], $idea['priority']]);
    }

    #[Test]
    public function statistics_that_were_exported_keep_their_origin_and_an_amount_is_there_for_whom_figures_are(): void
    {
        $this->web([]);
        $this->present($this->ours);
        $this->lookAround();
        $pictures = $this->placeOf('instagram');
        $table = "Date,Permalink,Reach,Likes,Amount spent,Currency,Username\n2027-05-01,https://www.instagram.com/p/one/,1200,40,3.500,KWD,somebody\n2027-05-02,https://www.instagram.com/p/two/,,55,2,KWD,somebody\n03/04/2027,,7,,,,\n";
        $bring = fn (string $kind, string $content): TestResponse => $this->actingAs($this->insider)->post('/api/v1/strategy/companies/'.$this->ours->id."/presence/channels/{$pictures->id}/exports", [
            'kind' => $kind, 'taken_from' => 'Statistics of the account', 'file' => UploadedFile::fake()->createWithContent('may.csv', $content)], ['Accept' => 'application/json']);
        $told = $bring('figures', $table)->assertCreated()->json('data');

        $this->assertSame([3, 2, ['Username'], '2027-05-01', '2027-05-02', true], [$told['rows'], $told['taken'], $told['left_out'], $told['days_from'], $told['days_to'], $told['is_file_kept']]);
        $this->assertSame([4, 'day'], [$told['problems'][0]['line'], $told['problems'][0]['column']]);
        $totals = collect($told['totals'])->keyBy('metric');
        $this->assertSame(['1200', '95'], [$totals['reach']['value'], $totals['likes']['value']]);
        $this->assertArrayNotHasKey('spend', $totals->all());
        $this->assertSame('5.5', $this->unattended($this->ours, static fn (): string => (string) BigDecimal::of(StrategyChannelFigure::query()->whateverItNeeds()->where('metric', 'spend')->sum('value'))->strippedOfTrailingZeros()));
        // Whoever may see money sees it with the three places of its currency.
        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::STRATEGY_PREPARE], [$this->books['ours']->id]));
        $this->assertSame(['5.500', 'KWD'], array_values(array_intersect_key(collect($this->say('GET', "channels/{$pictures->id}/exports")->assertOk()->json('data.0.totals'))->keyBy('metric')['spend'], ['value' => 1, 'currency' => 1])));
        $this->assertStringNotContainsString('somebody', json_encode(DB::table('strategy_channel_imports')->get()).json_encode(DB::table('strategy_social_posts')->get()));
        $bring('figures', $table)->assertStatus(409)->assertJsonPath('problems.0', 'brought_before');
        $this->say('GET', "channels/{$pictures->id}")->assertOk()->assertJsonPath('data.not_known', [])->assertJsonPath('data.own_statistics.taken_from', 'Statistics of the account');
    }

    #[Test]
    public function of_what_people_wrote_only_the_sum_is_kept_with_its_language_its_sample_and_how_sure_it_is(): void
    {
        $this->web([]);
        $this->present($this->ours);
        $this->lookAround();
        $pictures = $this->placeOf('instagram');
        $rows = ['Comment,Rating,Name', 'The delivery was late again and the box broken,1,Invented Person', 'Delivery took two weeks. Very disappointed,2,Invented Person', 'Late delivery and nobody answers,1,Invented Person', 'Love it. Great quality,5,Invented Person', 'التوصيل متأخر جدا والخدمة سيئة,1,شخص مخترع'];
        $told = $this->actingAs($this->insider)->post('/api/v1/strategy/companies/'.$this->ours->id."/presence/channels/{$pictures->id}/exports", [
            'kind' => 'feedback', 'taken_from' => 'Comments of May', 'file' => UploadedFile::fake()->createWithContent('comments.csv', implode("\n", $rows))], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertSame([5, 5, false, ['Name']], [$told['rows'], $told['taken'], $told['is_file_kept'], $told['left_out']]);

        $sums = collect($this->say('GET', "channels/{$pictures->id}")->assertOk()->json('data.feedback'))->keyBy('language.value');
        $this->assertSame([4, '2.25', 'low'], [$sums['latin']['sample'], $sums['latin']['rating'], $sums['latin']['confidence']['level']]);
        $delivery = collect($sums['latin']['themes'])->keyBy('value')['delivery'];
        $this->assertSame([3, '75', 3], [$delivery['count'], $delivery['percent'], $delivery['bad']]);
        $this->assertSame(1, $sums['ar']['sample']);

        foreach (['strategy_channel_imports', 'strategy_feedback_sums', 'ai_attachments'] as $table) {
            $all = json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('Invented Person', $all);
            $this->assertStringNotContainsString('two weeks', $all);
        }
        $this->lookAround();
        $answer = collect($this->say('GET', 'advice?area=reputation')->json('data'))->firstWhere('kind', 'answer_a_concern');
        $this->assertSame(['pattern', false], [$answer['draft']['by']['value'], $answer['draft']['is_published']]);
    }
}
