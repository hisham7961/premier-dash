<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\AuditLog;
use App\Models\ProductClassification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * How a market classes a product: a customs code and the class of a device can both be kept, each with
 * the text it was read in and the days it holds, and nothing is written over.
 *
 * What is guarded is the answer a rule gets. A class in one scheme says nothing about another, and a
 * product classed differently from a day is still what it was on the days before. Every scheme, code
 * and text here is invented.
 */
final class ProductClassesTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    private int $file;

    private int $text;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->startWithOneProduct();
        $this->file = $this->openFile();
        $this->text = (int) $this->acceptedSourceText()->id;
    }

    #[Test]
    public function a_customs_code_and_the_class_of_a_device_are_kept_side_by_side_with_their_text_and_days(): void
    {
        $this->classed('Example tariff', 'T-1')->assertCreated();
        $answer = $this->classed('Example device class', 'D-2', ['effective_from' => '2026-02-01'])->assertCreated();

        self::assertSame([
            ['Example device class', 'D-2', '2026-02-01', null, 'now'],
            ['Example tariff', 'T-1', null, null, 'now'],
        ], self::plain($answer), 'A day nobody gave is not filled in.');
        self::assertSame([$this->text, 'Fixture authority publication'], [$answer->json('data.classifications.0.source_version_id'), $answer->json('data.classifications.0.source')]);

        $this->classed('Example tariff', 'T-9', ['source_version_id' => null])->assertUnprocessable()
            ->assertJsonPath('problems.0', 'a_classification_needs_the_accepted_text_it_was_read_in');
        self::assertSame(2, ProductClassification::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_class_from_a_day_on_leaves_what_the_product_was_until_then_on_file(): void
    {
        $this->classed('Example tariff', 'T-1')->assertCreated();
        $answer = $this->classed('example TARIFF', 'T-2', ['effective_from' => '2026-06-01'])->assertCreated();

        self::assertSame([
            ['example TARIFF', 'T-2', '2026-06-01', null, 'now'],
            ['Example tariff', 'T-1', null, '2026-05-31', 'earlier'],
        ], self::plain($answer));

        // The standing in a market carries the class once somebody has looked the market up.
        $this->ask($this->clerk, 'PATCH', "product-files/{$this->file}", ['research_state' => 'researched'])->assertOk();
        $then = $this->ask($this->reader, 'GET', "product-files/{$this->file}?as_of=2026-05-31")->assertOk();
        self::assertSame(['T-1', 'T-1'], [$then->json('data.classification.code'), $then->json('data.status.classification.code')]);
        self::assertSame(['now', 'later'], [self::standing($then, 'T-1'), self::standing($then, 'T-2')]);
    }

    #[Test]
    public function one_scheme_has_one_class_on_any_day(): void
    {
        $this->classed('Example tariff', 'T-1', ['effective_from' => '2026-01-01', 'effective_to' => '2026-12-31'])->assertCreated();

        foreach ([
            [['code' => 'T-1'], 'the_product_already_has_that_class'],
            [['code' => 'T-2'], 'say_from_when_the_new_class_holds'],
            // Somebody said when T-1 ends, so that day is theirs and is not moved.
            [['code' => 'T-2', 'effective_from' => '2026-06-01'], 'another_class_of_that_scheme_holds_on_those_days'],
            [['code' => 'T-2', 'effective_from' => '2025-01-01', 'effective_to' => '2026-01-01'], 'another_class_of_that_scheme_holds_on_those_days'],
            [['code' => 'T-2', 'effective_from' => '2027-02-01', 'effective_to' => '2027-01-01'], 'the_end_is_before_the_start'],
        ] as [$body, $problem]) {
            $this->classed('Example tariff', (string) $body['code'], $body)->assertUnprocessable()->assertJsonPath('problems.0', $problem);
        }

        $this->classed('Example tariff', 'T-2', ['effective_from' => '2027-01-01'])->assertCreated();
        self::assertSame(2, ProductClassification::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_wrong_class_stays_readable_and_what_it_had_taken_over_from_goes_on(): void
    {
        $this->classed('Example tariff', 'T-1')->assertCreated();
        $wrong = $this->idOf($this->classed('Example tariff', 'T-2', ['effective_from' => '2026-06-01'])->assertCreated(), 'T-2');
        $right = $this->classed('Example tariff', 'T-3', ['effective_from' => '2026-07-01', 'replaces' => $wrong])->assertCreated();

        self::assertSame([
            ['Example tariff', 'T-3', '2026-07-01', null, 'now'],
            ['Example tariff', 'T-1', null, '2026-06-30', 'earlier'],
            ['Example tariff', 'T-2', '2026-06-01', null, 'put_right'],
        ], self::plain($right));

        $at = "product-files/{$this->file}/classifications/".$this->idOf($right, 'T-3');
        $this->ask($this->clerk, 'PATCH', $at, [])->assertUnprocessable();
        $this->ask($this->clerk, 'PATCH', $at, ['effective_to' => '2026-08-01', 'taken_back_because' => 'Both'])->assertUnprocessable();
        $back = $this->ask($this->clerk, 'PATCH', $at, ['taken_back_because' => 'The text is about another product'])->assertOk();

        self::assertSame(['now', 'put_right', 'taken_back'], [self::standing($back, 'T-1'), self::standing($back, 'T-2'), self::standing($back, 'T-3')]);
        self::assertSame([null, 'The text is about another product'], [
            collect($back->json('data.classifications'))->firstWhere('code', 'T-1')['effective_to'],
            collect($back->json('data.classifications'))->firstWhere('code', 'T-3')['taken_back_because'],
        ]);
        $this->ask($this->clerk, 'PATCH', $at, ['taken_back_because' => 'Again'])->assertUnprocessable()->assertJsonPath('problems.0', 'that_class_no_longer_counts');

        $log = AuditLog::query()->where('action', 'legal.product_class_taken_back')->sole();
        self::assertSame((int) $this->entity->id, (int) $log->legal_entity_id);
        self::assertStringNotContainsString('another product', (string) json_encode($log->toArray()), 'The trail repeats no sentence a person typed.');
    }

    #[Test]
    public function a_class_in_one_scheme_does_not_answer_a_rule_about_another(): void
    {
        $this->productRule($this->here, ['subject' => 'licence', 'requirement' => 'required'], [
            'inputs' => [
                'scheme' => ['type' => 'string', 'source' => 'record', 'record_key' => 'classification_scheme'],
                'class' => ['type' => 'string', 'source' => 'record', 'record_key' => 'classification_code'],
            ],
            'expression' => ['all' => [
                ['compare' => ['input' => 'scheme', 'op' => '=', 'value' => 'Example device class']],
                ['compare' => ['input' => 'class', 'op' => '=', 'value' => 'D-2']],
            ]],
        ]);
        $asked = fn (string $day = '2026-07-15'): array => $this->ask($this->reader, 'GET', "product-files/{$this->file}?as_of={$day}")->assertOk()->json('data');

        $this->classed('Example tariff', 'D-2')->assertCreated();
        $answer = $asked();
        self::assertSame('unknown', $answer['requirements']['rows'][0]['state'], 'Nobody has looked at what class of device it is.');
        self::assertSame(__('legal.rule_gap_the_product_has_no_class_in_the_scheme_the_rule_names', [], 'en'), $answer['requirements']['rows'][0]['gaps'][0]['text']);
        self::assertSame(['Example device class'], $answer['schemes_asked_for']);

        $this->classed('example device class', 'D-1', ['effective_from' => '2026-01-01'])->assertCreated();
        self::assertSame('does_not_apply', $asked()['requirements']['rows'][0]['state']);

        $this->classed('Example device class', 'D-2', ['effective_from' => '2026-07-01'])->assertCreated();
        self::assertSame('not_recorded', $asked()['requirements']['rows'][0]['state'], 'It applies now, and no licence is on file.');
        self::assertSame('does_not_apply', $asked('2026-06-30')['requirements']['rows'][0]['state'], 'The day before it was still the other class.');
    }

    #[Test]
    public function a_rule_that_names_no_scheme_is_answered_only_where_all_classes_agree(): void
    {
        $this->productRule($this->here, ['subject' => 'licence', 'requirement' => 'required'], [
            'inputs' => ['class' => ['type' => 'string', 'source' => 'record', 'record_key' => 'classification_code']],
            'expression' => ['in' => ['input' => 'class', 'values' => ['T-1', 'D-1']]],
        ]);
        $state = fn (TestResponse $answer): ?string => $answer->json('data.requirements.rows.0.state');

        self::assertSame('not_recorded', $state($this->classed('Example tariff', 'T-1')));
        self::assertSame('not_recorded', $state($this->classed('Example device class', 'D-1')));
        self::assertSame('unknown', $state($this->classed('Example third scheme', 'X-1')), 'It is not for the platform to say which of them was meant.');
    }

    #[Test]
    public function a_class_said_in_one_line_and_without_a_day_writes_over_nothing(): void
    {
        $say = fn (?string $code): TestResponse => $this->ask($this->clerk, 'PATCH', "product-files/{$this->file}", [
            'classification_scheme' => $code === null ? null : 'Example tariff', 'classification_code' => $code,
            'classification_source_version_id' => $code === null ? null : $this->text,
        ])->assertOk();

        $say('T-1');
        $this->travel(1)->days();
        self::assertSame([
            ['Example tariff', 'T-2', '2026-07-16', null, 'now'],
            ['Example tariff', 'T-1', null, '2026-07-15', 'earlier'],
        ], self::plain($say('T-2')));

        $none = $say(null);
        self::assertSame(['T-1', 'taken_back'], [$none->json('data.classification.code'), self::standing($none, 'T-2')]);
    }

    #[Test]
    public function only_who_keeps_the_file_records_a_class_and_another_company_reaches_none(): void
    {
        $class = $this->idOf($this->classed('Example tariff', 'T-1')->assertCreated(), 'T-1');
        $stranger = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS], [(int) $this->otherCompany->id]);
        $this->entityFor($this->otherCompany, 'Synthetic Second Trading', $this->there);
        $body = ['scheme' => 'Example tariff', 'code' => 'T-2', 'source_version_id' => $this->text, 'replaces' => $class];

        foreach ([[$this->reader, 403], [$stranger, 404]] as [$who, $status]) {
            $this->ask($who, 'POST', "product-files/{$this->file}/classifications", $body)->assertStatus($status);
            $this->ask($who, 'PATCH', "product-files/{$this->file}/classifications/{$class}", ['taken_back_because' => 'None'])->assertStatus($status);
        }

        $other = $this->openFile($this->there);
        $this->ask($this->clerk, 'PATCH', "product-files/{$other}/classifications/{$class}", ['effective_to' => '2026-08-01'])->assertNotFound();
        $this->ask($this->clerk, 'POST', "product-files/{$other}/classifications", $body)->assertUnprocessable()->assertJsonPath('problems.0', 'that_class_no_longer_counts');

        self::assertSame([null, null], array_values(ProductClassification::query()->withoutGlobalScopes()->sole()->only(['effective_to', 'set_aside_at'])));
    }

    /** @param  array<string, mixed>  $more */
    private function classed(string $scheme, string $code, array $more = []): TestResponse
    {
        return $this->ask($this->clerk, 'POST', "product-files/{$this->file}/classifications", [
            'scheme' => $scheme, 'code' => $code, 'source_version_id' => $this->text, ...$more,
        ]);
    }

    /** @return list<array{0: string, 1: string, 2: string|null, 3: string|null, 4: string}> */
    private static function plain(TestResponse $answer): array
    {
        return array_map(
            static fn (array $class): array => [$class['scheme'], $class['code'], $class['effective_from'], $class['effective_to'], $class['standing']],
            $answer->json('data.classifications'),
        );
    }

    private static function standing(TestResponse $answer, string $code): string
    {
        return (string) collect($answer->json('data.classifications'))->firstWhere('code', $code)['standing'];
    }

    private function idOf(TestResponse $answer, string $code): int
    {
        return (int) collect($answer->json('data.classifications'))->firstWhere('code', $code)['id'];
    }
}
