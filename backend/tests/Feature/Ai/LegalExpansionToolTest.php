<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\StudyLibrary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\AsksTheAssistant;
use Tests\TestCase;

/**
 * Asked about opening a company somewhere, the assistant cites what was approved and declines the rest.
 *
 * Three places, all invented: one with an approved rate, one whose research nobody has reviewed, and
 * one nobody has looked at. The last two are where a model would be most tempted to help.
 */
final class LegalExpansionToolTest extends TestCase
{
    use AsksAScenario, AsksTheAssistant, RefreshDatabase;

    private const UNREVIEWED = 'A fee of 98,765 is said to apply.';

    /** @var list<int> */
    private array $companyIds = [];

    private LegalRuleVersion $rate;

    private Jurisdiction $covered;

    private Jurisdiction $unreviewed;

    private Jurisdiction $empty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [, $first] = $this->seedCompanies();
        $this->companyIds = [(int) $first->id];

        $this->covered = $this->place('AE', 'Aland');
        $this->unreviewed = $this->place('BH', 'Bland');
        $this->empty = $this->place('SA', 'Cland');

        $this->rate = $this->pack($this->covered, 'corporate_tax', [
            'corporate_tax.rate' => [RuleOutcome::RATE, ['rate' => '11', 'unit' => 'percent', 'taxable_base' => 'taxable_profit', 'tax' => TaxType::CORPORATE_INCOME]],
        ])['corporate_tax.rate'];

        ExpansionFact::query()->create([
            'jurisdiction_id' => $this->unreviewed->id,
            'dimension' => ExpansionDimension::BANKING,
            'statement' => self::UNREVIEWED,
            'statement_ar' => self::UNREVIEWED,
            'provenance' => 'ai_proposed',
            'needs_expert_verification' => true,
            'as_of' => '2026-06-01',
            'recorded_at' => now(),
        ]);
    }

    #[Test]
    public function a_covered_place_is_answered_with_the_version_and_the_source_of_each_line(): void
    {
        $result = $this->look(['places' => ['AE']]);
        $place = $result->data['findings'][0];

        self::assertTrue($place['anything_approved']);
        self::assertSame('11', $place['rules'][0]['rate']);
        self::assertSame((int) $this->rate->id, $place['rules'][0]['rule_version_id']);
        self::assertNotSame([], $place['rules'][0]['source_version_ids']);

        // The line in the answer resolves to the version, because the application put it there.
        self::assertSame([[
            'kind' => 'legal_rule_version',
            'id' => (int) $this->rate->id,
            'label' => 'Aland: '.$place['rules'][0]['title'].' ('.$place['rules'][0]['rule_version_label'].')',
        ]], $result->sources);

        // There is no company yet, so nothing here is settled for one.
        self::assertSame(GroundingGate::UNCERTAIN, $place['grounding']['state']);
        self::assertSame((int) $this->rate->id, $place['grounding']['rule_version_id']);

        // The taxes no rule speaks on are named, since a tax left out reads as one not charged.
        self::assertContains('no_approved_rule_states_it', array_column($place['not_on_record'], 'because'));
        self::assertSame(LegalDisclosure::statement(), $result->note);
        self::assertSame(Classification::INTERNAL, $result->classification);
    }

    #[Test]
    public function a_place_with_nothing_approved_is_declined_by_name_and_never_estimated(): void
    {
        $result = $this->look(['places' => ['SA', 'BH', 'QX']]);

        self::assertSame(['SA', 'BH', 'QX'], $result->data['nothing_approved_for']);
        self::assertSame(GroundingGate::REFUSED, $result->data['grounding']['state']);
        self::assertSame([], $result->sources);

        foreach ($result->data['findings'] as $place) {
            self::assertFalse($place['anything_approved']);
            self::assertSame([[], [], []], [$place['research'], $place['rules'], $place['not_on_record']]);
            self::assertSame(GroundingGate::REFUSED, $place['grounding']['state']);
        }

        // Research nobody reviewed is not handed to a model as if it were an answer.
        self::assertStringNotContainsString('98,765', json_encode($result->payload(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        foreach (['en' => ['Cland', 'Bland', 'QX'], 'ar' => ['Cland', 'Bland', 'QX']] as $language => $names) {
            foreach ($names as $name) {
                self::assertStringContainsString($name, $result->note[$language]);
            }
        }
    }

    #[Test]
    public function one_covered_place_beside_an_empty_one_does_not_lend_it_anything(): void
    {
        $result = $this->look(['places' => ['AE', 'SA']]);

        self::assertSame(['SA'], $result->data['nothing_approved_for']);
        self::assertSame([], $result->data['findings'][1]['rules']);
        self::assertTrue($result->data['nothing_is_ranked']);
        self::assertStringContainsString('Cland', $result->note['en']);
        self::assertStringNotContainsString('Aland', $result->note['en']);
    }

    /** The whole turn: the question, the specialist, the lookup, the note and the citation. */
    #[Test]
    public function the_assistant_carries_the_refusal_and_the_citation_into_its_answer(): void
    {
        $this->switchTheAssistantOn();
        $reader = $this->reader();

        $answer = $this->ask($reader, 'What do we need to open a company in Cland or Aland?', [
            $this->modelCalls('legal_expansion', ['places' => ['SA', 'AE']]),
            // The worst it could do: fill the gap from what it has read elsewhere.
            $this->modelSays('Aland charges 11 percent on profits. Cland charges 43.75 percent.'),
        ]);

        self::assertTrue($answer->wasAnswered(), (string) $answer->detail);
        self::assertSame(AgentRegistry::LEGAL, $answer->task?->agent->key);
        self::assertSame('legal_expansion', $answer->task->task);

        $sent = json_encode($this->sentToTheModel(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('legal_expansion', $sent);
        self::assertStringContainsString('nothing_approved_for', $sent);

        self::assertContains('legal_rule_version', array_column($answer->sources, 'kind'));
        self::assertContains((string) $this->rate->id, array_map(strval(...), array_column($answer->sources, 'record_id')));

        // Whatever the model wrote, the reader is told nothing is approved for that place, and that
        // the figure given for it was measured by nobody.
        self::assertStringContainsString('Nothing has been approved here for Cland', json_encode($answer->notes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        self::assertNotSame([], $answer->unverifiedFigures);
        self::assertStringNotContainsString('11', implode(' ', $answer->unverifiedFigures));
    }

    #[Test]
    public function a_saved_study_is_read_by_its_number_and_its_title_stays_here(): void
    {
        $author = $this->reader();
        $this->reach($author);
        [$study, $problems] = app(StudyLibrary::class)->save([
            'title' => 'For the Example family', 'title_ar' => 'لعائلة المثال', 'reporting_currency' => 'KWD',
            'jurisdiction_ids' => [(int) $this->covered->id, (int) $this->empty->id],
            'profile' => ['activities' => ['trading'], 'owner_nationalities' => ['KW'], 'intended_ownership_percent' => '100'],
        ], $author);
        self::assertSame([], $problems);

        $listed = $this->look([], $author);
        self::assertSame([['study' => (int) $study->id, 'places' => ['AE', 'SA'], 'recorded_on' => now()->toDateString()]], $listed->data['studies']);

        $told = $this->look(['study' => (int) $study->id], $author);
        self::assertSame(['AE', 'SA'], array_column($told->data['findings'], 'place'));
        self::assertSame((int) $study->id, $told->data['study']);

        foreach ([$listed, $told] as $result) {
            self::assertStringNotContainsString('Example', json_encode($result->payload(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }

        // Somebody else's, about no company: absent, exactly as a number that never existed is.
        $stranger = $this->reader();
        $this->reach($stranger);
        self::assertSame([], $this->look([], $stranger)->data['studies']);

        foreach ([(int) $study->id, 999_999] as $number) {
            try {
                $this->look(['study' => $number], $stranger);
                self::fail('study '.$number.' was read');
            } catch (ToolRefused $refused) {
                self::assertStringContainsString('There is no study numbered', $refused->getMessage().json_encode($refused));
            }
        }
    }

    #[Test]
    public function a_reader_without_the_centre_is_not_told_the_lookup_exists(): void
    {
        $outsider = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW], $this->companyIds);

        self::assertNotContains('legal_expansion', array_column($this->offeredTo($outsider), 'name'));
        self::assertContains('legal_expansion', array_column($this->offeredTo($this->reader()), 'name'));

        $this->expectException(ToolRefused::class);
        app(ToolRegistry::class)->invoke('legal_expansion', ['places' => ['AE']], $this->contextOf($outsider));
    }

    #[Test]
    public function a_wrong_shape_or_too_many_places_is_refused_in_words(): void
    {
        foreach ([['places' => 'AE'], ['places' => [['AE']]], ['places' => ['AE', 'BH', 'SA', 'KW', 'QA']]] as $arguments) {
            try {
                $this->look($arguments);
                self::fail('accepted '.json_encode($arguments));
            } catch (ToolRefused) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @param  array<string, mixed>  $arguments */
    private function look(array $arguments, ?User $reader = null): ToolResult
    {
        return app(ToolRegistry::class)->invoke('legal_expansion', $arguments, $this->contextOf($reader ?? $this->reader()));
    }

    /** @return list<array<string, mixed>> */
    private function offeredTo(User $reader): array
    {
        return array_map(static fn (array $tool): array => $tool['function'] ?? $tool, app(ToolRegistry::class)->definitions($this->contextOf($reader)));
    }

    private function contextOf(User $reader): ToolContext
    {
        $this->reach($reader);

        return new ToolContext($reader, app(CompanyContext::class)->resolve($reader, null), 'en');
    }

    private function reach(User $reader): void
    {
        app(CompanyContext::class)->resolve($reader, null);
        app(LegalEntityContext::class)->resolve($reader);
    }

    private function reader(): User
    {
        return $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW], $this->companyIds);
    }
}
