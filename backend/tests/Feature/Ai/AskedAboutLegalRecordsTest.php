<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * Asking the assistant about a company's legal record or a contract, from its own page.
 *
 * It is the assistant every other page has: the client sends which record it is and nothing else about
 * it. What may not be asked about is refused in one sentence, whatever the reason, so the answer never
 * says that a record exists.
 */
final class AskedAboutLegalRecordsTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private Company $company;

    private LegalEntity $entity;

    private LegalEntity $strangers;

    /** @var list<AskedAbout> what the engine was handed */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $other] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->company, ['name' => 'Cedarline Trading']);
        $this->strangers = $this->legalEntity($other, ['name' => 'Saffron Holding']);

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $this->instance(Answers::class, new class($this->asked) implements Answers
        {
            /** @param  list<AskedAbout>  $asked */
            public function __construct(private array &$asked) {}

            public function answer(
                User $user, CompanyContext $companies, string $question, array $history = [], string $locale = 'en',
                string $profileKey = 'chat', array $attachments = [], ?AskedAbout $about = null,
            ): Answer {
                $this->asked[] = $about;

                return new Answer(
                    state: AiMessage::ANSWERED, blocks: [Block::paragraph('Read.')], text: 'Read.', sources: [], evidence: [],
                    notes: [], unverifiedFigures: [], inventedReferences: [], companyIds: $companies->ids(),
                );
            }
        });
    }

    #[Test]
    public function the_question_carries_the_company_by_the_name_on_its_record_and_none_of_the_filters(): void
    {
        $stored = $this->ask($this->reader(), AskedAbout::LEGAL_ENTITY, $this->entity->id)->assertCreated()->json('data.question.asked_about');

        self::assertCount(1, $this->asked);
        self::assertSame((int) $this->entity->id, $this->asked[0]->legalEntityId);
        self::assertSame($this->entity->displayName(), $stored['label']);
        // The period, the currency and the tax basis of the page behind say nothing about the law.
        self::assertSame([null, null, null, null], [$stored['range'], $stored['currency'], $stored['tax'], $stored['reference']]);
    }

    #[Test]
    public function a_contract_is_named_by_its_number_and_never_by_what_somebody_called_it(): void
    {
        $contract = $this->contract(['title' => 'Supply agreement with Saffron Holding']);
        $stored = $this->ask($this->reader(), AskedAbout::AGREEMENT, $contract->id)->assertCreated()->json('data.question.asked_about');

        self::assertSame('#'.$contract->id, $stored['label']);
        self::assertStringNotContainsString('Saffron', $this->asked[0]->manifest());
        self::assertSame((int) $this->entity->id, $this->asked[0]->legalEntityId);
    }

    #[Test]
    public function what_may_not_be_asked_about_is_refused_in_one_sentence_whatever_the_reason(): void
    {
        $privileged = $this->contract(['privileged_at' => now(), 'privileged_by' => $this->userWith([])->id, 'privilege_reason' => 'Advice of counsel']);
        $refusals = [
            'another company\'s' => $this->ask($this->reader(), AskedAbout::LEGAL_ENTITY, $this->strangers->id),
            'one that is not there' => $this->ask($this->reader(), AskedAbout::LEGAL_ENTITY, 999999),
            'without the legal permission' => $this->ask($this->userWith([Permissions::AI_USE], [$this->company->id]), AskedAbout::LEGAL_ENTITY, $this->entity->id),
            'privileged' => $this->ask($this->reader(), AskedAbout::AGREEMENT, $privileged->id),
            'a paper that is no contract' => $this->ask($this->reader(), AskedAbout::AGREEMENT, $this->paper($this->entity, null)->id),
            'another company\'s contract' => $this->ask($this->reader(), AskedAbout::AGREEMENT, $this->contract([], $this->strangers)->id),
        ];

        $said = array_map(static fn (TestResponse $answer): array => [$answer->status(), $answer->json('errors.context.0')], $refusals);

        self::assertSame([422], array_values(array_unique(array_column($said, 0))));
        self::assertCount(1, array_unique(array_column($said, 1)));
        self::assertSame([], $this->asked, 'nothing reached the engine');
    }

    #[Test]
    public function the_button_is_offered_to_whoever_may_open_the_legal_centre(): void
    {
        $kinds = fn (User $reader): array => $this->actingAs($reader)->getJson('/api/v1/ai/capabilities')->assertOk()->json('data.ask_about.kinds');

        self::assertSame([], array_diff(AskedAbout::LEGAL, $kinds($this->reader())));
        self::assertSame([], array_intersect(AskedAbout::LEGAL, $kinds($this->userWith([Permissions::AI_USE], [$this->company->id]))));
    }

    private function reader(): User
    {
        return $this->userWith([Permissions::AI_USE, Permissions::LEGAL_VIEW], [$this->company->id]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function contract(array $overrides = [], ?LegalEntity $of = null): LegalDocument
    {
        return $this->paper($of ?? $this->entity, null, $overrides + ['classification' => DocumentCategory::CONTRACT]);
    }

    private function ask(User $reader, string $kind, int|string $id): TestResponse
    {
        return $this->actingAs($reader)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'What needs attention here?',
            'context' => ['kind' => $kind, 'id' => (string) $id, 'range' => ['preset' => 'last_30_days'], 'currency' => 'KWD', 'tax' => 'excluding'],
        ]);
    }
}
