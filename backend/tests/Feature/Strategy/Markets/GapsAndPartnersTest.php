<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Markets;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Markets\MarketsAtWork;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Profile\Section;
use App\Models\StrategyPartnerCheck;
use App\Models\StrategyParty;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketsWorld;
use Tests\TestCase;

/** What is missing in a market, and who could help. */
final class GapsAndPartnersTest extends TestCase
{
    use MarketsWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
    }

    #[Test]
    public function what_is_asked_for_is_a_gap_with_what_speaks_against_it_and_a_decision_stays(): void
    {
        $who = $this->weAre($this->ours, ['BH' => 'present']);
        [$oman, $home] = [$this->named('OM'), $this->named('BH')];
        $asks = fn (int $market, string $topic, array $names, string $from, string $basis = 'observed') => $this->known($market, ['topic' => $topic, 'names' => $names, 'text' => 'Seen', 'basis' => $basis, 'source_name' => $from])->assertCreated();
        $asks($oman, 'demand', ['Rose cream', 'Beard oil'], 'Fair');
        $asks($oman, 'demand', ['Beard oil'], 'Shop owner');
        $asks($oman, 'demand', ['Face mask'], 'Nobody', 'assumed');
        // What we sell where we sell is no gap; that buyers complain of it there is one.
        $asks($home, 'demand', ['Rose cream'], 'Fair');
        $asks($home, 'problems', ['Olive soap'], 'Reviews');

        $this->assertSame(3, $this->unattended($this->ours, static fn (): int => app(MarketsAtWork::class)->think($who)['gaps']));
        $gaps = collect($this->say('GET', 'market-gaps')->assertOk()->json('data'))->keyBy('subject');
        $this->assertSame(['not_sold_there', 'asked_for', 'complaint'], [$gaps['Rose cream']['kind']['value'], $gaps['Beard oil']['kind']['value'], $gaps['Olive soap']['kind']['value']]);
        $this->assertSame(['medium', 'low'], [$gaps['Beard oil']['confidence']['level'], $gaps['Rose cream']['confidence']['level']]);
        $this->assertSame('offer:cream', $gaps['Rose cream']['offer']['key']);
        $this->assertContains('That people ask for it does not say that they would pay for it.', array_column($gaps['Beard oil']['against'], 'text'));
        $this->assertSame('Asked for in Oman. Entries: 2, sources: 2.', $gaps['Beard oil']['asked'][0]['text']);
        $this->say('GET', "market-gaps/{$gaps['Beard oil']['id']}")->assertOk()->assertJsonCount(2, 'data.evidence.rows');
        $this->say('GET', "market-gaps/{$gaps['Beard oil']['id']}", company: $this->twoBooks)->assertNotFound();

        $this->say('POST', "market-gaps/{$gaps['Beard oil']['id']}/decision", ['decision' => 'set_aside', 'because' => 'Not our trade'])->assertOk();
        $this->assertSame(0, $this->unattended($this->ours, static fn (): int => app(MarketsAtWork::class)->think($who)['gaps']));
        $this->say('GET', 'market-gaps?state=suggested')->assertJsonPath('meta.total', 2);

        $this->say('POST', 'market-gaps', ['kind' => 'service', 'subject' => 'Gift wrapping', 'market_id' => $oman, 'asked' => 'Three shops asked'])->assertCreated()->assertJsonPath('data.state.value', 'confirmed')->assertJsonPath('data.evidence.rows.0.quote', 'Three shops asked');
        $this->say('POST', 'market-gaps', ['kind' => 'service', 'subject' => 'gift  wrapping', 'market_id' => $oman, 'asked' => 'Once more'])->assertUnprocessable()->assertJsonPath('problems', ['gap_is_there']);
        $this->say('POST', 'market-gaps', ['kind' => 'not_delivered', 'subject' => 'Gift wrapping', 'asked' => 'Once more'])->assertUnprocessable();
    }

    #[Test]
    public function nobody_is_authorised_or_vetted_without_a_paper_and_a_fit_counts_only_what_is_settled(): void
    {
        $this->weAre($this->ours);
        $this->named('OM');
        $this->named('KW');
        $party = $this->say('POST', 'partners', ['name' => 'Harbour Supply', 'role' => 'distributor', 'why' => 'Met at a fair', 'address' => 'https://harbour.example.test/', 'markets' => ['OM']])->assertCreated()
            ->assertJsonPath('data.fit.value', null)->assertJsonPath('data.checks.1.needs_a_paper', true)->json('data.id');

        foreach (['registered', 'authority', 'exclusivity', 'vetted', 'agreement'] as $point) {
            $this->say('PUT', "partners/{$party}/checks/{$point}", ['answer' => 'yes', 'note' => 'They say so'])->assertUnprocessable()->assertJsonPath('problems', ['yes_needs_a_paper']);
        }

        $paper = $this->paper($this->ours);
        $strange = $this->paper($this->twoBooks);
        $this->say('PUT', "partners/{$party}/checks/authority", ['answer' => 'yes', 'evidence_id' => $strange])->assertUnprocessable()->assertJsonPath('problems', ['paper_not_found']);
        $this->say('PUT', "partners/{$party}/checks/authority", ['answer' => 'yes', 'evidence_id' => $paper])->assertOk()->assertJsonPath('data.checks.1.paper.id', $paper);
        $this->say('PUT', "partners/{$party}/checks/quality", ['answer' => 'yes', 'note' => 'We tried it'])->assertOk();
        $this->say('PUT', "partners/{$party}/checks/anything", ['answer' => 'yes'])->assertNotFound();

        // One of two markets 50 x 30, one of two offers 50 x 30, two of ten points 20 x 40: 3800 / 100.
        $this->say('PATCH', "partners/{$party}", ['handles' => ['rose cream', 'candles'], 'contact_kind' => 'form', 'contact' => 'https://harbour.example.test/contact', 'contact_page' => 'https://harbour.example.test/contact', 'contact_seen_on' => '2027-06-14'])
            ->assertOk()->assertJsonPath('data.fit.value', '38.00')->assertJsonPath('data.contact.seen_on', '2027-06-14');
        $this->say('PATCH', "partners/{$party}", ['contact_kind' => 'phone', 'contact' => '1'])->assertUnprocessable();

        $this->say('PUT', "partners/{$party}/checks/authority", ['answer' => 'no'])->assertOk()->assertJsonPath('data.fit.blockers.0.text', 'They may not speak for what they sell.');
        $this->say('GET', "partners/{$party}", company: $this->twoBooks)->assertNotFound();
        $this->say('POST', "partners/{$party}/decision", ['decision' => 'exclude'])->assertUnprocessable();
        $this->say('POST', "partners/{$party}/decision", ['decision' => 'confirm'])->assertOk()->assertJsonPath('data.state.value', 'confirmed');
        $this->say('GET', 'partners?country=OM&role=distributor&words=harbour')->assertJsonPath('meta.total', 1);

        // Neither does the table take a yes without a paper.
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->unattended($this->ours, fn () => StrategyPartnerCheck::query()->create(['legal_entity_id' => $this->ours->id, 'strategy_party_id' => $party, 'point' => 'vetted', 'answer' => 'yes', 'answered_by' => $this->insider->id])));
    }

    #[Test]
    public function two_possible_partners_that_are_one_keep_what_was_settled_of_either(): void
    {
        $this->weAre($this->ours);
        $this->named('OM');
        [$stays, $goes] = array_map(fn (string $name): int => $this->say('POST', 'partners', ['name' => $name, 'role' => 'distributor', 'why' => 'Met at a fair'])->assertCreated()->json('data.id'), ['Harbour Supply', 'Harbour Trading']);
        $this->say('PUT', "partners/{$stays}/checks/quality", ['answer' => 'yes', 'note' => 'We tried it'])->assertOk();
        $this->say('PUT', "partners/{$stays}/checks/terms", ['answer' => 'yes'])->assertOk();
        $this->travel(1)->minutes();
        $this->say('PUT', "partners/{$goes}/checks/terms", ['answer' => 'no', 'note' => 'They asked for more'])->assertOk();
        $this->say('PUT', "partners/{$goes}/checks/quality", ['answer' => 'unknown'])->assertOk();
        $this->say('PUT', "partners/{$goes}/checks/capacity", ['answer' => 'yes'])->assertOk();
        $this->say('PATCH', "partners/{$goes}", ['handles' => ['rose cream']])->assertOk();

        $this->unattended($this->ours, fn () => app(PartyBook::class)->merge(StrategyParty::query()->findOrFail($stays), StrategyParty::query()->findOrFail($goes), $this->owner, 'One firm'));

        $told = $this->say('GET', "partners/{$stays}")->assertOk()->json('data');
        $answers = array_column(array_map(static fn (array $one): array => [$one['point'], $one['answer']['value'] ?? null], $told['checks']), 1, 0);
        // What was said of the one that stays holds, what only the other had been asked is taken over, and one nobody settled takes the place of none.
        $this->assertSame(['yes', 'yes', 'yes', ['rose cream']], [$answers['quality'], $answers['terms'], $answers['capacity'], $told['handles']]);
        // What was answered of the other is not lost: it stands beside the one that holds, with who and when.
        $terms = array_column($told['checks'], null, 'point')['terms']['also_said'];
        $this->assertSame([['no', 'They asked for more', $this->insider->name]], array_map(static fn (array $one): array => [$one['answer']['value'], $one['note'], $one['by']], $terms));
        $this->say('GET', "partners/{$goes}")->assertOk()->assertJsonPath('data.id', $stays);
        $this->say('GET', 'partners')->assertJsonPath('meta.total', 1);
    }

    #[Test]
    public function one_of_our_own_and_one_the_profile_leaves_out_are_no_partners(): void
    {
        $this->weAre($this->ours, more: [Section::EXCLUSIONS => [self::says('exclusion:shore', ['kind' => 'party', 'name' => 'Shore Trading'])]]);
        $this->say('POST', 'partners', ['name' => 'Shore Trading', 'role' => 'supplier', 'why' => 'Known'])->assertUnprocessable()->assertJsonStructure(['message', 'message_ar', 'problems']);
        $this->assertSame(0, $this->say('GET', 'partners')->json('meta.total'));
    }
}
