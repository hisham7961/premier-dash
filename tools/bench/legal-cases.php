<?php

declare(strict_types=1);

/**
 * What `api.php` asks of the legal centre, and how long each may take.
 *
 * The times are this platform's own, set before anything was measured and by what a person is doing:
 *
 *    500 ms   somebody typed a word and waits for what is found
 *    700 ms   a list somebody pages through
 *   1000 ms   one record with everything about it, or one question over all companies
 *   1500 ms   figures worked out from the books for a year
 *   2000 ms   the control tower and the morning summary, which ask every register at once
 *   5000 ms   a file somebody waits for at the button
 *  10000 ms   a whole package of evidence
 *
 * A case over its time is reported by name and stays in the table. Moving a time so that a case fits
 * under it is changing the question.
 *
 * Every case asks for all companies of both Odoo accounts, or names one company of each: a figure is
 * never added up across accounts, so what is out of the books is asked of one at a time.
 *
 * The return is a closure over the periods `api.php` read from the data. It gives back the cases, and
 * those there are no records for, each with the reason: a case that has nothing to show is a hole in
 * the table and ends the run with an error, not a fast answer.
 */

use Illuminate\Support\Facades\DB;

return static function (array $period): array {
    $one = static fn (string $sql, array $with = []): ?int => ($row = DB::selectOne($sql, $with)) === null ? null : (int) $row->id;
    [$from, $to] = $period['year'];
    $all = 'companies=all&entities=all';

    // Of each Odoo account the company whose legal centre holds most.
    $held = array_map(static fn (object $row): int => (int) $row->id, DB::select(<<<'SQL'
        select distinct on (c.odoo_connection_id) l.legal_entity_id as id
        from legal_entity_companies l
        join companies c on c.id = l.company_id
        where l.link_state = 'verified'
        order by c.odoo_connection_id, (select count(*) from legal_obligations o where o.legal_entity_id = l.legal_entity_id) desc, l.legal_entity_id
        SQL));

    if ($held === []) {
        return ['cases' => [], 'missing' => ['legal centre' => 'no company has a legal centre here: load it with tools/bench/legal-records.php, or leave it out with --part=business']];
    }

    [$first, $second] = [$held[0], $held[1] ?? null];
    $entities = (int) DB::table('legal_entities')->count();
    $running = (int) DB::table('legal_entities')->where('kind', '<>', 'planned')->count();
    $duties = (int) DB::table('legal_obligations')->count();
    $page = max(1, intdiv($duties, 50));

    $cases = [
        // Every company at once, over both accounts.
        'legal: control tower' => ['GET', "/api/v1/legal/control-tower?{$all}", 2000, ['at' => ['data.companies', min($running, 20)]]],
        'legal: morning summary' => ['GET', "/api/v1/legal/control-tower/brief?{$all}", 2000, ['at' => ['data', 1]]],
        'legal: standing of every company' => ['GET', "/api/v1/legal/status?{$all}", 1000, ['at' => ['data.entities', $entities]]],
        'legal: duties' => ['GET', "/api/v1/legal/obligations?{$all}&per_page=50", 700, ['rows' => 50]],
        "legal: duties (page {$page})" => ['GET', "/api/v1/legal/obligations?{$all}&per_page=50&page={$page}", 700, ['rows' => 50]],
        'legal: which duties apply' => ['GET', "/api/v1/legal/obligations/matrix?{$all}", 1000, ['rows' => 10]],
        'legal: calendar' => ['GET', "/api/v1/legal/calendar?{$all}", 1000, ['at' => ['data.entries', 100]]],
        'legal: what waits for a decision' => ['GET', "/api/v1/legal/inbox?{$all}", 1000, ['rows' => 10]],
        'legal: tasks' => ['GET', "/api/v1/legal/tasks?{$all}", 700, ['rows' => 25]],
        'legal: letters' => ['GET', "/api/v1/legal/correspondence?{$all}", 700, ['rows' => 25]],
        'legal: returns' => ['GET', "/api/v1/legal/filings?{$all}", 700, ['rows' => 5]],
        'legal: companies side by side' => ['GET', "/api/v1/legal/group-comparison?{$all}&from={$from}&to={$to}", 1500, ['rows' => 4]],

        // What is sold, and what each market asks for it.
        'legal: products and their markets' => ['GET', "/api/v1/legal/products?{$all}", 700, ['rows' => 25]],
        'legal: products with a file' => ['GET', "/api/v1/legal/products?{$all}&on_file=1", 700, ['rows' => 10]],
        'legal: products to see to first' => ['GET', "/api/v1/legal/product-priorities?{$all}", 1500, ['at' => ['data', 1]]],

        // What was kept, found again.
        'legal: search' => ['GET', "/api/v1/legal/search?{$all}&q=licence", 500, ['at' => ['data.groups', 2]]],
        'legal: papers' => ['GET', "/api/v1/legal/documents?{$all}", 700, ['rows' => 25]],
        'legal: papers with a word' => ['GET', "/api/v1/legal/documents?{$all}&q=licence", 700, ['rows' => 10]],
        'legal: law, rules and papers on a question' => ['GET', "/api/v1/legal/entities/{$first}/legal-knowledge?companies=all&q=licence", 500, ['at' => ['data.documents', 5]]],
        'legal: evidence across companies' => ['GET', '/api/v1/legal/compliance-reports/evidence?companies=all&per_page=200&entities='.implode(',', $held), 1500, ['at' => ['data.rows', 10]]],
    ];

    // Out of the books of one company in each account.
    foreach (array_filter(['first account' => $first, 'second account' => $second]) as $account => $entity) {
        $of = "/api/v1/legal/entities/{$entity}";
        $cases += [
            "legal: tax for a year ({$account})" => ['GET', "{$of}/tax-position?companies=all&from={$from}&to={$to}", 1500, ['at' => ['data.classification.shapes', 1]]],
            "legal: tax and books side by side ({$account})" => ['GET', "{$of}/tax-reconciliation?companies=all&from={$from}&to={$to}", 1500, ['at' => ['data.books', 1]]],
            "legal: trade by country ({$account})" => ['GET', "{$of}/dealings?companies=all&from={$from}&to={$to}", 1500, ['at' => ['data.countries', 1]]],
            "legal: what the audit of the books found ({$account})" => ['GET', "{$of}/books-audit/findings?companies=all", 700, ['rows' => 25]],
            "legal: a company from every side ({$account})" => ['GET', "{$of}/twin?companies=all", 1000, ['at' => ['data.sections', 5]]],
            "legal: a company through time ({$account})" => ['GET', "{$of}/timeline?companies=all", 700, ['at' => ['data.events', 1]]],
        ];
    }

    $missing = $second === null ? ['legal: a second Odoo account' => 'the companies here belong to one account: run tools/bench/second-connection.php before the legal records'] : [];

    $proved = $one('select o.id from legal_obligations o where o.legal_entity_id = ? order by (select count(*) from legal_obligation_evidence e where e.legal_obligation_id = o.id) desc, o.id limit 1', [$first]);
    $paper = $one('select id from legal_documents where legal_entity_id = ? and superseded_by_id is null order by version desc, id limit 1', [$first]);
    // The oldest that a rule gave and whose facts were sealed beside it: that one was not copied.
    $judged = DB::selectOne('select id, legal_obligation_id as of from legal_obligation_evaluations where legal_entity_id = ? and rule_version_id is not null and inputs_sealed is not null order by id limit 1', [$first]);

    foreach ([
        'legal: one duty and its evidence' => $proved === null ? null : ['GET', "/api/v1/legal/obligations/{$proved}?companies=all", 1000, ['at' => ['data', 5]]],
        'legal: one paper and its history' => $paper === null ? null : ['GET', "/api/v1/legal/entities/{$first}/documents/{$paper}?companies=all", 1000, ['at' => ['data', 5]]],
        'legal: an old answer worked out again' => $judged === null ? null : ['GET', "/api/v1/legal/obligations/{$judged->of}/evaluations/{$judged->id}/replay?companies=all", 1000, ['at' => ['data', 1]]],
    ] as $label => $case) {
        if ($case === null) {
            $missing[$label] = 'no such record';
        } else {
            $cases[$label] = $case;
        }
    }

    // Files. What a request writes is taken back after it, so that the next one finds the same database.
    foreach (['csv', 'xlsx'] as $format) {
        $cases["legal: registers as a file ({$format})"] = ['POST', '/api/v1/legal/compliance-reports/exports', 5000, ['at' => ['meta.rows', 100]], ['companies' => 'all', 'entities' => $held, 'dataset' => 'registers', 'format' => $format]];
    }

    $cases['legal: package of evidence'] = ['POST', "/api/v1/legal/entities/{$first}/compliance-reports/evidence-package", 10000, ['at' => ['data.row_count', 1000]], ['companies' => 'all']];

    return ['cases' => $cases, 'missing' => $missing];
};
