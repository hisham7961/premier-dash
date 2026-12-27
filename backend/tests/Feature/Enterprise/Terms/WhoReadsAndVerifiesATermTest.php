<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Terms;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Enterprise\Contracts\WhatWasAgreed;
use App\Domain\Legal\Documents\DocumentReadings;
use App\Models\Approval;
use App\Models\ConnectAccount;
use App\Models\EnterpriseTerm;
use App\Models\LegalDocument;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AgreementsOfTheWorld;
use Tests\TestCase;

/** A term costs what the archive asks for the amounts of its contract, and one person verifies it against words that are there. */
final class WhoReadsAndVerifiesATermTest extends TestCase
{
    use AgreementsOfTheWorld;
    use RefreshDatabase;

    /** Reads terms and keeps them, and neither sees what contracts are worth nor takes files away. */
    private const array KEEPS = [
        P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_KEEP_TERMS, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING, P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES, P::REPORTS_VIEW_COMBINED,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheAgreements();
    }

    #[Test]
    public function a_price_list_has_the_prices_that_are_in_its_currency(): void
    {
        $lists = $this->giveSource(ConnectAccount::query()->withoutGlobalScopes()->findOrFail($this->of['table']->connect_account_id), $this->ours, 'table', 'list-1');
        $this->takeIn($lists, 'listings', [['key' => 'k1', 'product_key' => 'k1', 'sku' => 'ABC', 'name' => 'Article', 'state' => 'live', 'price' => '4.000', 'currency' => 'USD']]);
        $this->bought('PO-1', '2026-05-10', 100);
        $this->linked();
        $paper = $this->contract('8. Prices are set out in the price list in Annex A, in USD, excluding VAT.');
        $id = $this->written($paper, 'price_list');
        $said = ['supplier' => $this->supplier(), 'owes' => 'they', 'from' => '2026-01-01'];
        $this->saysOf($id, $said + ['table' => $lists->id, 'body' => ['currency' => 'USD', 'tax' => 'net']])->assertOk();
        $this->assertSame(1, $this->on('GET', "terms/{$id}")->json('data.prices'));

        $this->saysOf($id, $said + ['body' => ['currency' => 'KWD', 'tax' => 'net']])->assertOk();
        $this->assertSame(0, $this->on('GET', "terms/{$id}")->json('data.prices'), 'Dollars do not become dinars.');
        $this->asksFor($id)->assertStatus(422);

        $this->saysOf($id, $said + ['body' => ['currency' => 'USD', 'tax' => 'net']])->assertOk();
        $this->asksFor($id)->assertOk();
        $this->answers($this->owner)->assertOk();
        $price = app(WhatWasAgreed::class)->priceOf($this->ours->id, 'thing:'.$this->supplier(), '9:s:abc', '1', '2026-05-10', null);
        $this->assertSame(['USD', true], [$price?->currency, str_starts_with((string) $price?->price, '4')]);
    }

    #[Test]
    public function a_term_is_read_with_the_right_to_the_amounts_and_all_of_the_text_with_the_right_to_the_file(): void
    {
        $this->bought('PO-1', '2026-02-10', 120_000);
        $this->linked();
        $words = self::REBATE."\n2. The Buyer pays a yearly fee of KWD 77,777 to account 0099.";
        $paper = $this->contract($words);
        $term = $this->agreed('', 'rebate', ['supplier' => $this->supplier(), 'body' => self::body()], $paper);

        // Without the amounts there is no term, no list of contracts and no number that follows.
        $plain = $this->userWith(self::KEEPS, [$this->books['ours']->id]);
        $this->on('GET', "terms/{$term->id}", by: $plain)->assertNotFound();
        $this->on('GET', "terms/papers/{$paper->id}", by: $plain)->assertNotFound();
        $this->assertStringNotContainsString('77,777', (string) $this->on('GET', 'terms', by: $plain)->getContent());

        // With them the passage of a term is read, and the rest of the contract is not.
        $reads = $this->userWith([...self::KEEPS, P::LEGAL_VIEW_FINANCIAL_EXPOSURE], [$this->books['ours']->id]);
        $this->on('GET', "terms/{$term->id}", by: $reads)->assertOk();
        $given = $this->on('GET', "terms/papers/{$paper->id}", by: $reads)->assertOk();
        $this->assertSame([[], 'text_is_the_file'], [$given->json('data.sentences'), $given->json('data.why_not.code')]);
        $this->assertStringNotContainsString('77,777', (string) $given->getContent());
        $this->on('POST', "terms/papers/{$paper->id}/write", ['at' => 0, 'kind' => 'rebate'], $reads)->assertStatus(422)->assertJsonPath('problems.0', 'text_is_the_file');
        $logged = fn (User $by): array => DB::table('audit_logs')->where('action', 'legal.document.downloaded')->where('user_id', $by->id)->pluck('context')->all();
        $this->assertSame([], $logged($reads));

        // Whoever may take the file away reads it, and that is written down as taking it.
        $all = $this->userWith([...self::KEEPS, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::LEGAL_MANAGE_DOCUMENTS], [$this->books['ours']->id]);
        $this->assertStringContainsString('77,777', (string) $this->on('GET', "terms/papers/{$paper->id}", by: $all)->assertOk()->getContent());
        $this->assertCount(1, $logged($all));
        $this->assertStringContainsString('enterprise.terms', (string) $logged($all)[0]);
    }

    #[Test]
    public function a_term_of_a_contract_the_reader_may_not_open_is_not_given_away_by_another(): void
    {
        [$old, $new] = $this->oneIsHidden();
        $this->on('GET', "terms/{$new->id}")->assertNotFound();
        $this->assertNull($this->on('GET', "terms/{$old->id}")->assertOk()->json('data.replaced_by'));
        $this->assertSame($new->id, $this->on('GET', "terms/{$old->id}", by: $this->opensAll())->json('data.replaced_by'));

        // One that says the same is not asked for, and why is told to whoever may know it.
        $id = $this->drafts($this->contract(self::REBATE, as: ['title' => 'Third']))[0]['id'];
        $this->saysOf($id, ['supplier' => $this->supplier(), 'owes' => 'they', 'from' => '2026-05-01', 'body' => self::body()])->assertOk();
        $this->assertNotContains($new->id, array_column($this->on('GET', "terms/{$id}")->json('data.could_replace'), 'id'));
        $this->asksFor($id)->assertStatus(422)->assertJsonPath('problems.0', 'not_for_you_to_ask');
        $this->asksFor($id, $this->opensAll())->assertStatus(422)->assertJsonPath('problems.0', 'says_the_same_days');
    }

    #[Test]
    public function what_a_draft_replaces_stays_where_its_editor_may_not_know_of_it(): void
    {
        [, $new] = $this->oneIsHidden();
        $id = $this->drafts($this->contract(self::REBATE, as: ['title' => 'Third']))[0]['id'];
        $said = ['supplier' => $this->supplier(), 'owes' => 'they', 'from' => '2026-05-15', 'body' => self::body()];
        $this->saysOf($id, $said + ['replaces' => $new->id], $this->opensAll())->assertOk();
        $this->assertNull($this->on('GET', "terms/{$id}")->assertOk()->json('data.replaces'));
        $this->saysOf($id, $said + ['replaces' => null])->assertOk();
        $this->assertSame($new->id, $this->on('GET', "terms/{$id}", by: $this->opensAll())->json('data.replaces'));
    }

    /** 200,000 of 2025 bring 10,000, and there are 200 days to ask for them: up to 19 July 2026. */
    #[Test]
    public function the_last_day_to_ask_stays_after_a_term_ended(): void
    {
        $term = $this->ofLastYear();
        $this->assertSame([['2026-07-19'], ['2026-07-19']], [$this->lastDays(), $this->due('2025-01-01', '2026-06-01')]);
        $this->on('POST', "terms/{$term->id}/end", ['last_day' => '2026-05-31'])->assertOk();
        $this->assertContains('2026-07-19', $this->lastDays());
        $this->assertContains('2026-07-19', $this->due('2025-01-01', '2026-06-01'));
        $this->assertContains('2026-07-19', $this->due('2026-06-01', '2026-06-01'), 'Also when somebody asks about days it no longer speaks for.');
    }

    #[Test]
    public function the_last_day_to_ask_stays_after_a_newer_term_took_over(): void
    {
        $term = $this->ofLastYear();
        $this->agreed(self::REBATE, 'rebate', ['supplier' => $this->supplier(), 'from' => '2026-01-01', 'replaces' => $term->id, 'body' => self::body()]);
        $this->assertSame(EnterpriseTerm::REPLACED, $term->refresh()->state);
        $this->assertSame([['2026-07-19'], ['2026-07-19']], [$this->lastDays(), $this->due('2026-01-01', '2026-06-01')]);
    }

    /** The second answer is whole before the first one has the term, and after it looked. */
    #[Test]
    public function of_two_terms_that_say_the_same_only_one_is_verified_whenever_they_are_answered(): void
    {
        $this->bought('PO-1', '2026-02-10', 120_000);
        $this->linked();
        $ids = [];

        foreach ([1, 2] as $_) {
            $ids[] = $id = $this->drafts($this->contract(self::REBATE))[0]['id'];
            $this->saysOf($id, ['supplier' => $this->supplier(), 'owes' => 'they', 'from' => '2026-01-01', 'body' => self::body()])->assertOk();
            $this->asksFor($id)->assertOk();
        }

        $gate = app(ApprovalGate::class);
        $first = Approval::query()->withoutGlobalScopes()->where('status', Approval::PENDING)->oldest('id')->firstOrFail();
        $second = Approval::query()->withoutGlobalScopes()->where('status', Approval::PENDING)->latest('id')->firstOrFail();
        $isDone = false;
        Event::listen(QueryExecuted::class, function (QueryExecuted $ran) use (&$isDone, $gate, $second): void {
            if (! $isDone && in_array('enterprise_terms', $ran->bindings, true) && str_contains($ran->sql, 'pg_advisory_xact_lock')) {
                $isDone = true;
                $gate->approve((int) $second->id, $this->owner, (string) $second->payload_digest, 'read');
            }
        });
        $gate->approve((int) $first->id, $this->owner, (string) $first->payload_digest, 'read');
        $this->assertTrue($isDone);
        $states = EnterpriseTerm::query()->withoutGlobalScopes()->whereIn('id', $ids)->orderBy('id')->pluck('state')->all();
        $this->assertSame([1, Approval::PENDING, Approval::APPROVED], [count(array_keys($states, EnterpriseTerm::VERIFIED, true)), $first->refresh()->status, $second->refresh()->status]);
    }

    #[Test]
    public function a_term_whose_words_are_gone_says_so_and_waits_until_they_are_back(): void
    {
        $this->bought('PO-1', '2026-02-10', 120_000);
        $this->linked();
        $paper = $this->contract(self::REBATE);
        $id = $this->drafts($paper)[0]['id'];
        $said = ['supplier' => $this->supplier(), 'owes' => 'they', 'from' => '2026-01-01'];
        $this->saysOf($id, $said + ['body' => self::body(['steps' => [['from' => '100000', 'percent' => '50']]])])->assertOk();
        $this->assertSame(['50'], $this->on('GET', "terms/{$id}")->json('data.not_in_passage'));
        $this->asksFor($id)->assertOk();

        app(DocumentReadings::class)->discardWords($paper);
        $told = $this->on('GET', "terms/{$id}")->json('data');
        $this->assertSame([null, null], [$told['not_in_passage'], $told['passage']['words']], 'Not that every number stands there.');
        $this->answers($this->owner)->assertStatus(422);
        $this->assertNotSame(EnterpriseTerm::VERIFIED, EnterpriseTerm::query()->withoutGlobalScopes()->findOrFail($id)->state);

        $other = $this->contract(self::REBATE);
        $id = $this->drafts($other)[0]['id'];
        $this->saysOf($id, ['from' => '2027-01-01', 'body' => self::body()] + $said)->assertOk();
        app(DocumentReadings::class)->discardWords($other);
        $this->asksFor($id)->assertStatus(422)->assertJsonPath('problems.0', 'passage_is_gone');
    }

    /** @return array{0: EnterpriseTerm, 1: EnterpriseTerm} one the insider may open, and the newer one that he may not */
    private function oneIsHidden(): array
    {
        $this->bought('PO-1', '2026-02-10', 120_000);
        $this->linked();
        $old = $this->agreed('', 'rebate', ['supplier' => $this->supplier(), 'body' => self::body()], $this->contract(self::REBATE, as: ['title' => 'Open one']));
        $secret = $this->contract(self::REBATE, as: ['title' => 'Secret one']);
        $was = $this->insider;
        $this->insider = $this->opensAll();
        $new = $this->agreed('', 'rebate', ['supplier' => $this->supplier(), 'from' => '2026-05-01', 'replaces' => $old->id, 'body' => self::body()], $secret);
        $this->insider = $was;
        DB::table('legal_documents')->where('id', $secret->id)->update(['privileged_at' => now(), 'privileged_by' => $this->owner->id, 'privilege_reason' => 'Advice was asked on it.']);

        return [$old, $new];
    }

    private function ofLastYear(): EnterpriseTerm
    {
        $this->bought('PO-1', '2025-06-10', 200_000);
        $this->linked();

        return $this->agreed(self::REBATE, 'rebate', ['supplier' => $this->supplier(), 'from' => '2025-01-01', 'claim_days' => 200, 'body' => self::body()]);
    }

    /** @return list<string> the last days to ask that the calendar shows */
    private function lastDays(): array
    {
        $this->app->forgetScopedInstances();
        $entries = $this->actingAs($this->insider)->getJson('/api/v1/legal/calendar?from=2026-06-01&to=2026-12-31&kinds[]=agreed_term')->assertOk()->json('data.entries');

        return array_values(array_map(static fn (array $one): string => $one['on'], array_filter($entries, static fn (array $one): bool => str_contains((string) json_encode($one), 'claim_by'))));
    }

    /** @return list<string> the days the page of agreements shows */
    private function due(string $from, string $to): array
    {
        $this->app->forgetScopedInstances();

        return array_map(static fn (array $row): string => $row['cells']['day'], $this->page('agreements', ['start' => $from, 'end' => $to])['blocks']['due']['rows'] ?? []);
    }

    private function opensAll(): User
    {
        return $this->opensAll ??= $this->userWith([...self::KEEPS, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::LEGAL_MANAGE_DOCUMENTS, P::LEGAL_VIEW_PRIVILEGED], [$this->books['ours']->id]);
    }

    private ?User $opensAll = null;

    private function written(LegalDocument $paper, string $kind): int
    {
        $at = $this->on('GET', "terms/papers/{$paper->id}")->assertOk()->json('data.sentences.0.at');

        return $this->on('POST', "terms/papers/{$paper->id}/write", ['at' => $at, 'kind' => $kind])->assertCreated()->json('data.id');
    }

    private function bought(string $number, string $on, int $pieces): void
    {
        $this->ordered($this->of['table'], $number, $on, null, [], [['key' => 'a', 'sku' => 'ABC', 'quantity' => $pieces, 'received' => 0, 'unit_price' => '1.000']]);
    }

    /** @return array<string, mixed> */
    private static function body(array $as = []): array
    {
        return $as + ['steps' => [['from' => '100000', 'percent' => '5', 'is_over' => true]], 'on' => 'whole', 'measure' => 'amount', 'by' => 'year', 'counts' => 'ordered', 'currency' => 'KWD', 'tax' => 'net', 'less_returns' => true];
    }
}
