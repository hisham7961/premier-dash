<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\OutboundPolicy;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use App\Models\AiModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\Support\AsksTheAssistant;
use Tests\TestCase;

/**
 * What a legal record may be sent to, and what happens when the answer is nothing.
 *
 * A legal entity's standing names a real legal person. A provider outside the building may have at
 * most references to it, and where not even that is approved the question goes unanswered: it is
 * never answered from what was left over after the sensitive part was dropped.
 */
final class LegalDataLeavesOnlyWithApprovalTest extends TestCase
{
    use AsksTheAssistant;
    use RefreshDatabase;

    /** Quotation marks, as trade names in Arabic are written. */
    private const NAME = 'شركة "الصقر" للتجارة';

    private const QUESTION = 'What is our current legal standing?';

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->entityOf($company, self::NAME);
        $this->reader = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW], [$company->id]);
    }

    #[Test]
    public function every_lookup_that_costs_a_legal_permission_is_held_to_what_a_hosted_provider_may_have(): void
    {
        $this->anApprovedModel(Classification::RESTRICTED, local: false);
        $model = AiModel::query()->sole();
        $registry = app(ToolRegistry::class);
        $legal = array_filter($registry->keys(), static fn (string $key): bool => str_starts_with((string) $registry->permissionOf($key), 'legal.'));
        $refused = [];

        foreach ($legal as $key) {
            $tool = $registry->restrictedTo([$key]);
            $classification = $tool->ceiling(new ToolContext($this->userWithEverything([]), app(CompanyContext::class)->resolve($this->reader), 'en'));
            self::assertTrue(Classification::exceeds($classification, Classification::PUBLIC), "{$key} says that a legal record is public");

            $decision = OutboundPolicy::decide($classification, $model);

            if ($classification === Classification::INTERNAL) {
                self::assertTrue($decision->allowed && $decision->minimise, "{$key} may go only with every name taken out");

                continue;
            }

            self::assertSame([false, 'above_ceiling'], [$decision->allowed, $decision->reason], $key);
            self::assertStringContainsString('Protected privacy mode', $decision->said['en']);
            self::assertStringContainsString('وضع الخصوصية المحمي', $decision->said['ar']);
            $refused[] = $key;
        }

        self::assertContains('legal_standing', $refused);
    }

    /** The registry cannot see this: a lookup that returns less than it declares is routed honestly, the other way round it is not. */
    #[Test]
    public function no_legal_lookup_hands_a_result_over_as_public(): void
    {
        $registry = app(ToolRegistry::class);

        foreach (glob(app_path('Domain/Ai/Tools/Definitions/Legal*.php')) ?: [] as $file) {
            $class = 'App\\Domain\\Ai\\Tools\\Definitions\\'.basename($file, '.php');
            self::assertTrue((new ReflectionClass($class))->implementsInterface(AiTool::class));
            self::assertTrue($registry->has(app($class)->key()), "{$class} is not registered, so nothing here has judged it");
            self::assertStringNotContainsString('Classification::PUBLIC', (string) file_get_contents($file), $class);
        }
    }

    #[Test]
    public function a_hosted_provider_receives_a_reference_and_never_the_name(): void
    {
        $this->anApprovedModel(Classification::CONFIDENTIAL, local: false);
        $answer = $this->askWith([['legal_standing' => []]]);

        self::assertNull($answer->failure);
        self::assertStringContainsString('[[L1]]', $this->wordsSentToTheModel(), 'the lookup never reached the model, so nothing was shown to be missing from it');

        foreach (['الصقر', json_encode('الصقر')] as $written) {
            self::assertStringNotContainsString(trim($written, '"'), $this->wordsSentToTheModel());
        }
    }

    #[Test]
    public function with_nothing_approved_the_question_is_refused_before_anything_is_sent(): void
    {
        $this->anApprovedModel(Classification::PUBLIC, local: false);
        $answer = $this->askWith([['legal_standing' => []]]);

        self::assertNotNull($answer->failure);
        self::assertNotSame('', $answer->said['en'] ?? '');
        self::assertNotSame('', $answer->said['ar'] ?? '');
        self::assertSame([], $this->sentToTheModel(), 'something was sent before the refusal');
    }

    /** The lookup turns out to hold more than the model is approved for: all of it stays, not the part that is over. */
    #[Test]
    public function a_lookup_that_is_over_the_limit_is_kept_back_whole(): void
    {
        $this->anApprovedModel(Classification::CONFIDENTIAL, local: false);
        $answer = $this->askWith([['legal_obligations' => []]], [$this->aLookupThatHoldsMoreThanItSays()]);
        $sent = $this->wordsSentToTheModel();

        self::assertStringContainsString('above_ceiling', $sent);

        foreach (['settlement', '48210.500', 'harmless total', '17'] as $held) {
            self::assertStringNotContainsString($held, $sent.json_encode($answer->evidence), "{$held} was sent in place of what was refused");
        }

        $kept = collect($answer->evidence)->firstWhere('tool', 'legal_obligations');
        self::assertSame([Classification::RESTRICTED, Classification::INTERNAL], [$kept['classification'], $kept['withheld']]);
    }

    /** @param  list<array<string, array<string, mixed>>>  $steps
     * @param  list<AiTool>|null  $tools */
    private function askWith(array $steps, ?array $tools = null): Answer
    {
        $scope = app(CompanyContext::class)->resolve($this->reader);
        app(LegalEntityContext::class)->resolve($this->reader);

        return $this->answererThat($steps, tools: $tools)->answer($this->reader, $scope, self::QUESTION);
    }

    private function aLookupThatHoldsMoreThanItSays(): AiTool
    {
        return new class implements AiTool
        {
            public function key(): string
            {
                return 'legal_obligations';
            }

            public function purpose(): string
            {
                return 'Reads what is owed.';
            }

            public function schema(): array
            {
                return ['type' => 'object', 'properties' => [], 'required' => [], 'additionalProperties' => false];
            }

            public function ceiling(): string
            {
                return Classification::INTERNAL;
            }

            public function permission(): ?string
            {
                return Permissions::LEGAL_VIEW;
            }

            public function run(array $arguments, ToolContext $context): ToolResult
            {
                return new ToolResult(data: ['settlement' => '48210.500', 'harmless total' => 17], classification: Classification::RESTRICTED);
            }
        };
    }
}
