<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Status\EvaluationReplay;
use App\Jobs\EvaluateLegalObligations;
use App\Models\CrossBorderDetermination;
use App\Models\Jurisdiction;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TradesAcrossBorders;
use Tests\TestCase;

/**
 * A duty abroad that follows from a shipment or from having people there, in the one list of duties.
 *
 * Every rule here is invented. What is under test is that such a duty comes only from an approved
 * rule of that country, that it names the shipment behind it, and that the country's other rules
 * stay where they are.
 */
final class CrossBorderObligationTest extends TestCase
{
    use RefreshDatabase;
    use TradesAcrossBorders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startTrading();
    }

    /**
     * An invented duty to file every quarter, on the condition given.
     *
     * @param  array<string, mixed>  $more
     */
    private function filing(Jurisdiction $country, array $more): int
    {
        static $sequence = 0;
        $sequence++;

        return (int) $this->approvedRule($country, 'filing_requirement', [
            'form' => 'A fixture return '.$sequence, 'frequency' => 'quarter',
        ], ...['key' => 'fixture.foreign.filing_'.$sequence, 'packCode' => 'FIX.foreign_'.$sequence, ...$more])->id;
    }

    /** @return array<string, mixed> a rule about goods that arrive in a country */
    private function goodsArrivingIn(string $code): array
    {
        return [
            'expression' => ['all' => [
                ['compare' => ['input' => 'kind', 'op' => '=', 'value' => 'goods']],
                ['compare' => ['input' => 'to', 'op' => '=', 'value' => $code]],
            ]],
            'inputs' => [
                'kind' => ['type' => 'string', 'source' => 'record', 'record_key' => 'supply_kind'],
                'to' => ['type' => 'country_code', 'source' => 'record', 'record_key' => 'destination_country'],
            ],
        ];
    }

    /** Evaluate the entity as the nightly run does: as nobody, with no company chosen. */
    private function evaluate(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance(LegalEntityContext::class);
        $this->app->forgetInstance(CompanyContext::class);

        app()->call([new EvaluateLegalObligations((int) $this->entity->id), 'handle']);
    }

    /** @return Collection<int, LegalObligation> */
    private function abroad(): Collection
    {
        return LegalObligation::query()->withoutGlobalScopes()->where('jurisdiction_id', $this->there->id)->orderBy('id')->get();
    }

    private function exported(string $date = '2026-11-10', string $to = 'AE'): int
    {
        $invoice = $this->document($this->party($to), $date);
        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => $to]);

        return $invoice;
    }

    #[Test]
    public function an_export_raises_the_destination_obligation_only_from_an_approved_rule(): void
    {
        $this->filing($this->there, [...$this->goodsArrivingIn('AE'), 'activate' => false, 'publish' => false]);
        $invoice = $this->exported();
        $this->evaluate();
        self::assertCount(0, $this->abroad(), 'a rule nobody approved raised a duty');

        $version = $this->filing($this->there, ['packCode' => 'FIX.approved', 'topic' => 'customs_and_trade', ...$this->goodsArrivingIn('AE')]);
        $this->evaluate();

        $raised = $this->abroad();
        self::assertCount(1, $raised);
        self::assertSame('yes', $raised[0]->applicability);
        self::assertSame($version, (int) $raised[0]->determined_rule_version_id);

        // The shipment says which duties it raised, and the list counts them.
        $page = $this->ask($this->reader, 'GET', $this->crossings("documents/{$invoice}"))->json('data');
        self::assertSame([(int) $raised[0]->id], array_column($page['obligations'], 'id'));
        self::assertSame(1, $this->ask($this->reader, 'GET', $this->crossings('?direction=export'))->json('data.0.obligations'));
    }

    #[Test]
    public function a_foreign_registration_duty_appears_in_the_shared_obligation_list(): void
    {
        $this->filing($this->there, $this->goodsArrivingIn('AE'));
        $this->exported();
        $this->evaluate();
        $written = $this->abroad()->map->getAttributes()->all();
        $this->evaluate();

        self::assertSame($written, $this->abroad()->map->getAttributes()->all(), 'evaluating again changed something');

        $list = $this->ask($this->reader, 'GET', 'obligations')->assertOk();
        self::assertSame(['AE'], array_column($list->json('data'), 'jurisdiction'));
    }

    /** The answer names the shipment it came from, and can be worked out again after that one is described otherwise. */
    #[Test]
    public function an_answer_that_a_shipment_decided_can_be_worked_out_again(): void
    {
        $this->filing($this->there, $this->goodsArrivingIn('AE'));
        $invoice = $this->exported();
        $this->evaluate();

        $kept = LegalObligationEvaluation::query()->withoutLegalEntityScope()->sole();
        self::assertSame('yes', $kept->applicability);

        $this->describe($invoice, ['supply_kind' => 'service', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);
        $again = app(EvaluationReplay::class)->replay($kept->fresh());

        self::assertSame([EvaluationReplay::SAME, 'yes', []], [$again['verdict'], $again['applicability'], $again['problems']]);
    }

    /** What a country asks of everybody in it is not asked of somebody who ships to it. */
    #[Test]
    public function shipping_to_a_country_brings_no_duty_of_the_businesses_in_it(): void
    {
        $this->filing($this->there, ['expression' => ['always' => true]]);
        $this->exported();
        $this->evaluate();

        self::assertCount(0, $this->abroad());
    }

    #[Test]
    public function a_shipment_of_another_quarter_raises_nothing_in_this_one(): void
    {
        $this->filing($this->there, $this->goodsArrivingIn('AE'));
        $this->exported('2026-05-10');

        app(ObligationEngine::class)->evaluateEntity($this->entity, CarbonImmutable::parse('2026-12-20'));
        self::assertCount(0, $this->abroad());

        app(ObligationEngine::class)->evaluateEntity($this->entity, CarbonImmutable::parse('2026-06-20'));
        self::assertSame(['2026-04-01'], $this->abroad()->map(static fn (LegalObligation $row): string => $row->period_start->toDateString())->all());
    }

    /** One shipment nobody described properly may be the one that brings the duty. */
    #[Test]
    public function a_shipment_with_something_missing_leaves_the_duty_open_and_says_what(): void
    {
        $this->filing($this->there, $this->goodsArrivingIn('AE'));
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, ['destination_country' => 'AE']);
        $this->evaluate();

        self::assertSame(['unknown'], $this->abroad()->pluck('applicability')->all());
        self::assertSame(['kind' => 'nobody_recorded_it'], $this->abroad()[0]->applicability_reason['gaps']);

        // Another one that settles it.
        $this->exported('2026-11-20');
        $this->evaluate();
        self::assertSame(['yes'], $this->abroad()->pluck('applicability')->all());
    }

    #[Test]
    public function people_abroad_bring_the_duty_that_asks_about_them(): void
    {
        $this->filing($this->there, [
            'expression' => ['compare' => ['input' => 'people', 'op' => '>=', 'value' => '3']],
            'inputs' => ['people' => ['type' => 'integer', 'source' => 'record', 'record_key' => 'personnel_count']],
        ]);
        $this->ask($this->clerk, 'POST', $this->presencesPath(), [
            'jurisdiction_id' => $this->there->id, 'kind' => 'personnel', 'personnel_count' => 4, 'effective_from' => '2026-01-01',
        ])->assertCreated();
        $this->evaluate();

        self::assertSame(['yes'], $this->abroad()->pluck('applicability')->all());
        self::assertSame(
            [(int) $this->abroad()[0]->id],
            array_column($this->ask($this->reader, 'GET', $this->presencesPath())->json('data.0.obligations'), 'id'),
        );
    }

    /** The nightly run gives the answers again and writes only what changed. */
    #[Test]
    public function the_nightly_run_asks_again_as_nobody_and_keeps_only_what_changed(): void
    {
        $this->exported();
        $this->evaluate();
        $first = CrossBorderDetermination::query()->withoutGlobalScopes()->orderBy('id')->get();

        self::assertSame(['customs_and_origin', 'place_of_supply'], $first->pluck('question')->sort()->values()->all());
        self::assertSame(['undetermined'], $first->pluck('status')->unique()->all());
        self::assertNull($first[0]->determined_by);

        // The customer's country was read although nobody is signed in and no company is chosen.
        self::assertSame('AE', $first->firstWhere('question', 'place_of_supply')->case_put['values']['customer_country']);

        $this->evaluate();
        self::assertSame($first->count(), CrossBorderDetermination::query()->withoutGlobalScopes()->count());

        $this->treatmentRule($this->there, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'destination_country');
        $this->evaluate();
        $standing = CrossBorderDetermination::query()->withoutGlobalScopes()->standing()->where('question', 'place_of_supply')->sole();
        self::assertSame(['determined', 'AE'], [$standing->status, $standing->outcome]);
        self::assertSame($first->count() + 1, CrossBorderDetermination::query()->withoutGlobalScopes()->count());

        // A run for a past period says what was owed then. It does not replace what stands today.
        app()->call([new EvaluateLegalObligations((int) $this->entity->id, '2026-01-31'), 'handle']);
        self::assertSame($first->count() + 1, CrossBorderDetermination::query()->withoutGlobalScopes()->count());
    }
}
