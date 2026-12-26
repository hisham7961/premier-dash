#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * What the pages of the strategic center cost to open: every address a page asks for, as a browser asks it.
 *
 *   php tools/bench/strategy-pages.php --database=premier_bench
 *   php tools/bench/strategy-pages.php --database=premier_bench --runs=5 --page=rival,portfolio --json=center.json
 *   php tools/bench/strategy-pages.php --database=premier_bench --show=rival-changes      # what is asked again and what takes long
 *
 * Which addresses belong to which page stands in `strategy-pages.json`, which `asked-by-pages.mjs` takes from the client
 * itself. A number in an address is that of the record with most behind it, in the company with most in its center.
 * Each address is asked with nothing kept, which is the first reader after a change, and then again `--runs` times,
 * which are the next ones; of both the middle is told. Beside the time: how long the processors worked, how many
 * statements ran, how often the one asked most was asked, how much memory it took and how large the answer is.
 *
 * A page is ready when its slowest answer is there, so that is what is held against its budget. The budgets are those of
 * `legal-cases.php`: 700 ms a list, 1000 ms one record with everything about it, 2000 ms what asks every register at once.
 *
 * It ends with 1 where an address breaks or answers with nothing it should have. A budget passed over is named, not hidden.
 */
use App\Domain\Strategy\Markets\PartnerDesk;
use Illuminate\Support\Facades\DB;

require __DIR__.'/pages-asked.php';

$asked = new PagesAsked(['database' => 'premier_bench', 'runs' => 3, 'page' => '', 'json' => '', 'user' => 0, 'show' => ''], ['strategy']);
$options = $asked->options;

/** What the shell asks counts what waits in every company of the reader. */
const EVERY = 'strategy.(what opening the platform asks)';
/** What asks every register at once, and what shows one record. Everything else is a list. */
const WIDE = ['tower', 'portfolio', 'portfolioCompare', 'portfolioCapital', 'health', 'briefing', 'office', 'workspace', 'comingUp'];
const ONE = ['site', 'readPage', 'run', 'portfolioRecord', 'request', 'brand', 'find', 'watchlist', 'watched', 'presenceSite', 'rival', 'entry', 'market', 'partner', 'opportunity', 'paper', 'guardian', 'incident', 'plan', 'analysis',
    'capitalOption', 'boardSession', 'decision', 'brief', 'officer', 'brandScore', 'coverage', 'knowledge', 'onboarding', 'settings'];

$pages = $asked->pages(__DIR__.'/strategy-pages.json');

// ── The records under test ───────────────────────────────────────────────────────────────────

$one = static fn (string $sql, array $with = []): int|string|null => ($row = DB::selectOne($sql, $with)) === null ? null : $row->id;
$entity = $one('select legal_entity_id as id from strategy_opportunities group by 1 order by count(*) desc, 1 limit 1');

if ($entity === null) {
    fwrite(STDERR, "{$options['database']} holds nothing of the center: load tools/bench/strategy-records.php first.\n");
    exit(2);
}

$on = array_column(DB::select('select legal_entity_id as id from strategy_companies where is_on order by 1'), 'id');
/** Of this company the record the most others hang from, or the last one. */
$most = static fn (string $table, string $child, string $column): int|string|null => $one("select r.id from {$table} r where r.legal_entity_id = ? order by (select count(*) from {$child} c where c.{$column} = r.id) desc, r.id limit 1", [$entity]);
$last = static fn (string $table, string $and = 'true'): int|string|null => $one("select id from {$table} where legal_entity_id = ? and {$and} order by id desc limit 1", [$entity]);
$records = [
    'entity' => $entity,
    // One that is a competitor and a partner, because both pages show it. The research beside it adds changes to others.
    'party' => $one("select strategy_party_id as id from strategy_rival_changes c where legal_entity_id = ? group by 1 order by exists (select 1 from strategy_party_roles r where r.strategy_party_id = c.strategy_party_id
        and r.role in ('".implode("', '", PartnerDesk::ROLES)."')) desc, count(*) desc, 1 limit 1", [$entity]),
    'opportunity' => $most('strategy_opportunities', 'strategy_opportunity_signs', 'opportunity_id'), 'paper' => $most('strategy_papers', 'strategy_paper_versions', 'strategy_paper_id'),
    'plan' => $most('strategy_plans', 'strategy_plan_readings', 'strategy_plan_id'), 'decision' => $most('strategy_decisions', 'strategy_decision_steps', 'decision_id'),
    'session' => $most('strategy_board_sessions', 'strategy_board_voices', 'session_id'), 'incident' => $most('strategy_incidents', 'strategy_incident_steps', 'incident_id'),
    'brief' => $last('strategy_briefs', "kind = 'weekly'"), 'run' => $most('strategy_research_runs', 'strategy_research_steps', 'strategy_research_run_id'), 'analysis' => $most('strategy_analyses', 'strategy_analysis_items', 'strategy_analysis_id'),
    'brand' => $last('strategy_brands'), 'find' => $last('strategy_finds'), 'watchlist' => $most('strategy_watchlists', 'strategy_watch_items', 'strategy_watchlist_id'), 'item' => $last('strategy_watch_items'),
    'place' => $most('strategy_presence_places', 'strategy_site_checks', 'strategy_presence_place_id'), 'option' => $last('strategy_capital_options'), 'market' => $last('strategy_markets'), 'entry' => $last('strategy_market_entries'),
    'guardian' => $one('select guardian as id from strategy_guardians where legal_entity_id = ? order by (select count(*) from strategy_guard_runs r where r.guardian_id = strategy_guardians.id) desc limit 1', [$entity]),
    'host' => $one('select research_host_id as id from research_pages group by 1 order by count(*) desc, 1 limit 1'), 'page' => $one('select research_page_id as id from research_page_versions group by 1 order by count(*) desc, 1 limit 1'),
    'record' => $one('select min(id) as id from strategy_group_views'), 'approval' => $one("select max(id) as id from approvals where legal_entity_id = ? and operation like 'strategy.%'", [$entity]),
    'meeting' => $last('strategy_meetings'), 'gap' => $last('strategy_market_gaps'), 'advice' => $last('strategy_presence_advice'), 'offer' => $last('strategy_offers'), 'asset' => $last('strategy_assets'),
];

/** The address with this database's records in it, or the name of what there is none of. */
$filled = static function (string $address) use ($records, $entity, $on): array {
    $missing = null;
    [$where, $question] = [...explode('?', $address, 2), ''];
    $where = (string) preg_replace_callback('/\{(\w+)\??\}/', static function (array $m) use ($records, &$missing): string {
        $missing = isset($records[$m[1]]) ? $missing : $m[1];

        return (string) ($records[$m[1]] ?? 0);
    }, $where);
    // Another company of the group, or several, are those of this database.
    $question = (string) preg_replace(['/\b(entities(?:\[\])?=)[\d,]+/', '/\b(entity=)\d+/', '/\b(place=)\d+/'], ['${1}'.implode(',', $on), '${1}'.$entity, '${1}'.$records['place']], $question);

    return [$where.($question === '' ? '' : '?'.$question), $missing];
};

// ── Asked ────────────────────────────────────────────────────────────────────────────────────

$addresses = array_values(array_unique(array_merge(...array_values($pages))));
// The classes of the application are read once, and by no reader.
$asked->ask($filled($addresses[0])[0]);

foreach ($addresses as $address) {
    if ($options['show'] !== '' && ! str_contains($address, $options['show'])) {
        continue;
    }

    [$where, $missing] = $filled($address);

    if ($missing !== null) {
        $asked->without[$address] = $missing;

        continue;
    }

    $asked->measure($address, $where);
}

// ── Page by page ─────────────────────────────────────────────────────────────────────────────

$short = static fn (string $address): string => str_replace(['/api/v1/strategy/companies/{entity}/', '/api/v1/strategy/', '/api/v1/'], ['', '', '/'], $address);
// What the application asks once, when it is opened, is a row of its own.
$times = array_count_values(array_merge(...array_values(json_decode((string) file_get_contents(__DIR__.'/strategy-pages.json'), true))));
$shell = array_keys(array_filter($times, static fn (int $of): bool => $of > 60));
$pages = [EVERY => $shell, ...array_map(static fn (array $asks): array => array_values(array_diff($asks, $shell)), $pages)];
$budget = static fn (string $page): int => match (true) {
    in_array(substr($page, 9), WIDE, true) => 2000, $page === EVERY || in_array(substr($page, 9), ONE, true) => 1000, default => 700,
};
$asked->keep($asked->table($pages, $budget, $short));

exit($asked->broken === [] ? 0 : 1);
