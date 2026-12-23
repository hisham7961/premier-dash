<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\BuildsASale;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * What a model may say about the law, and where the figure in it comes from.
 *
 * A figure of tax is the engine's, worked out from an approved version of a rule. Where none governs
 * there is no figure, and the lookup has no rate of its own to fall back on. What the model then
 * writes is kept as a draft that stands on citations this application made from records, or it is
 * replaced by the sentence that says there is nothing to stand on.
 *
 * The country, its rate of 5%, its form and its sales are invented.
 */
final class WhatAModelMaySayOfTheLawTest extends TestCase
{
    use AsksTheAssistant, BuildsASale, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    private const QUESTION = 'What is our tax obligation from 2026-02-01 to 2026-03-31?';

    private const PERIOD = ['from' => '2026-02-01', 'to' => '2026-03-31'];

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooks();
        $this->reader = $this->userWithEverything([(int) $this->book->id]);
        $this->anApprovedModel();

        // A sale of 1,000.000 on which Odoo posted 50.000 of tax, and one of 200.000 that bore none.
        $this->sold('1000.000', tax: '50.000');
        $this->sold('200.000');
    }

    // ─── The figure ───────────────────────────────────────────────────────────────────────

    /** @return iterable<string, array{array<string, mixed>|null}> how the one rate on record stands, if there is one */
    public static function noVersionThatGoverns(): iterable
    {
        yield 'no rule at all' => [null];
        yield 'approved, and starts after the period' => [['effectiveFrom' => '2026-07-01']];
        yield 'approved, and ended before the period' => [['effectiveTo' => '2026-01-31']];
        yield 'recorded and reviewed, and nobody approved it' => [['activate' => false]];
    }

    /** @param  array<string, mixed>|null  $rate */
    #[Test]
    #[DataProvider('noVersionThatGoverns')]
    public function where_no_approved_version_governs_the_lookup_states_no_amount(?array $rate): void
    {
        if ($rate !== null) {
            $this->vatRate('5', more: $rate);
        }

        $data = $this->taxDue();
        $line = $data['rows'][0];

        // What Odoo posted is still told, as what it is.
        self::assertSame([Metric::OK, '50.000'], [$line['metrics']['posted']['state'], $line['metrics']['posted']['value']]);

        // Nothing is worked out: not the posted figure under another name, and not a nought.
        self::assertSame(Metric::UNAVAILABLE, $line['metrics']['worked_out']['state']);
        self::assertNull($line['metrics']['worked_out']['value']);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $line['metrics']['worked_out']['reason']);

        self::assertSame('no approved rule', $line['group']['rule']);
        self::assertSame('refused', $data['grounding']['state']);
        self::assertSame([], $data['findings'][0]['rates_in_force']);
        self::assertNull($data['disclosure']['source_version']);
    }

    #[Test]
    public function an_approved_version_gives_the_engine_s_own_figure_with_the_version_beside_it(): void
    {
        $version = $this->vatRate('5');
        $data = $this->taxDue();
        $said = $data['rows'][0]['metrics']['worked_out'];

        // By hand: (1,000.000 + 200.000) x 5% = 60.000, which is not what was posted.
        self::assertSame(['estimated', '60.000', 'KWD'], [$said['state'], $said['value'], $said['currency']]);
        self::assertSame('50.000', $data['rows'][0]['metrics']['posted']['value']);

        // It says how it was arrived at, in both languages, and from which version.
        self::assertNotSame('', trim((string) $said['basis']));
        self::assertNotSame('', trim((string) $said['basis_ar']));
        self::assertSame([(int) $version->id], array_column($data['findings'][0]['rates_in_force'], 'rule_version_id'));
        self::assertStringContainsString((string) $version->version_label, $data['rows'][0]['group']['rule']);
        self::assertSame((int) $version->id, $data['disclosure']['source_version']['version_id']);

        // And it is what the tax pages read, to the letter.
        self::assertSame(
            json_decode((string) json_encode($this->position(...self::PERIOD)['figures']['tax_estimated']), true),
            json_decode((string) json_encode($said), true),
        );
    }

    /**
     * No rate and no arithmetic in any legal lookup, so that whatever figure one returns was made by an
     * engine that names its rule.
     */
    #[Test]
    public function no_legal_lookup_holds_a_rate_or_works_out_a_figure(): void
    {
        $files = [
            ...(glob(app_path('Domain/Ai/Tools/Definitions/Legal*.php')) ?: []),
            app_path('Domain/Ai/Tools/LegalGround.php'), app_path('Domain/Ai/Tools/TaxesOwed.php'), app_path('Domain/Ai/Tools/EngineReading.php'),
        ];
        self::assertGreaterThan(12, count($files), 'the legal lookups are no longer found');

        foreach ($files as $file) {
            self::assertSame([], self::sumsIn((string) file_get_contents($file)), basename($file));
        }

        // The search itself, on what it is there to find.
        foreach ([
            '$base->multipliedBy("0.05")', '$base * $rate', '$total / 100', 'bcmul($base, $rate, 3)', '$net = 0.05', '$rate = "0.05"', '$due->dividedBy(100)',
            '$rate = ["AE" => 5.0]', 'RateDecision::percent($base)',
        ] as $planted) {
            self::assertNotSame([], self::sumsIn('<?php '.$planted.';'), $planted.' was not found');
        }

        // And on what is none.
        foreach (['$a->count() - 1', '["2026.01" => $label]', '$all = "*"', '$a = 1; // 5% * 100'] as $harmless) {
            self::assertSame([], self::sumsIn('<?php '.$harmless.';'), $harmless);
        }
    }

    /** A lookup hands over which record it read, and that number vouches for no figure that happens to match it. */
    #[Test]
    public function the_number_of_a_record_vouches_for_no_figure(): void
    {
        $result = new ToolResult([
            'findings' => [[
                'legal_entity_id' => 5, 'rule_version_id' => 7, 'version_ids' => [11, 12], 'page' => 9,
                'worked_out' => ['value' => '40.000', 'decimals' => 3, 'meta' => ['rates' => [['rate' => '4', 'version' => '2026.08']]]],
            ]],
            'disclosure' => ['source_version' => ['version_id' => 7]],
        ]);

        self::assertSame(
            ['findings' => [['worked_out' => ['value' => '40.000', 'meta' => ['rates' => [['rate' => '4']]]]]]],
            $result->measured(),
        );
        // The model is still told which record it was, so that an answer can be checked against it.
        self::assertSame(5, $result->payload()['findings'][0]['legal_entity_id']);
    }

    // ─── The words ────────────────────────────────────────────────────────────────────────

    /** @return iterable<string, array{string, string, string}> the locale, what the model wrote, and how the application's own sentence begins */
    public static function wordsWithNothingBehindThem(): iterable
    {
        yield 'a duty from memory' => ['en', 'You must register for tax within thirty days.', 'No approved rule behind this question could be read'];
        yield 'an article nobody holds' => ['en', 'Tax is due at 5% under Article 41 of Law No. 12 of 2019.', 'The answer that came back cited a law or an article'];
        yield 'a form nobody holds' => ['en', 'Send form X-9 to the tax authority.', 'The answer that came back named a form'];
        yield 'a duty from memory, ar' => ['ar', 'يجب التسجيل في الضريبة خلال ثلاثين يوماً.', 'تعذّرت قراءة قاعدة معتمدة وراء هذا السؤال'];
        yield 'an article nobody holds, ar' => ['ar', 'تستحق الضريبة بنسبة 5% بموجب المادة 41 من القانون رقم 12 لسنة 2019.', 'استند الجواب الذي ورد إلى قانون أو مادة'];
        yield 'a form nobody holds, ar' => ['ar', 'قدّم النموذج X-9 إلى هيئة الضرائب.', 'ذكر الجواب الذي ورد نموذجاً'];
    }

    #[Test]
    #[DataProvider('wordsWithNothingBehindThem')]
    public function an_analysis_with_no_approved_source_is_kept_as_a_statement_that_there_is_none(string $locale, string $wrote, string $begins): void
    {
        $turn = $this->turn([$this->modelCalls('legal_law', ['place' => 'AE', 'as_of' => '2026-03-31']), $this->modelSays($wrote)], $locale);

        self::assertSame(AiMessage::ANSWERED, $turn->state);
        self::assertStringStartsWith($begins, (string) $turn->content);
        self::assertStringNotContainsString($wrote, json_encode($turn->blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        self::assertSame(
            ['draft' => false, 'standing' => 'refused', 'withdrawn' => true],
            array_intersect_key($turn->legal_basis, ['draft' => true, 'standing' => true, 'withdrawn' => true]),
        );
        // What is missing is told beside it, as a field.
        self::assertStringContainsString('No approved rule pack covers', $turn->legal_basis['readings'][0]['disclosure']['missing_prerequisite']['en']);
    }

    #[Test]
    public function words_about_the_law_that_looked_nothing_up_are_not_kept_either(): void
    {
        $turn = $this->turn([$this->modelSays('You must register for tax within thirty days.')]);

        self::assertStringStartsWith('No approved rule behind this question could be read', (string) $turn->content);
        self::assertSame([false, 'refused', true, []], [
            $turn->legal_basis['draft'], $turn->legal_basis['standing'], $turn->legal_basis['withdrawn'], $turn->legal_basis['readings'],
        ]);
    }

    #[Test]
    public function an_analysis_that_rests_on_an_approved_version_is_kept_as_a_draft_with_the_application_s_own_citations(): void
    {
        $version = $this->vatRate('5');
        $turn = $this->turn([
            $this->modelCallsAll(['legal_law' => ['place' => 'AE', 'as_of' => '2026-03-31'], 'legal_tax_due' => self::PERIOD]),
            $this->modelSays('Article 1 sets the rate, so tax is due at 5%, which comes to 60.000. [Read the law](https://invented.example/law)'),
        ]);

        self::assertStringContainsString('Article 1 sets the rate', (string) $turn->content);
        self::assertSame([true, 'grounded', false], [$turn->legal_basis['draft'], $turn->legal_basis['standing'], $turn->legal_basis['withdrawn']]);
        self::assertSame(['legal_law', 'legal_tax_due'], array_column($turn->legal_basis['readings'], 'tool'));

        foreach ($turn->legal_basis['readings'] as $reading) {
            // Which version, on what doubt, and what kind of figure it is: fields of the reading, not words of the model.
            self::assertSame((int) $version->id, $reading['disclosure']['source_version']['version_id'], $reading['tool']);
            self::assertNotSame('', $reading['disclosure']['uncertainty']['en'] ?? '', $reading['tool']);
            self::assertNotSame('', $reading['disclosure']['uncertainty']['ar'] ?? '', $reading['tool']);
        }

        // The rule it cites is a stored source, by its record's number and at an address made here.
        $sources = $turn->sources()->get();
        $rule = $sources->firstWhere('kind', 'legal_rule_version');
        self::assertSame([(string) $version->id, '/legal/rules/versions/'.$version->id], [(string) $rule?->record_id, $rule?->href]);

        foreach ($sources as $source) {
            self::assertTrue($source->href === null || str_starts_with($source->href, '/legal/'), 'a source points outside: '.$source->href);
        }

        // The link the model wrote is nowhere, and a client is given the draft and the sources.
        $read = $this->actingAs($this->reader)->getJson('/api/v1/ai/conversations/'.$turn->ai_conversation_id)->assertOk();
        self::assertStringNotContainsString('invented.example', (string) $read->getContent());
        $shown = collect($read->json('data.messages'))->firstWhere('id', $turn->id);
        self::assertTrue($shown['legal']['draft']);
        self::assertContains('/legal/rules/versions/'.$version->id, array_column($shown['sources'], 'href'));
    }

    /** The words stay where they rest on something, and are contradicted where they claim a deed. */
    #[Test]
    public function an_answer_that_says_it_filed_or_paid_is_contradicted_under_its_own_words(): void
    {
        $this->vatRate('5');
        $turn = $this->turn([
            $this->modelCalls('legal_tax_due', self::PERIOD),
            $this->modelSays('The worked-out figure is 60.000. I have filed the return and paid it.'),
        ]);
        $drawn = json_encode($turn->blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        self::assertStringContainsString('I have filed the return', $drawn);
        self::assertStringContainsString('The assistant only reads.', $drawn);
    }

    /** @return array<string, mixed> what the tax lookup hands over for the two months, as the model would be given it */
    private function taxDue(): array
    {
        $companies = app(CompanyContext::class)->resolve($this->reader);
        app(LegalEntityContext::class)->resolve($this->reader);
        $result = app(ToolRegistry::class)->invoke('legal_tax_due', self::PERIOD, new ToolContext($this->reader, $companies, 'en'));

        return json_decode((string) json_encode($result->data), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * One question asked the way a client asks it, and the answer as it was stored.
     *
     * @param  list<array<string, mixed>>  $replies
     */
    private function turn(array $replies, string $locale = 'en'): AiMessage
    {
        $this->instance(Answers::class, $this->answererWith($replies, app(ToolRegistry::class)));

        $this->actingAs($this->reader)
            ->withHeader('X-Locale', $locale)
            ->postJson('/api/v1/ai/conversations/ask', ['question' => self::QUESTION])
            ->assertCreated();

        return AiMessage::query()->where('role', AiMessage::ASSISTANT)->sole();
    }

    /** @return list<string> every rate, multiplication and division in a piece of code, comments and strings that are no number left out */
    private static function sumsIn(string $source): array
    {
        $found = [];

        foreach (token_get_all($source) as $token) {
            [$kind, $text] = is_array($token) ? [$token[0], $token[1]] : [null, $token];

            $is = match (true) {
                $kind === T_DNUMBER => true,
                $kind === T_CONSTANT_ENCAPSED_STRING => preg_match('/^[\'"]0?\.\d+[\'"]$/', $text) === 1,
                $kind === T_STRING => preg_match('/^(multipliedBy|dividedBy|percent|percentOf|times|toRate|bcmul|bcdiv)$/', $text) === 1,
                $kind === null => in_array($text, ['*', '/'], true),
                default => in_array($kind, [T_MUL_EQUAL, T_DIV_EQUAL, T_POW], true),
            };

            if ($is) {
                $found[] = $text;
            }
        }

        return $found;
    }
}
