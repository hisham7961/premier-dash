<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Know;

use App\Domain\Access\Permissions as P;
use App\Models\AiAttachment;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyEvidence;
use App\Models\StrategyEvidenceImport;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Tables and papers a company brings: looked at first, taken in once, and waiting for a person like anything else. */
final class EvidenceOfACompanyTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use StrategyWorld;

    private const TABLE = "Product,Brand,SKU,Barcode,Price,Currency,Colour\n"
        ."Night cream,Dune Rose,NC-1,4006381333931,12.500,KWD,white\n"
        ."Day cream,Dune Rose,DC-1,,9.750,KWD,white\n"
        ."Soap,Dune Rose,SO-1,4006381333932,,,white\n"
        .",Dune Rose,XX-1,,,,white\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE]);
    }

    private function at(string $rest): string
    {
        return "/api/v1/strategy/companies/{$this->ours->id}/{$rest}";
    }

    private function bring(string $kind, string $contents, string $name = 'products.csv'): TestResponse
    {
        return $this->callAs($this->insider, 'POST', $this->at('evidence-imports'), ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent($name, $contents)]);
    }

    #[Test]
    public function a_table_is_shown_row_by_row_and_taken_in_once(): void
    {
        $brought = $this->bring('offers', self::TABLE)->assertCreated();
        // In whichever order the parts of an answer come. The colour is nothing this table may say.
        self::assertEquals(['name' => 0, 'brand' => 1, 'sku' => 2, 'gtin' => 3, 'price' => 4, 'currency' => 5], $brought->json('data.mapping'));
        self::assertEquals(['new' => 2, 'known' => 0, 'differs' => 0, 'problem' => 2], $brought->json('data.counts'));
        self::assertSame([[], [], ['barcode_not_right'], ['name_missing']], array_column($brought->json('data.rows'), 'problems'));
        self::assertSame(2, $brought->json('data.rows.0.line'));
        $id = (int) $brought->json('data.id');
        self::assertSame(0, $this->unattended($this->ours, static fn (): int => StrategyOffer::query()->count()));

        $this->bring('offers', self::TABLE, 'the same.csv')->assertStatus(409)->assertJsonPath('problems', ['brought_before']);
        $this->callAs($this->insider, 'POST', $this->at("evidence-imports/{$id}/take"))->assertOk()->assertJsonPath('data.state', 'taken')->assertJsonPath('data.counts.new', 2)->assertJsonPath('data.counts.known', 0)->assertJsonPath('data.counts.left', 2);
        $this->callAs($this->insider, 'POST', $this->at("evidence-imports/{$id}/take"))->assertUnprocessable()->assertJsonPath('problems', ['already_decided']);

        $this->unattended($this->ours, static function (): void {
            $offers = StrategyOffer::query()->orderBy('id')->get();
            self::assertSame([['proposed', 'import'], ['proposed', 'import']], $offers->map(static fn (StrategyOffer $one): array => [$one->state, $one->origin])->all());
            self::assertSame('Dune Rose', StrategyBrand::query()->sole()->name);
            self::assertSame(['12.5', '9.75'], StrategyProfileFact::query()->orderBy('id')->get()->map(static fn (StrategyProfileFact $one): string => $one->value['price'])->all());
            $line = StrategyEvidence::query()->where('kind', 'document')->orderBy('id')->first();
            self::assertSame(2, $line->source['line']);
        });
    }

    #[Test]
    public function the_same_rows_in_another_file_are_known_and_a_code_of_another_name_is_left(): void
    {
        $first = (int) $this->bring('offers', self::TABLE)->json('data.id');
        $this->callAs($this->insider, 'POST', $this->at("evidence-imports/{$first}/take"))->assertOk();

        $second = $this->bring('offers', "Name,SKU\nNight cream,NC-1\nShampoo,DC-1\nComb,CO-1\n")->assertCreated();
        self::assertSame(['known', 'differs', 'new'], array_column($second->json('data.rows'), 'state'));
        self::assertSame(['number_is_of_another'], $second->json('data.rows.1.problems'));
        $this->callAs($this->insider, 'POST', $this->at('evidence-imports/'.$second->json('data.id').'/take'))->assertOk()->assertJsonPath('data.counts.new', 1)->assertJsonPath('data.counts.known', 1)->assertJsonPath('data.counts.left', 1);
        self::assertSame(['Night cream', 'Day cream', 'Comb'], $this->unattended($this->ours, static fn (): array => StrategyOffer::query()->orderBy('id')->pluck('name')->all()));
    }

    #[Test]
    public function columns_are_named_by_a_person_where_their_headings_are_not_known(): void
    {
        $brought = $this->bring('offers', "Ding,Nummer\nNight cream,NC-1\n")->assertCreated()->assertJsonPath('data.missing', ['name'])->assertJsonPath('data.rows.0.state', 'problem');
        $of = $this->at('evidence-imports/'.$brought->json('data.id'));
        $this->callAs($this->insider, 'POST', $of.'/take')->assertUnprocessable()->assertJsonPath('problems', ['column_missing']);
        $this->callAs($this->insider, 'PUT', $of.'/mapping', ['mapping' => ['name' => 0, 'sku' => 7]])->assertUnprocessable()->assertJsonPath('problems', ['no_such_column']);
        $this->callAs($this->insider, 'PUT', $of.'/mapping', ['mapping' => ['name' => 0, 'password' => 1]])->assertUnprocessable()->assertJsonValidationErrors('mapping');
        $this->callAs($this->insider, 'PUT', $of.'/mapping', ['mapping' => ['name' => 0, 'sku' => 1]])->assertOk()->assertJsonPath('data.rows.0.state', 'new')->assertJsonPath('data.rows.0.said.sku', 'NC-1');
        $this->callAs($this->insider, 'POST', $of.'/drop')->assertOk()->assertJsonPath('data.state', 'dropped');
        $this->callAs($this->insider, 'GET', $of)->assertOk()->assertJsonCount(0, 'data.rows');
        // Dropped, the file may come again.
        $this->bring('offers', "Ding,Nummer\nNight cream,NC-1\n")->assertCreated();
    }

    #[Test]
    public function addresses_and_statements_come_by_a_table_too(): void
    {
        $assets = $this->bring('assets', "Link;Type;Role\nhttps://www.instagram.com/rosalie.example;;\nhttps://www.instagram.com/;;\nhttps://seller.example.test/;website;reseller\n")->assertCreated();
        self::assertSame(['new', 'problem', 'new'], array_column($assets->json('data.rows'), 'state'));
        $this->callAs($this->insider, 'POST', $this->at('evidence-imports/'.$assets->json('data.id').'/take'))->assertOk();
        self::assertSame(['instagram', 'website'], $this->unattended($this->ours, static fn (): array => StrategyAsset::query()->orderBy('id')->pluck('kind')->all()));

        $said = $this->bring('statements', "Section,Kind,Name,Country,Text\nmarkets,planned,,AE,\nsegments,consumer,Families,,\nbrands,,Dune Rose,,\npositioning,statement,,,Gentle care\n")->assertCreated();
        self::assertSame(['new', 'new', 'problem', 'new'], array_column($said->json('data.rows'), 'state'));
        $this->callAs($this->insider, 'POST', $this->at('evidence-imports/'.$said->json('data.id').'/take'))->assertOk();
        self::assertSame(['market:AE'], $this->unattended($this->ours, static fn (): array => StrategyProfileFact::query()->where('section', 'markets')->where('state', 'proposed')->pluck('key')->all()));
    }

    #[Test]
    public function what_is_no_table_and_what_is_of_another_company_is_refused(): void
    {
        $this->bring('offers', 'nothing here', 'products.pdf')->assertUnprocessable()->assertJsonPath('problems', ['not_a_table']);
        $this->bring('offers', "Name,SKU\n")->assertUnprocessable()->assertJsonPath('problems', ['no_rows']);
        $this->bring('passwords', self::TABLE)->assertUnprocessable()->assertJsonValidationErrors('kind');
        $id = (int) $this->bring('offers', self::TABLE)->json('data.id');

        $other = "/api/v1/strategy/companies/{$this->twoBooks->id}/evidence-imports/{$id}";
        $this->callAs($this->insider, 'GET', $other)->assertNotFound();
        $this->callAs($this->insider, 'PUT', $other.'/mapping', [])->assertNotFound();
        $this->callAs($this->insider, 'POST', $other.'/take')->assertNotFound();
        $this->callAs($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), 'GET', $this->at('evidence-imports'))->assertForbidden();
    }

    /** Neither file holds a row. What is said of it tells which came first, the scan or the reading. */
    #[Test]
    public function a_table_is_opened_only_after_it_was_scanned(): void
    {
        $this->connectAScanner();
        $this->bring('offers', "Name,SKU\n")->assertUnprocessable()->assertJsonPath('problems', ['no_rows']);
        $this->bring('offers', "EICAR-STANDARD-ANTIVIRUS-TEST-FILE,SKU\n")->assertUnprocessable()->assertJsonMissingPath('problems')->assertJsonValidationErrors('file');

        self::assertSame(0, StrategyEvidenceImport::query()->withoutGlobalScopes()->count());
        self::assertSame(0, AiAttachment::query()->withoutGlobalScopes()->count());
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    #[Test]
    public function a_paper_is_kept_and_named_as_what_a_statement_rests_on(): void
    {
        $paper = $this->callAs($this->insider, 'POST', $this->at('papers'), ['title' => 'Brand guide', 'file' => UploadedFile::fake()->createWithContent('guide.txt', "Our words\nNight cream 4006381333931 50 ml\nNo barcode 4006381333932\n")])
            ->assertCreated()->assertJsonPath('data.title', 'Brand guide')->json('data.id');
        $this->callAs($this->insider, 'GET', $this->at("papers/{$paper}"))->assertOk()->assertJsonCount(1, 'data.numbers')->assertJsonPath('data.numbers.0.gtin', '4006381333931')->assertJsonPath('data.numbers.0.offer_id', null);
        $this->callAs($this->insider, 'GET', $this->at('papers'))->assertOk()->assertJsonPath('meta.total', 1);

        $fact = $this->callAs($this->insider, 'POST', $this->at('facts'), ['section' => 'positioning', 'value' => ['kind' => 'statement', 'text' => 'Gentle care'], 'rests_on' => $paper, 'page' => 1])->assertCreated()->json('data.id');
        $this->callAs($this->insider, 'GET', $this->at("facts/{$fact}"))->assertOk()->assertJsonPath('data.evidence.rows.0.kind', 'document')->assertJsonPath('data.evidence.rows.0.page', 1);
        $this->callAs($this->insider, 'GET', "/api/v1/strategy/companies/{$this->twoBooks->id}/papers/{$paper}")->assertNotFound();
    }

    #[Test]
    public function whoever_judges_a_partner_brings_a_paper_and_sees_the_list_and_not_what_stands_in_it(): void
    {
        $judge = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_EVALUATE_SOURCES], [$this->books['ours']->id]);
        $paper = $this->callAs($judge, 'POST', $this->at('papers'), ['title' => 'Agency contract', 'file' => UploadedFile::fake()->createWithContent('contract.txt', "Paid in ninety days\n")])
            ->assertCreated()->assertJsonPath('data.title', 'Agency contract')->assertJsonMissingPath('data.text')->json('data.id');
        $this->callAs($judge, 'GET', $this->at('papers'))->assertOk()->assertJsonPath('data.0.id', $paper)->assertDontSee('ninety');
        $this->callAs($judge, 'GET', $this->at("papers/{$paper}"))->assertForbidden();
        $this->callAs($this->insider, 'GET', $this->at("papers/{$paper}"))->assertOk()->assertSee('ninety');

        $reader = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]);
        $this->callAs($reader, 'GET', $this->at('papers'))->assertForbidden();
        $this->callAs($reader, 'POST', $this->at('papers'), ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')])->assertForbidden();
    }
}
