<?php

namespace Tests\Feature\Enterprise\Files;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Attachments\Scanning\FileScanner;
use App\Domain\Ai\Attachments\Scanning\ScanVerdict;
use App\Domain\Connect\Files\FileRefused;
use App\Domain\Connect\Files\Kinds\Kinds;
use App\Domain\Connect\Files\Looks;
use App\Models\ConnectImport;
use App\Models\ConnectSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesWorld;
use Tests\TestCase;

/** What a person does on the page of files: brings one, sees what is in it, takes it in, takes it back; and who may not. */
final class FilesComeInFromAPageTest extends TestCase
{
    use FilesWorld;
    use RefreshDatabase;

    private const string TABLE = "Reference,Booked,Details,Paid out,Paid in\nR-1,13/03/2026,Rent from Noor,,500.250\nR-2,14/03/2026,Fee of the bank,1.500,\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('premier.exports.disk', 'local'));
        $this->travelTo('2026-04-02 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_CONNECT, P::ENTERPRISE_VIEW_TREASURY]);
    }

    private function at(string $path = '', ?int $company = null): string
    {
        return '/api/v1/enterprise/companies/'.($company ?? $this->ours->id).'/files'.$path;
    }

    private function bringBy(User $by, ConnectSource $source, string $name, string $contents, array $told = []): TestResponse
    {
        return $this->actingAs($by)->post($this->at(), ['source' => $source->id, 'file' => UploadedFile::fake()->createWithContent($name, $contents), ...$told], ['Accept' => 'application/json']);
    }

    #[Test]
    public function a_table_is_brought_explained_taken_in_and_taken_back(): void
    {
        $source = $this->actingAs($this->insider)->postJson($this->at('/sources'), ['kind' => 'bank_account', 'name' => 'Invented account', 'currency' => 'kwd', 'zone' => 'Asia/Kuwait'])->assertCreated()->json('data');
        self::assertSame('KWD', $source['currency']);

        $brought = $this->bringBy($this->insider, ConnectSource::query()->withoutLegalEntityScope()->findOrFail($source['id']), 'march.csv', self::TABLE)->assertCreated()->json('data');
        self::assertSame(['looked', 'bank', ['shape_needed'], ['let_go', 'shape']], [$brought['state']['key'], $brought['kind']['key'], array_column($brought['findings'], 'code'), $brought['may']]);
        self::assertSame(['Reference', 'Booked', 'Details', 'Paid out', 'Paid in'], $brought['table']['headings']);
        self::assertSame(['in' => 'Paid in', 'out' => 'Paid out'], array_intersect_key($brought['shape']['proposal']['columns']['amount'], ['in' => 1, 'out' => 1]));

        $looked = $this->putJson($this->at("/{$brought['id']}/shape"), ['name' => 'Invented bank', 'kind' => 'bank', 'shape' => array_diff_key([...$brought['shape']['proposal'], 'amounts' => 'point', 'days' => 'dmy'], ['version' => 1])])->assertOk()->json('data');
        self::assertSame([[], ['take', 'let_go', 'shape'], 2], [array_filter($looked['findings'], static fn (array $one): bool => $one['level'] === 'stops'), $looked['may'], count($looked['sample']['rows'])]);
        self::assertSame(['2026-03-13', '500.250'], [$looked['sample']['rows'][0]['values']['booked_on'], $looked['sample']['rows'][0]['values']['amount']]);
        self::assertStringNotContainsString('Rent from Noor', json_encode($looked['sample']), 'the words of the bank are for those who may read them');

        $this->postJson($this->at("/{$brought['id']}/take"), ['digest' => str_repeat('0', 64)])->assertUnprocessable()->assertJsonPath('problems', ['looked_at_meanwhile']);
        $asked = array_column(array_filter($looked['findings'], static fn (array $one): bool => $one['level'] === 'asks'), 'code');
        $taken = $this->postJson($this->at("/{$brought['id']}/take"), ['digest' => $looked['digest'], 'acknowledged' => $asked, 'because' => 'Seen with the bank.'])->assertOk()->json('data');
        self::assertSame(['taken', 2, ['undo'], null], [$taken['state']['key'], $taken['rows']['fresh'], $taken['may'], $taken['table']]);

        $list = $this->getJson($this->at())->assertOk()->json('data');
        self::assertSame([1, '2026-03-14', 1], [count($list['files']), $list['sources'][0]['covered_to'], $list['shapes']]);

        // The next one of the same bank needs nobody to explain it.
        $next = $this->bringBy($this->insider, ConnectSource::query()->withoutLegalEntityScope()->findOrFail($source['id']), 'april.csv', str_replace(['R-1', 'R-2', '/03/'], ['R-3', 'R-4', '/01/'], self::TABLE))->json('data');
        self::assertContains('take', $next['may']);
        $this->deleteJson($this->at("/{$next['id']}"))->assertOk()->assertJsonPath('data.state.key', 'let_go');

        $this->postJson($this->at("/{$brought['id']}/undo"), [])->assertUnprocessable();
        $this->postJson($this->at("/{$brought['id']}/undo"), ['because' => 'It was the wrong account.'])->assertOk()->assertJsonPath('data.state.key', 'undone')->assertJsonPath('data.undone_because', 'It was the wrong account.');
        self::assertSame(0, DB::table('fabric_movements')->where('legal_entity_id', $this->ours->id)->whereNull('gone_at')->count());

        $shapes = $this->getJson($this->at('/shapes'))->assertOk()->assertJsonPath('data.0.name', 'Invented bank')->json('data');
        $this->deleteJson($this->at("/shapes/{$shapes[0]['id']}"))->assertOk()->assertJsonPath('data', []);
        self::assertSame(
            ['enterprise.files.brought', 'enterprise.files.let_go', 'enterprise.files.shape_confirmed', 'enterprise.files.shape_ended', 'enterprise.files.source_opened', 'enterprise.files.taken', 'enterprise.files.undone'],
            DB::table('audit_logs')->where('action', 'like', 'enterprise.files.%')->distinct()->orderBy('action')->pluck('action')->all(),
        );
        self::assertStringNotContainsString('Rent from Noor', DB::table('audit_logs')->where('action', 'like', 'enterprise.files.%')->get()->toJson());
    }

    #[Test]
    public function a_file_belongs_to_its_company_and_what_it_holds_to_those_who_may_see_it(): void
    {
        $source = $this->fileSource($this->ours);
        $file = $this->bringBy($this->insider, $source, 'march.sta', self::mt940('2026-03-01', '100.000', '2026-03-31', '600.250', [['2026-03-13', '500.250', 'R-1']]))->assertCreated()->json('data');
        self::assertContains('take', $file['may']);

        foreach ([[$this->insider, $this->ownBooks->id], [$this->stranger, $this->theirs->id]] as [$person, $company]) {
            $this->actingAs($person)->getJson($this->at("/{$file['id']}", $company))->assertNotFound();
            $this->postJson($this->at("/{$file['id']}/take", $company), ['digest' => $file['digest']])->assertNotFound();
            $this->getJson($this->at('', $company))->assertOk()->assertJsonPath('data.files', []);
            $this->post($this->at('', $company), ['source' => $source->id, 'file' => UploadedFile::fake()->createWithContent('a.csv', self::TABLE)], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonPath('problems', ['source_unknown']);
        }

        self::assertContains($this->actingAs($this->stranger)->getJson($this->at())->status(), [403, 404]);

        // Somebody who connects but may not see the treasury learns that a file came, and nothing of it.
        $connects = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT], [$this->books['ours']->id]);
        $seen = $this->actingAs($connects)->getJson($this->at("/{$file['id']}"))->assertOk()->json('data');
        self::assertSame([false, null, null, [], [], null], [$seen['may_read'], $seen['digest'], $seen['sample'], $seen['statements'], $seen['findings'], $seen['table']]);
        $this->postJson($this->at("/{$file['id']}/take"), ['digest' => $file['digest']])->assertUnprocessable()->assertJsonPath('problems', ['no_permission_for_it']);
        self::assertSame(0, DB::table('fabric_movements')->count());

        $views = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY], [$this->books['ours']->id]);
        $this->actingAs($views)->getJson($this->at())->assertForbidden();

        $this->turnTheEnterprise(false, $this->ours);
        self::assertGreaterThanOrEqual(400, $this->actingAs($this->insider)->getJson($this->at("/{$file['id']}"))->status());
    }

    #[Test]
    public function the_lines_of_a_table_are_for_whoever_brought_it_and_those_who_may_read_everything_in_it(): void
    {
        $bank = $this->fileSource($this->ours);
        $file = $this->bringBy($this->insider, $bank, 'march.csv', self::TABLE)->assertCreated()->json('data');
        self::assertSame('Rent from Noor', $file['table']['rows'][0][2]);
        $at = $this->at("/{$file['id']}");
        $sees = fn (string ...$also): User => $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT, ...$also], [$this->books['ours']->id])->fresh();
        $said = ['name' => 'Taken for sales', 'kind' => 'orders', 'shape' => array_diff_key([...$file['shape']['proposal'], 'amounts' => 'point', 'days' => 'dmy'], ['version' => 1])];

        // Neither the right to connect, nor that to the shops, nor that to the treasury without what the bank wrote opens
        // them. Asking for another look, by whatever name the table is called in it, opens them no more.
        foreach ([[], [P::ENTERPRISE_VIEW_COMMERCE], [P::ENTERPRISE_VIEW_TREASURY]] as $holds) {
            $reader = $sees(...$holds);

            foreach ([['putJson', $at, ['kind' => 'bank']], ['putJson', $at, ['kind' => 'orders']], ['putJson', "{$at}/shape", $said]] as [$verb, $where, $with]) {
                $this->actingAs($reader)->{$verb}($where, $with)->assertUnprocessable()->assertJsonPath('problems', ['not_theirs_to_explain']);
            }

            $answer = $this->actingAs($reader)->getJson($at)->assertOk();
            self::assertStringNotContainsString('Rent from Noor', (string) $answer->getContent());
            $seen = $answer->json('data');
            self::assertSame([null, null, [], ['let_go']], [$seen['table'], $seen['shape'], $seen['asked'], $seen['may']]);
        }

        // Whoever may read a bank whole says what the table is, and whoever brought it goes on seeing it after that.
        $reads = $sees(P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_BANK_DETAILS);
        self::assertSame('Rent from Noor', $this->actingAs($reads)->putJson($at, ['kind' => 'bank'])->assertOk()->json('data.table.rows.0.2'));
        $brought = $this->actingAs($this->insider)->getJson($at)->assertOk()->json('data');
        self::assertSame(['Rent from Noor', $reads->name], [$brought['table']['rows'][0][2], $brought['looked']['by']]);

        // Of a table nobody named yet it is not known what stands in it, so it takes everything a table can tell.
        $anything = $this->bringBy($this->insider, $this->fileSource($this->ours, 'table', 'Invented list'), 'list.csv', "Alpha,Beta\none,two\n")->assertCreated()->json('data');
        self::assertNull($anything['dataset']);
        self::assertSame([['one', 'two']], $anything['table']['rows']);
        $this->actingAs($reads)->putJson($this->at("/{$anything['id']}"), ['kind' => 'bank'])->assertUnprocessable()->assertJsonPath('problems', ['not_theirs_to_explain']);
        self::assertNull($this->actingAs($reads)->getJson($this->at("/{$anything['id']}"))->assertOk()->json('data.table'));
        self::assertSame([['one', 'two']], $this->actingAs($this->owner)->getJson($this->at("/{$anything['id']}"))->assertOk()->json('data.table.rows'));
    }

    #[Test]
    public function whoever_may_not_see_the_treasury_sees_a_statement_without_its_account_its_days_and_its_currency(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->bring($source, 'march.sta', self::mt940('2026-03-01', '0.000', '2026-03-31', '5.000', [['2026-03-05', '5.000', 'A1']]));
        $this->takeFile($source, $import);
        $told = function (User $by) use ($import): array {
            $list = $this->actingAs($by)->getJson($this->at())->assertOk()->json('data');
            $one = $this->getJson($this->at("/{$import->id}"))->assertOk()->json('data');

            return [...array_map(static fn (array $its): array => [$its['account'], $its['from'], $its['to']], [$list['files'][0], $one]), $list['sources'][0]['covered_to'], $list['sources'][0]['has_files'], $one['seen']['currencies']];
        };

        $itsOwn = ['0300', '2026-03-05', '2026-03-31'];
        self::assertSame([$itsOwn, $itsOwn, '2026-03-31', true, ['KWD' => 2]], $told($this->insider));
        $connects = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT], [$this->books['ours']->id]);
        self::assertSame([[null, null, null], [null, null, null], null, true, []], $told($connects));
    }

    #[Test]
    public function what_is_no_table_and_no_statement_is_refused_with_its_reason(): void
    {
        $source = $this->fileSource($this->ours);

        foreach (['program.csv' => "MZ\x90\x00\x03\x00\x00\x00", 'empty.csv' => '', 'letter.pdf' => '%PDF-1.7 invented'] as $name => $contents) {
            $refused = $this->bringBy($this->insider, $source, $name, $contents)->assertUnprocessable()->json();
            self::assertNotEmpty($refused['details'][0]['en'] ?? $refused['message'], $name);
        }

        self::assertSame(0, ConnectImport::query()->withoutLegalEntityScope()->where('state', ConnectImport::LOOKED)->count());
    }

    /** The scanner speaks before anything reads the file, and its silence is not taken for a yes. */
    #[Test]
    public function what_a_scan_objects_to_or_nobody_could_scan_is_neither_read_nor_kept(): void
    {
        $source = $this->fileSource($this->ours);
        $says = null;
        $this->app->bind(FileScanner::class, static function () use (&$says): FileScanner {
            return new class($says) implements FileScanner
            {
                public function __construct(private readonly ScanVerdict $says) {}

                public function scan(string $path): ScanVerdict
                {
                    return $this->says;
                }
            };
        });

        foreach (['malware_found' => ScanVerdict::quarantined('test-scanner', 'Invented.Mark', '9.9'), 'scanner_silent' => ScanVerdict::waiting()] as $why => $says) {
            $this->bringBy($this->insider, $source, 'march.csv', self::TABLE)->assertUnprocessable()->assertJsonPath('problems', [$why]);
        }

        self::assertSame(0, ConnectImport::query()->withoutLegalEntityScope()->count());
        self::assertSame([], Storage::disk(config('premier.exports.disk', 'local'))->allFiles());

        $says = ScanVerdict::clean('test-scanner', '9.9');
        $this->bringBy($this->insider, $source, 'march.csv', self::TABLE)->assertCreated();
    }

    /** Filled in as it is, every template is understood without a question about its columns. */
    #[Test]
    public function every_template_is_understood_in_both_languages(): void
    {
        $source = $this->fileSource($this->ours, 'table');

        foreach (Kinds::all() as $kind) {
            // A person asks as many questions in a minute as are allowed, and there are more kinds than that.
            $this->travel(1)->minutes();
            $this->actingAs($this->owner)->getJson($this->at('/kinds/'.$kind->key))->assertOk()->assertJsonPath('data.key', $kind->key);

            foreach (['en', 'ar'] as $language) {
                $contents = (string) $this->get($this->at("/kinds/{$kind->key}/template?language={$language}"))->assertOk()->getContent();
                $file = $this->bringBy($this->owner, $source, $kind->key.'.csv', $contents, ['kind' => $kind->key]);
                self::assertSame(201, $file->status(), $kind->key.' '.$language.' '.$file->getContent());
                self::assertSame([], array_column($file->json('data.shape.open') ?? [], 'code'), $kind->key.' '.$language);
                $this->deleteJson($this->at('/'.$file->json('data.id')))->assertOk();
            }
        }

        $this->getJson($this->at('/kinds/of_nothing'))->assertNotFound();
        $this->getJson($this->at('/kinds/of_nothing/template'))->assertNotFound();
    }

    #[Test]
    public function every_reason_has_words_in_both_languages(): void
    {
        $keys = [
            ...array_map(static fn (string $one): string => 'findings.'.$one, array_keys(Looks::FINDINGS)),
            ...array_map(static fn (string $one): string => 'refused.'.$one, array_filter((new \ReflectionClass(FileRefused::class))->getConstants(), is_string(...))),
        ];
        $sources = implode("\n", array_map(static fn (string $path): string => (string) file_get_contents($path), [...glob(app_path('Domain/Connect/Files/*.php')), ...glob(app_path('Domain/Connect/Files/Shapes/*.php')), app_path('Http/Controllers/Api/V1/Enterprise/Files/FileController.php')]));
        preg_match_all("/new ImportRefused\('([a-z_]+)'[,)]/", $sources, $refused);
        $keys = [...$keys, ...array_map(static fn (string $one): string => (__('enterprise_files.problems.'.$one, locale: 'en') === 'enterprise_files.problems.'.$one ? 'refused.' : 'problems.').$one, array_unique($refused[1])), 'refused.center_off', 'refused.center_stopped'];
        self::assertGreaterThan(40, count($keys));

        foreach (['en', 'ar'] as $language) {
            foreach ($keys as $key) {
                self::assertNotSame('enterprise_files.'.$key, __('enterprise_files.'.$key, locale: $language), $language.' '.$key);
            }
        }
    }
}
