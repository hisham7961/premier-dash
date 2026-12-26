<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things\Views;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Things\Saying;
use App\Domain\Enterprise\Things\Sides;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\ConnectSource;
use App\Models\FabricEntity;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What the four views round one thing have in common: finding it, who says what of it beside each other, how it is known
 * to be one, what contradicts and what is missing. Nothing is added up over two sources, and nothing of Odoo stands here
 * that has a page there: the page is led to.
 */
trait OfOneThing
{
    /** Longer without an answer, and what a source says is of another day. */
    private const FRESH_HOURS = 26;

    /** One that became part of another is that one. */
    private static function thing(Ask $ask, string $filter): ?FabricEntity
    {
        $id = $ask->only($filter);
        $thing = $id === null ? null : FabricEntity::query()->whereIn('legal_entity_id', $ask->companies)->find((int) $id);

        return $thing?->joined_into_id === null ? $thing : FabricEntity::query()->whereIn('legal_entity_id', $ask->companies)->find($thing->joined_into_id);
    }

    /** @return list<stdClass> what hangs on it, with the name of each origin and how its account does */
    private static function links(FabricEntity $thing): array
    {
        return DB::select(<<<'SQL'
            select l.*, s.name as source_name, s.kind as source_kind, a.answered_at, a.state as account_state, a.failing_since, u.name as decided_name
            from fabric_entity_links l left join connect_sources s on s.id = l.connect_source_id left join connect_accounts a on a.id = s.connect_account_id left join users u on u.id = l.decided_by
            where l.fabric_entity_id = ? and l.legal_entity_id = ? and l.state = 'linked' and l.valid_to is null order by l.connect_source_id is null, l.id
            SQL, [$thing->id, $thing->legal_entity_id]);
    }

    /**
     * Those of a kind, to choose one of.
     *
     * @param  string  $view  the key of the view a row opens
     */
    private static function choose(Ask $ask, string $kind, string $filter, string $view): Table
    {
        $company = $ask->companies[0];
        $search = $ask->only(Filter::SEARCH);
        $found = FabricEntity::query()->where('legal_entity_id', $company)->where('kind', $kind)->where('state', FabricEntity::STANDS)
            ->when($search !== null, static fn ($some) => $some->where(static fn ($any) => $any->where('name', 'ilike', '%'.addcslashes((string) $search, '%_\\').'%')
                ->when(ctype_digit((string) $search) && strlen((string) $search) < 18, static fn ($or) => $or->orWhere('id', (int) $search))
                ->when($kind === 'product', static fn ($or) => $or->orWhereIn('id', DB::table('fabric_entity_links')->select('fabric_entity_id')->where('legal_entity_id', $company)->where('kind', $kind)
                    ->whereIn('key', ['s:'.mb_strtolower((string) $search), 'p:'.$search, 'v:'.$search, 'b:'.$search])->where('state', 'linked')->whereNull('valid_to')))));
        $all = $found->count();
        $rows = $found->withCount('links')->when($ask->sort !== null && ltrim($ask->sort, '-') === 'name', static fn ($some) => $some->orderBy('name', str_starts_with((string) $ask->sort, '-') ? 'desc' : 'asc'))
            ->orderByDesc('id')->forPage($ask->page, $ask->size)->get();

        return new Table('things', self::say('choose.'.$kind), [
            new Column('name', self::say('columns.'.$kind), Column::WORDS, true, 'name'), new Column('origins', self::say('columns.origins'), Column::FIGURE),
        ], $rows->map(static fn (FabricEntity $one): array => [
            'key' => 'thing-'.$one->id, 'tone' => null, 'link' => self::address($view, $filter, (int) $one->id, $company),
            'cells' => ['name' => self::nameOf($one), 'origins' => Metric::ok((int) $one->getAttribute('links_count'))],
        ])->values()->all(), $ask->page, max(1, (int) ceil($all / $ask->size)), $all, says: $search === null ? self::say('choose.how') : null);
    }

    private static function address(string $view, string $filter, int|string $id, int $company): string
    {
        return '/enterprise/'.strstr($view, '.', true)."?view={$view}&{$filter}={$id}&entity={$company}";
    }

    private static function nameOf(FabricEntity $thing): Said|string
    {
        return $thing->name ?? self::say('number.'.$thing->kind, ['number' => (string) $thing->id]);
    }

    /**
     * Who says what, one line for each origin. What stands in Odoo is led to and is told only to whoever may open it there.
     *
     * @param  list<stdClass>  $links
     * @param  array<int, array<string, mixed>>  $said  of `Saying`
     * @param  array<string, string>  $columns  the fields that are shown and the kind of their column
     */
    private static function beside(Ask $ask, string $kind, array $links, array $said, array $columns): Table
    {
        $shown = array_filter($columns, static fn (string $type, string $field): bool => array_any($said, static fn (array $one): bool => isset($one['values'][$field])), ARRAY_FILTER_USE_BOTH);

        return new Table('says', self::say('blocks.says'), [
            new Column('origin', self::say('columns.origin'), Column::WORDS, true), new Column('calls', self::say('columns.calls')),
            ...array_map(static fn (string $field): Column => new Column($field, self::say('fields.'.$field), $columns[$field]), array_keys($shown)),
            new Column('there', self::say('columns.there'), Column::STATE), new Column('seen', self::say('columns.seen'), Column::MOMENT),
        ], array_map(static function (stdClass $link) use ($ask, $kind, $said, $shown): array {
            $mayRead = Sides::mayRead($ask->reader, $kind, $link->origin);
            $its = $said[(int) $link->id];

            return [
                'key' => 'link-'.$link->id, 'link' => $mayRead ? $its['link'] : null, 'tone' => null, 'cells' => array_filter([
                    'origin' => self::originOf($link), 'calls' => $mayRead ? Saying::calls($kind, $link) : self::say('not_shown'),
                    ...$mayRead ? array_map(static fn (array $one): mixed => $one['value'], array_intersect_key($its['values'], $shown)) : [],
                    'there' => $mayRead ? Column::state(self::say($its['is_there'] ? 'there.yes' : 'there.no'), $its['is_there'] ? null : Block::WATCH) : null, 'seen' => $mayRead ? self::moment($its['seen_at']) : null,
                ], static fn (mixed $one): bool => $one !== null),
            ];
        }, $links), all: count($links), says: self::say('blocks.says_how'));
    }

    /**
     * How it is known that they are one: the rule or the person, how sure, and since when.
     *
     * @param  list<stdClass>  $links
     */
    private static function linked(Ask $ask, array $links): Table
    {
        return new Table('linked', self::say('blocks.linked'), [
            new Column('origin', self::say('columns.origin'), Column::WORDS, true), new Column('rule', self::say('columns.rule')), new Column('sure', self::say('columns.sure'), Column::STATE),
            new Column('who', self::say('columns.who')), new Column('since', self::say('columns.since'), Column::MOMENT),
        ], array_map(static fn (stdClass $link): array => [
            'key' => 'known-'.$link->id, 'link' => null, 'tone' => null, 'cells' => array_filter([
                'origin' => self::originOf($link), 'rule' => self::say('rules.'.$link->rule),
                'sure' => Column::state(self::say('sureness.'.$link->sureness), match ($link->sureness) {
                    'certain' => Block::GOOD, 'likely' => Block::WATCH, default => Block::UNKNOWN,
                }), 'who' => $link->decided_by === null ? self::say('by_rule') : (string) $link->decided_name, 'since' => self::moment($link->valid_from),
            ]),
        ], $links), all: count($links));
    }

    /**
     * Where two origins say two things of one field. Shown to whoever may read both.
     *
     * @param  list<stdClass>  $links
     * @param  array<int, array<string, mixed>>  $said
     * @param  list<string>  $fields
     */
    private static function differs(Ask $ask, string $kind, array $links, array $said, array $fields): Sentences
    {
        $links = array_values(array_filter($links, static fn (stdClass $one): bool => Sides::mayRead($ask->reader, $kind, $one->origin)));
        $sentences = [];

        foreach ($fields as $field) {
            $first = null;

            foreach ($links as $link) {
                $value = self::inWords($said[(int) $link->id]['values'][$field]['value'] ?? null);

                if ($value === null) {
                    continue;
                }

                $first ??= [$link, $value];
                // Two currencies are no contradiction, and neither is the same text written in capitals.
                $isOther = mb_strtolower($first[1]['en']) !== mb_strtolower($value['en']) && ($field !== 'price' && $field !== 'total' || substr($first[1]['en'], -3) === substr($value['en'], -3));

                if ($isOther) {
                    $sentences[] = ['said' => self::say('differs.'.$field, ['one' => self::inWords(self::originOf($first[0])), 'a' => $first[1], 'other' => self::inWords(self::originOf($link)), 'b' => $value]), 'tone' => Block::WATCH, 'link' => null];
                }
            }
        }

        return new Sentences('differs', self::say('blocks.differs'), array_slice($sentences, 0, 12));
    }

    /**
     * What is not known of it, each in a sentence.
     *
     * @param  list<stdClass>  $links
     * @return list<Said>
     */
    private static function missing(string $kind, FabricEntity $thing, array $links): array
    {
        $hasBooks = CompanyAuthority::companiesBehind((int) $thing->legal_entity_id) !== [];

        return array_values(array_filter([
            $hasBooks && $kind !== 'campaign' && $kind !== 'project' && ! array_any($links, static fn (stdClass $one): bool => $one->connect_source_id === null) ? self::say('missing.not_in_odoo') : null,
            array_any($links, static fn (stdClass $one): bool => $one->connect_source_id !== null) ? null : self::say('missing.no_source'),
        ]));
    }

    /** @return Leads the review, for whoever may decide */
    private static function ways(Ask $ask, FabricEntity $thing): Leads
    {
        $open = DB::table('fabric_entity_links')->where('fabric_entity_id', $thing->id)->where('state', 'proposed')->whereNull('valid_to')->count();

        return new Leads('ways', self::say('blocks.ways'), $ask->has(P::ENTERPRISE_MATCH) ? [[
            'key' => 'thing', 'title' => self::say('ways.thing'), 'says' => $open === 0 ? null : self::say('ways.open', ['count' => $open]), 'link' => "/enterprise/things/{$thing->id}?entity={$thing->legal_entity_id}",
        ]] : []);
    }

    /**
     * How well its sources carry the page. Where nothing is chosen, all of the company's that tell of such things.
     *
     * @param  list<stdClass>|null  $links
     * @param  list<string>  $kinds  of `ConnectSource`
     * @return list<Covered>
     */
    private static function coverage(Ask $ask, string $dataset, ?array $links, array $kinds): array
    {
        $company = $ask->companies[0];
        $sources = $links === null
            ? DB::table('connect_sources as s')->join('connect_accounts as a', 'a.id', '=', 's.connect_account_id')->where('s.legal_entity_id', $company)->where('s.state', ConnectSource::GIVEN)->whereIn('s.kind', $kinds)
                ->orderBy('s.name')->orderBy('s.id')->get(['s.id as connect_source_id', 's.name as source_name', 'a.answered_at', 'a.state as account_state', 'a.failing_since'])->all()
            : array_values(array_column(array_filter($links, static fn (stdClass $one): bool => $one->connect_source_id !== null), null, 'connect_source_id'));

        if ($sources === []) {
            return [new Covered($company, $dataset, null, self::say('coverage.none'), Covered::UNAVAILABLE, why: self::say('coverage.nothing_connected'))];
        }

        return array_map(static function (stdClass $one) use ($company, $dataset): Covered {
            $at = $one->answered_at === null ? null : CarbonImmutable::parse($one->answered_at);
            $why = match (true) {
                $at === null => 'never', $one->account_state !== 'active' || $one->failing_since !== null => 'stands_still', $at->lessThan(now()->subHours(self::FRESH_HOURS)) => 'old', default => null,
            };

            return new Covered($company, $dataset, (int) $one->connect_source_id, Said::of('enterprise_links.as_told', ['what' => (string) $one->source_name]), $why === null ? Covered::COMPLETE : Covered::STALE, seenAt: $at, why: $why === null ? null : self::say('coverage.'.$why));
        }, $sources);
    }

    private static function originOf(stdClass $link): Said|string
    {
        return $link->connect_source_id !== null ? (string) $link->source_name
            : self::say('odoo', ['account' => (string) OdooConnection::query()->whereKey((int) substr($link->origin, 5))->value('name')]);
    }

    /** @return ?array{en: string, ar: string} a value as it can stand in a sentence */
    private static function inWords(mixed $value): ?array
    {
        return match (true) {
            $value instanceof Metric => $value->money() === null ? null : ['en' => $value->decimal().' '.$value->money()->currency, 'ar' => $value->decimal().' '.$value->money()->currency],
            $value instanceof Said => ['en' => $value->in('en'), 'ar' => $value->in('ar')],
            is_scalar($value) => ['en' => (string) $value, 'ar' => (string) $value],
            default => null,
        };
    }

    private static function money(mixed $amount, ?string $currency): Metric
    {
        return $amount === null || $currency === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok(Money::fromDatabase($amount, trim($currency)));
    }

    private static function moment(?string $at): ?string
    {
        return $at === null ? null : CarbonImmutable::parse($at, 'UTC')->toIso8601String();
    }

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_links.'.$what, $with);
    }
}
