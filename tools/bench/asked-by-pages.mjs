/*
 * What each page of a center asks for when it opens, written down for `strategy-pages.php` and `workforce-pages.php`.
 *
 *   DB_DATABASE=pd_demo SHOT_TOKENS=tokens.json PLAYWRIGHT_PATH=… node tools/bench/asked-by-pages.mjs [PORT] [a part of the name of a page]
 *   CENTER=workforce … the same for the AI Workforce Center: in the office of a company, and once more in that of a group
 *
 * It opens every page of the center in a browser, over the demonstration world of `tools/screens/demo/legal.php` and with
 * the built client, and writes `strategy-pages.json` (or `workforce-pages.json`): for each page the addresses it asked of the server, each as the
 * route it is, with a name where a number stood, and with the question behind it. Done again when a page asks for
 * something else; the measurement itself needs no browser.
 */
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { theRouter, BACKEND } from '../screens/tour/pages.mjs';
import { served } from '../screens/tour/server.mjs';

const center = process.env.CENTER === 'workforce' ? 'workforce' : 'strategy';
const port = process.argv[2] ?? '8499';
const base = `http://127.0.0.1:${port}`;
const tokens = JSON.parse(readFileSync(process.env.SHOT_TOKENS, 'utf8'));
const php = (code) => JSON.parse(execFileSync('php', ['-r', `require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); ${code}`], { cwd: BACKEND, encoding: 'utf8' }));

/** The same of the office with most in it, by the word the address of a page has for it. */
const ofAnOffice = (kind) => php(`
    $office = (int) DB::table('workforce_offices')->where('kind', '${kind}')->orderByDesc('last_seq')->value('id');
    $of = fn (string $table, string $and = 'true') => DB::table('workforce_'.$table)->where('office_id', $office)->whereRaw($and)->min('id');
    echo json_encode(['office' => $office, 'deployment' => $of('deployments', "state = 'active'"), 'version' => $of('deployment_versions', "state = 'approved'"), 'template' => $of('templates'), 'trial' => $of('trials'), 'material' => $of('materials'),
        'review' => $of('reviews'), 'person' => $of('people'), 'order' => $of('orders', "stage = 'completed'"), 'result' => $of('deliverables'), 'schedule' => $of('schedules'), 'meeting' => $of('meetings'), 'message' => $of('messages'), 'lesson' => $of('lessons'),
        'knowledge' => $of('knowledge'), 'project' => $of('projects'), 'approval' => DB::table('approvals')->where('operation', 'like', 'workforce.%')->where(fn ($q) => $q->where('workforce_office_id', $office)->orWhereIn('legal_entity_id', DB::table('workforce_offices')->where('id', $office)->select('legal_entity_id')))->min('id'),
        'skill' => 'profitability', 'count' => 'work.in_review']);`);
/** One record of the company that has one of everything, for each page that shows one. */
const records = center === 'workforce' ? ofAnOffice('company') : php(`
    $entity = (int) DB::table('strategy_opportunities')->selectRaw('legal_entity_id, count(*)')->groupBy('legal_entity_id')->orderByDesc('count')->value('legal_entity_id');
    $of = fn (string $table) => DB::table($table)->when(Schema::hasColumn($table, 'legal_entity_id'), fn ($q) => $q->where('legal_entity_id', $entity))->min('id');
    echo json_encode(['entity' => $entity, 'session' => $of('strategy_board_sessions'), 'decision' => $of('strategy_decisions'), 'opportunity' => $of('strategy_opportunities'), 'paper' => $of('strategy_papers'),
        'host' => $of('research_hosts'), 'page' => $of('research_pages'), 'option' => $of('strategy_capital_options'), 'record' => $of('strategy_group_views'), 'guardian' => DB::table('strategy_guardians')->where('legal_entity_id', $entity)->value('guardian'),
        'incident' => $of('strategy_incidents'), 'brand' => $of('strategy_brands'), 'run' => $of('strategy_research_runs'), 'find' => $of('strategy_finds'), 'watchlist' => $of('strategy_watchlists'), 'item' => $of('strategy_watch_items'),
        'market' => $of('strategy_markets'), 'entry' => $of('strategy_market_entries'), 'brief' => $of('strategy_briefs'), 'plan' => $of('strategy_plans'), 'analysis' => $of('strategy_analyses'), 'site' => $of('strategy_presence_places'), 'party' => DB::table('strategy_rivals')->where('legal_entity_id', $entity)->min('strategy_party_id'),
        'request' => DB::table('approvals')->where('legal_entity_id', $entity)->where('operation', 'like', 'strategy.%')->min('id'), 'others' => DB::table('strategy_companies')->where('is_on', true)->orderBy('legal_entity_id')->pluck('legal_entity_id')]);`);
const routes = php(`echo json_encode(array_values(array_map(fn ($r) => $r->uri(), array_filter(Route::getRoutes()->getRoutes(), fn ($r) => in_array('GET', $r->methods()) && str_starts_with($r->uri(), 'api/v1/')))));`)
    .sort((a, b) => (a.match(/\{/g)?.length ?? 0) - (b.match(/\{/g)?.length ?? 0))
    .map((uri) => ({ uri, fits: new RegExp(`^/${uri.replace(/\{[^}]+\}/g, '[^/]+')}$`) }));

const router = await theRouter();
const pages = [...router.pages].filter(({ name, path }) => name?.startsWith(center) && path?.startsWith(`/${center}`) && !/coming/i.test(name) && name.includes(process.argv[3] ?? ''));
const stopServer = await served({ flags: { serve: port }, base, workers: 4 });
const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT_PATH ?? 'playwright');
const browser = await chromium.launch();
const file = join(import.meta.dirname, `${center}-pages.json`);
const told = process.argv[3] && existsSync(file) ? JSON.parse(readFileSync(file, 'utf8')) : {};

/** An office of a group has pages and questions of its own: they are written beside those of the company. */
const rounds = center === 'workforce' ? [['', records], [' (group)', ofAnOffice('group')]] : [['', records]];

for (const [mark, { ...of }] of rounds) for (const { name, path } of pages) {
    const address = path.replace(/:(\w+)(\([^/]*\))?/g, (_, key) => of[key] ?? of[Object.keys(of).find((one) => key.toLowerCase().includes(one))] ?? `no-${key}`)
        + (center === 'workforce' ? `?office=${of.office}` : name.startsWith('strategy.portfolio') ? `?entities=${records.others.join(',')}` : `?entity=${records.entity}`);
    const window = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    await window.addInitScript((token) => { sessionStorage.setItem('premier.token', token); localStorage.setItem('premier.locale', 'en'); }, tokens.owner);
    const page = await window.newPage();
    const asked = new Set();
    const failed = [];
    page.on('request', (request) => { if (request.method() === 'GET' && request.url().includes('/api/v1/')) asked.add(request.url().slice(base.length)); });
    page.on('response', (answer) => { if (answer.url().includes('/api/v1/') && answer.status() >= 400) failed.push(`${answer.status()} ${answer.url().slice(base.length)}`); });
    await page.goto(base + address, { waitUntil: 'networkidle', timeout: 60000 }).catch((why) => failed.push(String(why).slice(0, 90)));
    told[name + mark] = [...asked].map((one) => {
        const [where, question] = one.split('?');
        const route = routes.find(({ fits }) => fits.test(where));

        // What the window knew of the office when it asked is of that moment: whoever asks again puts in its own.
        const asks = question && decodeURIComponent(question).replace(/\bafter=\d+&known=\w+/, 'after={after}&known={known}');

        return (route ? `/${route.uri}` : where) + (asks ? `?${asks}` : '');
    }).filter((one, at, all) => all.indexOf(one) === at).sort();
    console.log(`${name}${mark}\t${told[name + mark].length}${failed.length ? `\t${failed.join(' | ').slice(0, 200)}` : ''}`);
    await window.close();
}

await browser.close();
stopServer();
writeFileSync(file, `${JSON.stringify(told, null, 1)}\n`);
