<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Files\Bank\Section;
use App\Domain\Connect\Files\Kinds\Kind;
use App\Domain\Connect\Files\Kinds\Kinds;
use App\Domain\Connect\Files\Shapes\Proposal;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Connect\Files\Written\Heard;
use App\Domain\Fabric\Intake\Reads;
use App\Domain\Support\Tables\TableFile;
use App\Models\ConnectImport;
use App\Models\ConnectMapping;
use App\Models\ConnectSource;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;

/**
 * Looks a file through and says what it holds and what is odd about it. Nothing is taken in here.
 *
 * What it finds stops the file, is asked of the person who brought it, or is only said. A balance that does not go with
 * its movements is asked: a bank can be wrong, and only somebody who knows the account can say that it is.
 */
final readonly class Looks
{
    public const STOPS = 'stops';

    public const ASKS = 'asks';

    public const SAYS = 'says';

    /** Every finding there is, and what it does. Its words are `enterprise_files.findings`. */
    public const FINDINGS = [
        'shape_needed' => self::STOPS, 'headings_changed' => self::STOPS, 'told_missing' => self::STOPS, 'several_accounts' => self::STOPS, 'another_account' => self::STOPS, 'brought_before' => self::STOPS,
        'nothing_can_be_taken' => self::STOPS, 'days_by_other_columns' => self::STOPS,
        'does_not_fit' => self::ASKS, 'balances_break' => self::ASKS, 'does_not_go_on' => self::ASKS, 'lines_refused' => self::ASKS, 'account_of_another_source' => self::ASKS, 'account_written_otherwise' => self::ASKS, 'more_follows' => self::ASKS,
        'another_currency' => self::ASKS, 'number_used_again' => self::ASKS, 'statements_overlap' => self::ASKS, 'stand_under_another_number' => self::ASKS, 'changes_what_stands' => self::ASKS, 'other_sheets' => self::ASKS,
        'days_another_way' => self::ASKS, 'days_either_way' => self::ASKS, 'amounts_another_way' => self::ASKS, 'amounts_either_way' => self::ASKS,
        'not_checked' => self::SAYS, 'no_account_named' => self::SAYS, 'days_between' => self::SAYS, 'already_there' => self::SAYS, 'several_currencies' => self::SAYS, 'cards_left_out' => self::SAYS, 'columns_not_read' => self::SAYS,
        'parts_do_not_fit' => self::SAYS, 'lines_do_not_add_up' => self::SAYS, 'older_than_what_stands' => self::SAYS,
    ];

    /** So many of the first lines settle what the columns mean. */
    private const SAMPLE = 500;

    public function __construct(private Readings $readings, private Stands $stands, private ShapeDesk $shapes, private Reads $reads) {}

    /**
     * @return array<string, mixed> what is written of the import
     *
     * @throws FileRefused
     */
    public function at(ConnectImport $import, ConnectSource $source, string $path): array
    {
        return Format::isAStatement($import->format) ? $this->atStatements($import, $source, $path) : $this->atATable($import, $source, $path);
    }

    /** @return array<string, mixed> */
    private function atStatements(ConnectImport $import, ConnectSource $source, string $path): array
    {
        $reading = $this->readings->of($import, $source, $path, null);
        $all = $reading->sections();
        $accounts = [];

        foreach ($all as $section) {
            $accounts[$section->digest ?? ''] ??= ['account' => $section->digest, 'hint' => $section->hint, 'currency' => $section->currency];
        }

        $wanted = $import->told['account'] ?? null;

        if (count($accounts) > 1 && ! isset($accounts[$wanted])) {
            return $this->told($import, 'movements', 'bank', null, ['accounts' => array_values($accounts)], [self::finding('several_accounts', ['accounts' => count($accounts)])]);
        }

        $seen = $this->seen($reading, $source);
        $sections = array_values(count($accounts) > 1 ? array_filter($all, static fn (Section $one): bool => $one->digest === $wanted) : $all);
        $its = $sections[0] ?? null;
        $from = min(array_filter(array_map(static fn (Section $one): ?string => $one->from, $sections)) ?: [null]);
        $to = max(array_filter(array_map(static fn (Section $one): ?string => $one->to, $sections)) ?: [null]);
        $fits = array_all($sections, static fn (Section $one): bool => $one->fits() === true);
        $findings = [
            ...$this->ofTheAccount($its, $source), ...$this->ofTheBalances($sections, $reading->repeated() > 0), ...$this->ofItsNeighbours($sections, $source, $from, $to), ...$this->ofTheRows($seen->told(), $source),
            ...($reading->repeated() === 0 ? [] : [self::finding('statements_overlap', ['rows' => $reading->repeated()])]), ...$this->ofWhatStands($seen, $reading, $fits),
        ];

        return [
            ...$this->told($import, 'movements', 'bank', null, ['accounts' => array_values($accounts), 'sections' => array_map(static fn (Section $one): array => $one->told(), $sections), 'seen' => $seen->told()], $findings),
            'account_digest' => $its?->digest, 'account_hint' => $its?->hint, 'covers_from' => $from, 'covers_to' => $to,
        ];
    }

    /** @return array<string, mixed> */
    private function atATable(ConnectImport $import, ConnectSource $source, string $path): array
    {
        $company = (int) $source->legal_entity_id;
        $mapping = $import->connect_mapping_id === null ? null : $this->shapes->find($company, (int) $import->connect_mapping_id);
        $told = ['headings_at' => $import->told['headings_at'] ?? null, 'sheet' => $import->told['sheet'] ?? null];
        $kept = $mapping === null ? null : Shape::of($mapping->body);
        $told = $kept === null ? $told : ['headings_at' => $kept->headingsAt ?? $told['headings_at'], 'sheet' => $kept->sheet ?? $told['sheet']];
        $table = Format::reader($import->format, $told);
        $head = Format::head($import->format, $path, $told);
        $headings = $head['headings'];
        $sample = [];

        foreach ($table->rows($path) as $cells) {
            $sample[] = $cells;

            if (count($sample) === self::SAMPLE) {
                break;
            }
        }

        $proposal = new Proposal($headings, $sample);
        $kind = Kinds::find($import->told['kind'] ?? null);
        $mapping ??= $this->shapes->knownBy($import, $headings, $kind?->key);
        $changed = null;

        if ($mapping === null && $kind === null) {
            $last = ConnectImport::query()->where('connect_source_id', $source->id)->where('state', ConnectImport::TAKEN)->whereNotNull('connect_mapping_id')->orderByDesc('taken_at')->first();
            $changed = $last === null ? null : $this->standing($company, (int) $last->connect_mapping_id);
        } elseif ($mapping !== null && array_diff(Shape::of($mapping->body)->used(), $headings) !== []) {
            [$changed, $mapping] = [$mapping, null];
        }

        $about = ['headings' => $headings, 'headings_at' => $head['line'], 'sheet' => $head['sheet'], 'left_out' => $proposal->leftOut()];

        if ($mapping === null) {
            $like = $changed === null ? $this->shapes->like($company, $headings, $kind?->key) : null;
            $kind ??= Kinds::find($changed?->kind ?? $like?->kind) ?? $proposal->likeliest();

            return $this->told($import, $kind?->dataset, $kind?->key, null, [...$about, ...$this->proposed($proposal, $kind, $changed ?? $like, $told, $source, $changed === null)], [$changed === null ? self::finding('shape_needed') : self::finding('headings_changed', self::changes($changed, $headings))]);
        }

        $shape = Shape::of($mapping->body);
        $missing = array_values(array_diff($shape->asked(), array_keys(array_filter($import->told['given'] ?? [], static fn (mixed $one): bool => is_string($one) && trim($one) !== ''))));

        if ($missing !== []) {
            return $this->told($import, $shape->dataset, $mapping->kind, $mapping, [...$about, 'asked' => $shape->asked()], [self::finding('told_missing', ['fields' => $missing])]);
        }

        $reading = $this->readings->of($import, $source, $path, $shape);
        $heard = new Heard(Proposal::columnsOf($shape, true), Proposal::columnsOf($shape, false));
        $seen = $this->seen($reading, $source, $heard->hear(...));
        $rows = $seen->told();
        $break = $seen->balancesBreak();
        $findings = [
            ...$this->ofTheRows($rows, $source),
            ...($break === null ? [] : [self::finding('balances_break', $break)]),
            ...($seen->linesOff() === 0 ? [] : [self::finding('lines_do_not_add_up', ['lines' => $seen->linesOff()])]),
            ...$this->ofTheWays($import, $source, $mapping, $shape, $proposal, $heard),
            ...$this->ofWhatStands($seen, $reading, false), ...$this->ofTheirColumns($import, $source, $shape, $seen),
            ...(($others = Format::otherSheets($import->format, $path, $told, $head['sheet'])) === [] ? [] : [self::finding('other_sheets', ['sheets' => $others])]),
            ...($proposal->leftOut() === [] ? [] : [self::finding('cards_left_out', ['columns' => $proposal->leftOut()])]),
            ...(($unread = array_values(array_diff($headings, $shape->used(), $proposal->leftOut()))) === [] ? [] : [self::finding('columns_not_read', ['columns' => $unread])]),
        ];

        return [...$this->told($import, $shape->dataset, $mapping->kind, $mapping, [...$about, 'asked' => $shape->asked(), 'seen' => $rows], $findings), 'covers_from' => $rows['from'], 'covers_to' => $rows['to']];
    }

    private function seen(Reading $reading, ConnectSource $source, ?Closure $hears = null): Seen
    {
        $seen = new Seen($source, $this->stands, $this->reads, CarbonImmutable::now('UTC'));

        foreach ($reading->rows($hears) as $found) {
            $seen->hear($found);
        }

        return $seen;
    }

    /**
     * How the file goes with what came in before it, once all of its rows were seen.
     *
     * @param  bool  $fits  whether each statement of it comes to its closing balance, so that a number used again is a movement of its own
     * @return list<array<string, mixed>>
     */
    private function ofWhatStands(Seen $seen, Reading $reading, bool $fits): array
    {
        $again = $reading->numberedAgain();
        $others = $seen->underOtherNumbers();

        return [
            ...($fits || $again['rows'] === 0 ? [] : [self::finding('number_used_again', ['rows' => $again['rows'], 'at' => $again['line']])]),
            ...($others === 0 ? [] : [self::finding('stand_under_another_number', ['rows' => $others])]),
            ...($seen->changes() === 0 ? [] : [self::finding('changes_what_stands', ['rows' => $seen->changes()])]),
        ];
    }

    /**
     * Days that stand already out of a table which cut them another way: by campaign there, by campaign and country here.
     * No number of the one is a number of the other, so both would stand, and the same day would be told twice.
     *
     * @return list<array<string, mixed>>
     */
    private function ofTheirColumns(ConnectImport $import, ConnectSource $source, Shape $shape, Seen $seen): array
    {
        $cut = $shape->cut();
        $plain = static fn (array $by): array => array_map(TableFile::plain(...), $by);
        [$rows, $columns] = [0, []];

        foreach ($cut === null ? [] : $this->stands->byShape($source, $import, $shape->dataset, $seen->days()) as $one) {
            $its = Shape::of($one['body'])->cut() ?? [];
            // The same columns under other headings are the same, unless nothing of the file is found again: a campaign by its number there and by its name here.
            $isOther = array_diff_key($its, $cut) !== [] || array_diff_key($cut, $its) !== [] || ($plain($its) !== $plain($cut) && $seen->there($shape->dataset) === 0);
            [$rows, $columns] = $isOther ? [$rows + $one['rows'], [...$columns, ...array_values($its)]] : [$rows, $columns];
        }

        return $rows === 0 ? [] : [self::finding('days_by_other_columns', ['rows' => $rows, 'columns' => array_values(array_unique(array_filter($columns)))])];
    }

    /**
     * Whether every day and amount of the file goes with the way they are read. One that can be read two ways is asked,
     * unless somebody settled it for this very file, or an earlier one of this source was taken in by the same table and
     * the days say nothing against it.
     *
     * @return list<array<string, mixed>>
     */
    private function ofTheWays(ConnectImport $import, ConnectSource $source, ConnectMapping $mapping, Shape $shape, Proposal $proposal, Heard $heard): array
    {
        $findings = [];
        $readBy = static fn () => ConnectImport::query()->where('connect_source_id', $source->id)->where('connect_mapping_id', $mapping->id);
        // Whoever said what the columns of the first one mean was asked for what stood open then.
        $isNew = $readBy()->where('id', '<', $import->id)->doesntExist();
        $wasRead = $readBy()->whereKeyNot($import->id)->where('state', ConnectImport::TAKEN)->exists();

        foreach (['days' => $heard->days($shape->days), 'amounts' => $heard->amounts($shape->amounts)] as $what => $is) {
            $isSettled = $isNew ? count($proposal->possible($shape, $what === 'days')) > 1 : $wasRead && ! $is['is_odd'];

            if ($is['state'] === 'other' || ($is['state'] === 'either' && ! $isSettled)) {
                $findings[] = self::finding($what.($is['state'] === 'other' ? '_another_way' : '_either_way'), ['example' => $is['example']]);
            }
        }

        return $findings;
    }

    /**
     * What the columns seem to mean. Where the table looked different before, what it was read by is the beginning. What
     * another source was read by says what the columns are, and not in which currency or how its days are written.
     *
     * @param  array{headings_at: ?int, sheet: ?int}  $told
     * @return array<string, mixed>
     */
    private function proposed(Proposal $proposal, ?Kind $kind, ?ConnectMapping $changed, array $told, ConnectSource $source, bool $isElsewhere): array
    {
        if ($kind === null) {
            return ['proposal' => null];
        }

        $shape = $proposal->for($kind, $told['headings_at'], $told['sheet']);
        $body = $shape->body();

        if ($changed !== null && $isElsewhere) {
            $its = Shape::of([...Shape::of($changed->body)->body(), 'days' => null, 'amounts' => null, 'zone' => null, 'headings_at' => $told['headings_at'], 'sheet' => $told['sheet'], ...($source->currency === null ? [] : ['currency' => null])]);
            [$days, $amounts] = [$proposal->possible($its, true), $proposal->possible($its, false)];
            $shape = $its;
            $body = [...$its->body(), 'days' => count($days) === 1 ? $days[0] : null, 'amounts' => count($amounts) === 1 ? $amounts[0] : null];
        } elseif ($changed !== null) {
            $before = Shape::of($changed->body)->body();
            $there = static fn (array $one): bool => array_diff([...(array) ($one['from'] ?? []), ...array_filter([$one['in'] ?? null, $one['out'] ?? null])], $body['headings']) === [];
            $body = [...$body, 'columns' => [...$body['columns'], ...array_filter($before['columns'], $there)], 'currency' => $before['currency'], 'zone' => $before['zone'], 'days' => $body['days'] ?? $before['days'], 'amounts' => $body['amounts'] ?? $before['amounts']];
        }

        return ['proposal' => $body, 'open' => Shape::of($body)->problems(), 'days' => $proposal->possible($shape, true), 'amounts' => $proposal->possible($shape, false)];
    }

    /**
     * @param  list<string>  $headings
     * @return array{missing: list<string>, new: list<string>, shape: string}
     */
    private static function changes(ConnectMapping $mapping, array $headings): array
    {
        $before = Shape::of($mapping->body);

        return ['missing' => array_values(array_diff($before->used(), $headings)), 'new' => array_values(array_diff($headings, $before->headings)), 'shape' => $mapping->name];
    }

    private function standing(int $company, int $mapping): ?ConnectMapping
    {
        $was = $this->shapes->find($company, $mapping);

        return $was === null ? null : $this->shapes->of($company)->firstWhere('shape', $was->shape);
    }

    /** @return list<array<string, mixed>> */
    private function ofTheAccount(?Section $its, ConnectSource $source): array
    {
        if ($its === null) {
            return [];
        }

        if ($its->digest === null) {
            return [self::finding('no_account_named')];
        }

        $before = $this->readings->accountsOf($source);
        $isLikeIt = $before !== [] && $its->hint !== null && ConnectImport::query()->where('connect_source_id', $source->id)->where('state', ConnectImport::TAKEN)->where('account_hint', $its->hint)->exists();

        // What is known of the same account elsewhere is known in this company alone.
        $other = ConnectImport::query()->where('legal_entity_id', $source->legal_entity_id)->where('connect_source_id', '<>', $source->id)->where('state', ConnectImport::TAKEN)->where('account_digest', $its->digest)->with('connectSource')->first();

        return match (true) {
            $before !== [] && ! in_array($its->digest, $before, true) => [self::finding($isLikeIt ? 'account_written_otherwise' : 'another_account', ['hint' => $its->hint])],
            $before === [] && $other !== null => [self::finding('account_of_another_source', ['name' => $other->connectSource?->name])],
            default => [],
        };
    }

    /**
     * @param  list<Section>  $sections
     * @return list<array<string, mixed>>
     */
    private function ofTheBalances(array $sections, bool $areRepeated): array
    {
        $findings = [];

        foreach ($sections as $at => $section) {
            $which = ['statement' => $section->statement ?? (string) ($at + 1)];

            if ($section->fits() === false) {
                $findings[] = self::finding('does_not_fit', [...$which, 'difference' => (string) $section->difference(), 'currency' => $section->currency]);
            } elseif ($section->fits() === null) {
                $findings[] = self::finding('not_checked', $which);
            }

            $section->partsOff > 0 && $findings[] = self::finding('parts_do_not_fit', [...$which, 'lines' => $section->partsOff]);
            $next = $sections[$at + 1] ?? null;

            // Of two that tell of the same days, neither goes on from the other.
            if ($next !== null && ! ($areRepeated && $next->sharesDaysWith($section) && ! $next->goesOnFrom($section)) && $next->currency === $section->currency && $section->isFollowedBy($next->opening['amount'] ?? null) === false) {
                $findings[] = self::finding('does_not_go_on', ['day' => $next->from]);
            }
        }

        if ($sections !== [] && ! $sections[count($sections) - 1]->isWhole) {
            $findings[] = self::finding('more_follows');
        }

        return $findings;
    }

    /**
     * How the file joins what came in before it and after it, whichever way round they arrive.
     *
     * @param  list<Section>  $sections
     * @return list<array<string, mixed>>
     */
    private function ofItsNeighbours(array $sections, ConnectSource $source, ?string $from, ?string $to): array
    {
        if ($sections === [] || $from === null || $to === null) {
            return [];
        }

        $taken = static fn () => ConnectImport::query()->where('connect_source_id', $source->id)->where('state', ConnectImport::TAKEN)->whereNotNull('covers_to');
        $first = array_reduce($sections, static fn (?Section $one, Section $other): Section => $one === null || $other->from < $one->from ? $other : $one);
        $last = array_reduce($sections, static fn (?Section $one, Section $other): Section => $one === null || $other->to >= $one->to ? $other : $one);
        $before = $taken()->where('covers_to', '<', $from)->orderByDesc('covers_to')->first();
        $after = $taken()->where('covers_from', '>', $to)->orderBy('covers_from')->first();
        $findings = [];

        foreach ([[$before === null ? null : self::balance($before, 'closing'), $first->opening['amount'] ?? null, $first->currency, $before?->covers_to?->toDateString(), $from], [self::balance($after, 'opening'), $last->closing['amount'] ?? null, $last->currency, $to, $after?->covers_from?->toDateString()]] as [$theirs, $ours, $currency, $day, $next]) {
            if ($theirs !== null && $ours !== null && $theirs['currency'] === $currency) {
                BigDecimal::of($theirs['amount'])->isEqualTo($ours) || $findings[] = self::finding('does_not_go_on', ['day' => $day]);
            } elseif ($day !== null && $next !== null && CarbonImmutable::parse($day)->addDay()->toDateString() < $next) {
                $findings[] = self::finding('days_between', ['from' => $day, 'to' => $next]);
            }
        }

        $after === null || $findings[] = self::finding('older_than_what_stands', ['day' => $after->covers_from?->toDateString()]);

        return $findings;
    }

    /** @return array{amount: string, currency: ?string}|null */
    private static function balance(?ConnectImport $import, string $which): ?array
    {
        $sections = $import?->found['sections'] ?? [];
        $section = array_reduce($sections, static fn (?array $one, array $other): array => $one === null || ($which === 'closing' ? $other['to'] >= $one['to'] : $other['from'] < $one['from']) ? $other : $one);

        return is_array($section) && isset($section[$which]['amount']) ? ['amount' => $section[$which]['amount'], 'currency' => $section['currency']] : null;
    }

    /**
     * @param  array<string, mixed>  $rows
     * @return list<array<string, mixed>>
     */
    private function ofTheRows(array $rows, ConnectSource $source): array
    {
        $there = array_sum(array_column($rows['datasets'], 'there'));
        $good = array_sum(array_column($rows['datasets'], 'rows'));
        $findings = [];

        if ($good === 0) {
            return [self::finding('nothing_can_be_taken', ['lines' => $rows['refused']])];
        }

        $rows['refused'] > 0 && $findings[] = self::finding('lines_refused', ['lines' => $rows['refused']]);
        $there > 0 && $findings[] = self::finding('already_there', ['rows' => $there]);
        count($rows['currencies']) > 1 && $findings[] = self::finding('several_currencies', ['currencies' => array_keys($rows['currencies'])]);
        $source->currency !== null && count($rows['currencies']) === 1 && ! isset($rows['currencies'][$source->currency]) && $findings[] = self::finding('another_currency', ['currencies' => array_keys($rows['currencies'])]);

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $about
     * @param  list<array<string, mixed>>  $findings
     * @return array<string, mixed>
     */
    private function told(ConnectImport $import, ?string $dataset, ?string $kind, ?ConnectMapping $mapping, array $about, array $findings): array
    {
        $before = ConnectImport::query()->where('connect_source_id', $import->connect_source_id)->where('file_sha256', $import->file_sha256)->where('id', '<>', $import->id)
            ->whereIn('state', [ConnectImport::TAKING, ConnectImport::TAKEN, ConnectImport::UNDOING])->when($dataset !== null, static fn ($query) => $query->where('dataset', $dataset))->first();
        $before === null || array_unshift($findings, self::finding('brought_before', ['day' => $before->taken_at?->toDateString()]));

        return [
            'dataset' => $dataset, 'kind' => $kind, 'connect_mapping_id' => $mapping?->id, 'found' => [...$about, 'findings' => $findings, 'since' => $this->stands->markOf($import->connectSource, $import)], 'state' => ConnectImport::LOOKED, 'state_why' => null,
            'looked_digest' => array_any($findings, static fn (array $one): bool => $one['level'] === self::STOPS) ? null : hash('sha256', (string) json_encode([$import->connect_source_id, $import->file_sha256, $import->letters, $mapping?->body, $import->told], JSON_THROW_ON_ERROR)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $findings
     * @return list<string> what somebody has to confirm
     */
    public static function asked(array $findings): array
    {
        return array_values(array_unique(array_column(array_filter($findings, static fn (array $one): bool => $one['level'] === self::ASKS), 'code')));
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array{code: string, level: string, with: array<string, mixed>}
     */
    private static function finding(string $code, array $with = []): array
    {
        return ['code' => $code, 'level' => self::FINDINGS[$code], 'with' => $with];
    }
}
