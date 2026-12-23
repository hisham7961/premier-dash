<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Tools\AdvisorPackOffer;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\AiConversation;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * A legal answer is about one legal person, or about several for a reader who may read them together.
 *
 * Naming several without that permission is refused before anything is narrowed. Reaching several
 * without naming any is refused by each lookup, and the reader is told what to do about it.
 */
final class LegalAnswerAboutSeveralEntitiesTest extends TestCase
{
    use AsksTheAssistant;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const ASK = '/api/v1/ai/conversations/ask';

    private const QUESTION = 'What is our current legal standing?';

    private const NORTH = 'Northern Entity';

    private const SOUTH = 'Southern Entity';

    /** They read the law, a market or one paper, and put no two legal persons together. */
    private const ABOUT_NOBODY_OR_ONE = ['legal_law', 'legal_expansion', 'legal_contract_review'];

    private Company $company;

    private LegalEntity $north;

    private LegalEntity $south;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->company, $other] = $this->seedCompanies();
        $this->north = $this->entityOf($this->company, self::NORTH);
        $this->south = $this->entityOf($other, self::SOUTH);
        $this->switchTheAssistantOn();
    }

    #[Test]
    public function naming_several_is_refused_before_anything_is_narrowed_and_nothing_is_asked(): void
    {
        $reader = $this->reader(mayCombine: false);
        $this->instance(Answers::class, $this->answererThat([['legal_standing' => []]]));

        // The last names a number nobody ever used. Narrowed first, it would be a question about one.
        foreach (['all', [$this->north->id, $this->south->id], [$this->north->id, 900001]] as $named) {
            $this->actingAs($reader)->postJson(self::ASK, ['question' => self::QUESTION, 'entities' => $named])
                ->assertForbidden()->assertJsonPath('error', 'combined_scope_forbidden');
        }

        self::assertSame(0, AiConversation::query()->count());
        self::assertSame([], $this->sentToTheModel());
    }

    #[Test]
    public function reaching_several_without_naming_any_is_refused_by_every_lookup_that_would_put_them_together(): void
    {
        $registry = app(ToolRegistry::class);
        $lookups = array_diff(array_filter($registry->keys(), static fn (string $key): bool => str_starts_with($key, 'legal_')), self::ABOUT_NOBODY_OR_ONE);
        // Each takes of these what it declares.
        $asked = ['from' => '2026-01-01', 'to' => '2026-06-30', 'purpose' => (string) array_key_first(app(AdvisorPackOffer::class)->purposes())];
        self::assertContains('legal_standing', $lookups);

        $refused = $this->scopeOf($this->reader(mayCombine: false));
        self::assertCount(2, app(LegalEntityContext::class)->ids(), 'this reader was to reach both');

        foreach ($lookups as $key) {
            try {
                $registry->restrictedTo([$key])->invoke($key, $asked, $refused);
                self::fail("{$key} put two legal persons into one answer");
            } catch (ToolRefused $refusal) {
                self::assertSame(ToolRefused::SEVERAL_ENTITIES, $refusal->reason, $key);
            }
        }

        $allowed = $this->scopeOf($this->reader(mayCombine: true));

        foreach ($lookups as $key) {
            try {
                $registry->restrictedTo([$key])->invoke($key, $asked, $allowed);
            } catch (ToolRefused $refusal) {
                self::assertNotSame(ToolRefused::SEVERAL_ENTITIES, $refusal->reason, $key);
            }
        }
    }

    #[Test]
    public function the_reader_is_told_what_to_do_and_nothing_of_either_goes_out(): void
    {
        $reader = $this->reader(mayCombine: false);
        $this->instance(Answers::class, $this->answererThat([['legal_standing' => []]], 'Nothing could be read for this.'));

        $answer = $this->actingAs($reader)->postJson(self::ASK, ['question' => self::QUESTION])->assertCreated()->json('data.message');

        $told = implode(' ', array_column(array_filter($answer['blocks'], static fn (array $block): bool => $block['type'] === 'note'), 'text'));
        self::assertStringContainsString(ToolRefused::severalEntities($reader)->said['en'], $told);
        self::assertStringContainsString('View combined reports', $told);
        self::assertSame([], $answer['sources']);

        foreach ([self::NORTH, self::SOUTH, '[[L1]]'] as $either) {
            self::assertStringNotContainsString($either, $this->wordsSentToTheModel());
        }
    }

    #[Test]
    public function whoever_may_combine_reads_every_row_and_every_citation_under_its_own_name(): void
    {
        $place = Jurisdiction::query()->firstOrCreate(['code' => 'KW'], [
            'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $whose = [
            (int) $this->duty($this->north, $place, null, null)->id => (int) $this->north->id,
            (int) $this->duty($this->south, $place, null, null)->id => (int) $this->south->id,
        ];
        $this->instance(Answers::class, $this->answererThat([['legal_obligations' => [], 'legal_standing' => []]]));

        $answer = $this->actingAs($this->reader(mayCombine: true))
            ->postJson(self::ASK, ['question' => self::QUESTION, 'entities' => [$this->north->id, $this->south->id]])
            ->assertCreated()->json('data.message');

        $tables = array_filter($answer['blocks'], static fn (array $block): bool => $block['type'] === 'table');
        self::assertCount(2, $tables);

        foreach ($tables as $table) {
            self::assertSame('entity', $table['columns'][0]['key']);
            self::assertEqualsCanonicalizing([self::NORTH, self::SOUTH], array_column($table['rows'], 'entity'), (string) $table['title']);
        }

        $cited = collect($answer['sources'])->whereIn('kind', ['legal_entity', 'legal_obligation']);
        self::assertCount(4, $cited);

        foreach ($cited as $source) {
            $of = $source['kind'] === 'legal_entity' ? (int) $source['record_id'] : $whose[(int) $source['record_id']];
            self::assertSame($of, $source['legal_entity_id'], $source['label']);
        }

        self::assertEqualsCanonicalizing([self::NORTH, self::SOUTH], array_column($answer['legal']['entities'], 'name'));
    }

    /** Comes to one through its company and was let into the other by name, so no choice of company leaves one of them out. */
    private function reader(bool $mayCombine): User
    {
        $reader = $this->userWith(
            array_values(array_diff(array_keys(Permissions::catalogue()), $mayCombine ? [] : [Permissions::REPORTS_VIEW_COMBINED])),
            [$this->company->id],
        );
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $this->south->id]);

        return $reader;
    }

    private function scopeOf(User $reader): ToolContext
    {
        $companies = $this->contextFor($reader);
        app(LegalEntityContext::class)->resolve($reader);

        return new ToolContext($reader, $companies, 'en');
    }
}
