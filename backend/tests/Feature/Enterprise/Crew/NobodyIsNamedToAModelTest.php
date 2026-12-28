<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTools;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Intake\Persons;
use App\Domain\Workforce\Skills\Library\Connected;
use App\Models\FabricEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CrewWorld;
use Tests\Support\EverythingOfACompany;
use Tests\TestCase;

/** Of whoever bought something an employee is told a number at most, and what leaves for a model names nobody the company deals with. */
final class NobodyIsNamedToAModelTest extends TestCase
{
    use CrewWorld;
    use EverythingOfACompany;
    use RefreshDatabase;

    private const string EMAIL = 'zubaida.inventson@customers.example';

    private const string PHONE = '+965 5000 7788';

    /** What would tell who it is: a piece of the address, of the number, of the name and of what the bank wrote. */
    private const array TRACES = ['ubaida', 'nventson', '50007788', '5000 7788', 'customers.example', 'TRF FROM'];

    #[Test]
    public function whoever_may_see_everything_is_told_by_no_tool_who_somebody_is(): void
    {
        $this->openTheCrew();
        $this->everything($this->ours);
        $somebody = $this->unattended($this->ours, fn (): string => (string) app(Persons::class)->digest((int) $this->ours->id, 'customer', self::EMAIL));
        $on = now()->subDays(4)->toIso8601ZuluString();

        foreach (['7001', '7002'] as $key) {
            $this->takeIn($this->of['store'], 'orders', [[
                'key' => $key, 'number' => $key, 'seen_at' => $on, 'placed_at' => $on, 'state' => 'completed', 'payment_state' => 'paid', 'currency' => 'KWD', 'total' => '71.500', 'customer' => $somebody, 'city' => self::PHONE,
                'coupon' => self::EMAIL, 'came_campaign' => 'mailto:'.self::EMAIL, 'customer_name' => 'Zubaida Inventson',
                'children' => ['order_lines' => [['key' => 'a', 'quantity' => 1, 'total' => '71.500', 'name' => 'Engraved for '.self::EMAIL]]],
            ]]);
        }

        $this->takeIn($this->of['bank'], 'movements', [['key' => 'm9', 'state' => 'booked', 'booked_on' => now()->subDays(3)->toDateString(), 'seen_at' => $on, 'amount' => '71.500', 'currency' => 'KWD', 'kind' => 'transfer', 'about' => 'TRF FROM ZUBAIDA INVENTSON']]);

        $told = [];

        foreach (array_keys(app(Views::class)->all()) as $view) {
            $told['view '.$view] = $this->saidBy('enterprise_views', ['view' => $view]);
        }

        foreach (FabricEntity::KINDS as $kind) {
            $told['things '.$kind] = $this->saidBy('enterprise_things', ['kind' => $kind]);
            // Whom it is asked for by an address or a number is not found by it either.
            $told['found '.$kind] = $this->saidBy('enterprise_things', ['kind' => $kind, 'search' => 'zubaida']);
        }

        foreach (['enterprise_cases', 'enterprise_events', 'enterprise_terms', 'enterprise_procedures', 'enterprise_sources'] as $tool) {
            $told[$tool] = $this->saidBy($tool);
        }

        foreach ($told as $where => $said) {
            foreach (self::TRACES as $trace) {
                $this->assertStringNotContainsStringIgnoringCase($trace, (string) $said, $where);
            }

            // Not even what stands for a person where it is kept.
            $this->assertDoesNotMatchRegularExpression('/\b[etasnx][0-9a-f]{64}\b/', (string) $said, $where);
        }

        // The amount at the bank is told, and that something beside it was not.
        $bank = json_decode((string) $told['view treasury.movements'], true);
        $this->assertTrue($bank['something_is_held_back']);
        $this->assertNotContains('words', array_column($bank['tables'][array_search('movements', array_column($bank['tables'], 'key'), true)]['columns'], 'key'));
        $this->assertStringContainsString('71.5', implode('', $told), 'What was bought is told, so the orders of somebody were read.');
        $this->assertGreaterThan(40, count(array_filter($told, static fn (?string $said): bool => $said !== null)));
    }

    #[Test]
    public function what_leaves_for_a_model_has_the_figures_and_none_of_the_names(): void
    {
        $this->openTheCrew();
        $this->everything($this->ours);
        $gone = '';
        $before = '';

        foreach ([['enterprise_things', ['kind' => 'campaign']], ['enterprise_things', ['kind' => 'supplier']], ['enterprise_views', ['view' => 'marketing.campaigns']], ['enterprise_views', ['view' => 'supply.suppliers']]] as [$tool, $arguments]) {
            $minimiser = new Minimiser;
            $ask = fn () => app(ToolRegistry::class)->invoke($tool, $arguments, new ToolContext($this->insider, app(CompanyContext::class), 'en'), $minimiser);
            $said = (string) json_encode(app(LegalEntityContext::class)->runOverThese($this->insider, [(int) $this->ours->id], $ask)->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $left = $minimiser->apply(Minimiser::scrubContacts($said));
            $before .= $said;
            $gone .= $left;
            $this->assertSame([], $minimiser->surviving($left), $tool);
        }

        foreach (['Invented campaign', 'Invented mill', $this->ours->displayName('en'), $this->ours->displayName('ar')] as $name) {
            $this->assertStringContainsString($name, $before, 'It was told to whoever may read it.');
            $this->assertStringNotContainsString($name, $gone);
        }

        $this->assertStringContainsString('"figures"', $gone);
    }

    /** What a law protects about somebody is asked of no source and by no skill, so nobody can be sorted by it. */
    #[Test]
    public function there_is_no_field_no_question_and_no_input_for_what_a_law_protects(): void
    {
        $protected = '/(?:^|_)(?:gender|sex|age|born|birth|birthday|religion|faith|nationality|ethnic\w*|race|tribe|health|illness|disab\w*|marital|married|pregnan\w*|politic\w*|orientation)(?:_|$)/';
        $asked = [];

        foreach (Datasets::all() as $set) {
            foreach ([$set, ...array_values($set->children)] as $one) {
                $asked[$set->key.' '.$one->key] = array_keys($one->fields);
            }
        }

        foreach (EnterpriseTools::ALL as $tool) {
            $asked[$tool] = array_keys(app($tool)->schema()['properties']);
        }

        foreach (Connected::skills() as $skill) {
            $asked[$skill->definition()->key] = array_keys($skill->definition()->input['properties'] ?? []);
        }

        $this->assertSame([], array_filter(array_map(static fn (array $words): array => array_values(preg_grep($protected, $words) ?: []), $asked)));
        $this->assertNotSame([], preg_grep($protected, ['customer_gender', 'age', 'birth_day']));
        $this->assertGreaterThan(200, count(array_merge(...array_values($asked))));
    }

    /** @param  array<string, mixed>  $arguments */
    private function saidBy(string $tool, array $arguments = []): ?string
    {
        // Each is the first question of a turn: how many one turn may ask is held elsewhere.
        $this->app->forgetInstance(ToolRegistry::class);

        try {
            return (string) json_encode($this->asks($tool, $arguments)->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (ToolRefused $refused) {
            // A page about one record has to be told which. Whatever else went wrong is a fault.
            $this->assertSame(ToolRefused::BAD_ARGUMENTS, $refused->reason, $tool.' '.json_encode($arguments));

            return null;
        }
    }
}
