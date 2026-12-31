<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Files;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\CannotBeAsked;
use App\Domain\Enterprise\Views\Asked\Question;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Trust;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Generator;

/**
 * An answer as a file: the same question, the same figures, and above them whose they are, how far they can be relied on
 * and what is missing. It is made for its reader and handed only to whoever may still see all of it.
 */
final readonly class ViewFile
{
    /** What the export says it is, for whoever hands it over later. */
    public const VIEW = 'enterprise_view';

    public const FORMATS = ['pdf', 'xlsx', 'csv'];

    /** Rows of one table that go into a file. More than these are named and not left out in silence. */
    public const ROWS = 5000;

    public function __construct(private Views $views, private ReportRunner $runner) {}

    /** The first right this reader lacks for a file of it, or null where they may take one. */
    public static function whatIsMissing(ViewDefinition $view, User $reader): ?string
    {
        return $reader->firstMissing(Permissions::filesNeed(Views::permissionsOf($view)));
    }

    /**
     * @param  non-empty-list<int>  $companies  judged by whoever calls, and again by `Views`
     * @param  array<string, mixed>  $given  the question in the words of its address
     * @param  list<array<string, mixed>>  $leftOut  companies that were asked for and are closed
     * @param  array<string, mixed>  $about  what else the file says of itself
     */
    public function make(User $reader, string $key, array $companies, array $given, string $format, string $locale, array $leftOut = [], array $about = [], ?CarbonImmutable $on = null): ReportExport
    {
        $view = $this->views->get($key);
        $is = $view->definition();
        $is->isExported || throw CannotBeAsked::because(['format' => Said::of('enterprise_ground.wrong.no_file')]);

        $ask = $this->whole($this->views->ask($key, $reader, $companies, array_diff_key($given, ['page' => 0, 'size' => 0]), $on));
        $missing = self::whatIsMissing($is, $reader);
        $missing === null || throw MissingPermission::of($missing, $reader);

        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies))));
        $named = LegalEntity::query()->withoutGlobalScopes()->whereKey($companies)->orderBy('id')->get();
        $filters = [
            'view' => self::VIEW, 'of' => $key, 'title' => ['en' => $is->title->in('en'), 'ar' => $is->title->in('ar')],
            'companies' => $books, 'legal_entity_ids' => $companies, 'from' => $ask->days->startDate(), 'to' => $ask->days->endDate(),
            'question' => Question::toKept($view, $given), ...($ask->currency === null ? [] : ['currency' => $ask->currency]),
            // Every right it took, asked again when it is fetched. What a part of it took beside is added once it is known.
            'relies_on' => $relies = array_values(array_unique([...Views::permissionsOf($is), ...(count($companies) > 1 ? [Permissions::REPORTS_VIEW_COMBINED] : [])])),
        ];
        $in = new InWords($locale);

        return $this->runner->runView($reader, $format, $filters, [
            ...ReportMeta::build($filters, $locale, $about), 'synced' => null,
            'companies' => $named->map(static fn (LegalEntity $one): string => $one->displayName($locale))->implode($locale === 'ar' ? '، ' : ', '),
            ...($is->isOfDays ? [] : ['period' => null]),
        ], function () use ($ask, $key, $view, $is, $format, $locale, $in, $leftOut, $relies): array {
            $answer = $this->views->inAFile($ask, $key);
            $tables = (new ViewTables($locale))->of($answer->blocks);

            return [
                'title' => $is->title->in($locale),
                'about' => ['relies_on' => array_values(array_unique([...$relies, ...$answer->opened]))],
                'notes' => $this->notes($answer, $ask, $view->definition(), $in, $leftOut, $this->views->choices($ask, $key)),
                ...($format === 'csv' ? ['headers' => [$is->title->in($locale)], 'rows' => self::oneUnderTheOther($tables)] : ['is_of_tables' => true, 'rows' => self::each($tables)]),
            ];
        });
    }

    /** The same question for everything there is, and not for the page in view. */
    private function whole(Ask $ask): Ask
    {
        return new Ask($ask->reader, $ask->companies, $ask->days, $ask->against, $ask->currency, $ask->withTax, $ask->only, 1, self::ROWS, $ask->sort);
    }

    /**
     * @param  list<array<string, mixed>>  $leftOut
     * @param  array<string, list<array{value: int|string, title: Said|string}>>  $choices
     * @return list<string>
     */
    private function notes(Answer $answer, Ask $ask, ViewDefinition $view, InWords $in, array $leftOut, array $choices): array
    {
        $only = array_map(static fn (string $filter, string|int|array $value): string => $in->say('only', [
            'filter' => Said::of('enterprise_ground.filters.'.$filter),
            'value' => (string) $in->words(array_find($choices[$filter] ?? [], static fn (array $one): bool => $one['value'] === $value)['title'] ?? $value),
        ]), array_keys($ask->only), $ask->only);

        $inATable = array_merge(...array_map(static fn (Trust $one): array => $one->sources, array_values(array_filter($answer->blocks, static fn (Block $one): bool => $one instanceof Trust))));

        return array_values(array_filter([
            $view->about->in($in->locale),
            $in->say('state.'.($answer->state ?? Answer::READY)),
            $answer->asOf === null ? null : $in->say('as_of', ['at' => $answer->asOf->timezone(BusinessTime::zone())->format('Y-m-d H:i')]),
            ...array_map(static fn (array $one): string => $in->say('left_out', ['company' => ['en' => $one['name'], 'ar' => $one['name_ar']], 'why' => $one['says'] ?? '']), $leftOut),
            $ask->against === null ? null : $in->say('against', ['from' => $ask->against->startDate(), 'to' => $ask->against->endDate()]),
            ...$only,
            $view->isOfDays ? $in->say($ask->withTax ? 'gross' : 'net') : null,
            // Every source that is not whole by its name, with why, where no table of the file says the same of it.
            ...array_map(static fn (Covered $one): string => $in->say($one->why === null ? 'source_stands' : 'source_why', [
                'source' => $one->name, 'state' => Said::of('enterprise_ground.file.covered.'.$one->state), ...($one->why === null ? [] : ['why' => $one->why]),
            ]), array_values(array_filter($answer->coverage, static fn (Covered $one): bool => ! in_array($one->state, [Covered::VERIFIED, Covered::COMPLETE], true) && ! in_array($one, $inATable)))),
            ...array_map(static fn (Said $one): string => $in->say('missing', ['what' => $one]), $answer->gaps),
            ...array_map(static fn (Said $one): string => $in->say('withheld', ['what' => $one]), $answer->withheld),
            $answer->method === null ? null : $in->say('method', ['how' => $answer->method]),
        ]));
    }

    /** @param  list<BundledTable>  $tables */
    private static function each(array $tables): Generator
    {
        yield from $tables;
    }

    /**
     * A file of one table holds them one under the other, each with its title and its headings.
     *
     * @param  list<BundledTable>  $tables
     */
    private static function oneUnderTheOther(array $tables): Generator
    {
        foreach ($tables as $table) {
            yield [''];
            yield [$table->title];

            foreach ($table->notes as $note) {
                yield [$note];
            }

            $table->isProse() || yield $table->headings();
            yield from $table->lines();
        }
    }
}
