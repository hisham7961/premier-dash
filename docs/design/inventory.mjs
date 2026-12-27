/*
 * Every web page and every phone screen, out of the router and the source.
 *
 *   node docs/design/inventory.mjs            writes docs/design/INVENTORY.md
 *   node docs/design/inventory.mjs --counts   prints how much there is of everything, and writes nothing
 *   node docs/design/inventory.mjs --json     prints the pages for another tool
 *
 * Nothing about a page is typed here but two things a program cannot know: which type of page a name stands for
 * (TEMPLATES), and which pages are done (DONE in `progress.json`, by the name of the route or the
 * class of the screen). So a new page appears by itself, and is open until somebody says it is done.
 */
import { existsSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { basename, dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const ROOT = resolve(HERE, '../..');
const JS = join(ROOT, 'backend/resources/js');
const LIB = join(ROOT, 'mobile/lib');

const under = (folder, ending) => readdirSync(folder, { recursive: true }).filter((name) => name.endsWith(ending)).map((name) => join(folder, name)).sort();
const texts = new Map();
const read = (file) => texts.get(file) ?? texts.set(file, existsSync(file) ? readFileSync(file, 'utf8') : '').get(file);
const short = (file) => relative(ROOT, file).replace('backend/resources/js/', '').replace('mobile/lib/ui/', '');

/* ── Centers ─────────────────────────────────────────────────────────────────────────────── */

const CENTERS = [
    ['Entrance', /^\/(login|password|nowhere|:|join|outside|portal)|not-found|forbidden|unreached/],
    ['Dashboard and analysis', /^\/($|statistics|explorer|abc|dashboards|insights|definitions|reports|exports|targets|subscriptions$)/],
    ['Forecasts and planning', /^\/(outlook|what-if|budgets|reorder)/],
    ['Finance', /^\/(finance|invoices)/],
    ['Treasury', /^\/(cash-flow|payments)/],
    ['Sales', /^\/(sales|orders)/],
    ['Customers', /^\/customers/],
    ['Stock and products', /^\/(inventory|stock|products)/],
    ['Supply', /^\/(purchase-orders|suppliers|deliveries)/],
    ['AI assistant and notices', /^\/(assistant|notifications)/],
    ['Legal: audit and closing', /^\/legal\/(audit|closing)/],
    ['Legal and compliance', /^\/legal/],
    ['Strategy', /^\/strategy/],
    ['AI workforce and virtual office', /^\/workforce/],
    ['Enterprise center (V7)', /^\/enterprise/],
    ['Settings and administration', /^\/(admin|settings)/],
];
const centerOf = (path) => CENTERS.find(([, fits]) => fits.test(path))?.[0] ?? 'Other';

/* ── What a page is made of ──────────────────────────────────────────────────────────────── */

export const CHARTS = {
    TrendChart: 'line', AnalysisChart: 'line and bars', ForecastChart: 'forecast', WaterfallChart: 'waterfall', CourseChart: 'course against plan',
    ScatterPlot: 'scatter', CalendarHeatmap: 'calendar heat', Sparkline: 'sparkline', BarList: 'bars', RankingPanel: 'ranking bars', ProgressBar: 'progress',
    StepGraph: 'steps', ScoreCard: 'score', StageBar: 'stages', TargetCard: 'target',
};
/** Kept beside their only page, or drawn by hand; found by their marks in the source. */
const DRAWN = [[/<canvas|OfficeStage|from 'three'/, '3D model'], [/<svg(?![^>]*icon)/, 'drawn by hand']];

/** The files a file brings in, by its own imports. */
function brings(file) {
    return [...read(file).matchAll(/(?:from|import)\s*\(?\s*'(\.[^']+)'/g)]
        .map(([, way]) => resolve(dirname(file), way))
        .filter((found) => /\.vue$/.test(found) && existsSync(found));
}
function closure(file, seen = new Set()) {
    for (const next of brings(file)) if (!seen.has(next)) { seen.add(next); closure(next, seen); }
    return seen;
}

/** A component is shared when more than one file brings it in. */
const vueFiles = under(JS, '.vue');
const usedBy = new Map();
for (const file of vueFiles) for (const part of new Set(brings(file))) usedBy.set(part, (usedBy.get(part) ?? 0) + 1);

const FRAMES = { LegalPage: 'legal', StrategyPage: 'strategy', WorkforcePage: 'workforce', EnterprisePage: 'enterprise', GroupPage: 'consolidation', PortalFrame: 'portal', PageBody: 'plain' };

/*
 * The page types, the first that fits. By the address and the name first, because they say what a page is for;
 * by the shape of the address where they do not: a page of one record ends in its number, and what is left is a list.
 */
const TEMPLATES = [
    ['T1 Command view', /^(dashboard|legal\.overview|strategy\.tower|enterprise|workforce\.tower|consolidation\.group)$/],
    ['T2 Analysis', /^(sales|finance|statistics|outlook|abc|inventory|subscriptions|budgets|reorder|cash-flow|enterprise\.(integrations|data|marketing|commerce|treasury|supply|technology|excellence|budgets)|workforce\.(costs|performance|quality)|legal\.(taxPosition|otherTaxes|presence|taxStanding)|strategy\.(brandScore|reputation|portfolio))$/],
    ['T14 Virtual office', /^(workforce|workforce\.office|workforce\.rooms\.arrange)$/],
    ['T15 Gate', /^(login|password|not-found|forbidden|unreached|legal\.portal.*)$/],
    ['T4 Work queue', /^(insights|decisions|notifications|legal\.(inbox.*|approvals|cases|workspace)|strategy\.(incidents|decisions|accountability|warRoom|finds|workspace)|workforce\.(mine|day|approvals|work|emergency)|enterprise\.(questions|cases|matches|stops|things_we_need))$/],
    ['T11 Conversation', /assistant|officer|message|meeting|\.ask$/i],
    ['T12 Calendar and timeline', /calendar|legalHistory|schedules|entity-day|\.trail$|audit$|\.log$/i],
    ['T13 Structure', /organisation|structures?$|consolidation\.charts?$|enterprise\.(hosts|authority)|workforce\.rooms/i],
    ['T8 Workbench', /explorer|dashboards|builder|what-?if|simulat|scenario|studio|arrange|alternatives|trial/i],
    ['T10 Comparison', /compar|matrix|benchmark/i],
    ['T7 Form and steps', /\.(new|write|create|begin)$|[.-]write$|onboarding|redacted-copy|procedure\.writing/i],
    ['T9 Settings', /^(admin\.(ai|odoo|integrations|thresholds|sync|companies|roles|permissions|brands|accounts)|settings|account-kinds)$|settings|preferences|thresholds|polic(y|ies)$/i],
    ['T6 Paper', /report|statement|workings|reconcil|letter|contractText|paper|brief/i],
];
function templateOf(page) {
    const named = TEMPLATES.find(([, fits]) => fits.test(page.name));
    if (named) return named[0];
    if (page.meta.passing) return 'T7 Form and steps';

    return /:\w+(\([^)]*\))?$/.test(page.path) ? 'T5 Record' : 'T3 Register';
}

export async function webPages() {
    const from = (path) => import(pathToFileURL(join(JS, path)).href);
    await from('testing/openPage.mjs');
    const { router, routes } = await from('router.js');
    const files = new Map();
    const walk = (route) => {
        const way = /import\(['"]([^'"]+\.vue)['"]\)/.exec(String(route.component))?.[1];
        if (way && route.name) files.set(route.name, join(JS, way.slice(way.indexOf('pages/'))));
        route.children?.forEach(walk);
    };
    routes.forEach(walk);

    return router.getRoutes().filter(({ name, redirect }) => typeof name === 'string' && redirect === undefined).map(({ name, path, meta }) => {
        const file = files.get(name);
        const all = file ? closure(file) : new Set();
        const names = new Set([...all].map((one) => basename(one, '.vue')));
        const own = file ? brings(file) : [];
        const source = [file, ...all].filter(Boolean);
        const charts = [...names].filter((one) => CHARTS[one]);
        const drawn = DRAWN.filter(([mark]) => source.some((one) => !CHARTS[basename(one, '.vue')] && !/UiIcon|SideNav|TopBar|OfficerMark|WhoFace|MarkSign/.test(one) && mark.test(read(one)))).map(([, word]) => word);
        const page = { name, path: path.replace(/\(\\\\?d\+\)/g, ''), full: path, meta };

        return {
            ...page, center: centerOf(path), file: file ? short(file) : null,
            template: templateOf({ name, path, meta }),
            frame: Object.keys(FRAMES).filter((one) => names.has(one) || (one !== 'PageBody' && read(file ?? '').includes(`<${one}`))).map((one) => FRAMES[one])[0] ?? 'none',
            shared: [...new Set(own.filter((one) => (usedBy.get(one) ?? 0) > 1).map((one) => basename(one, '.vue')))].filter((one) => !FRAMES[one]).sort(),
            charts, drawn, parts: all.size,
        };
    });
}

/* ── The phone ───────────────────────────────────────────────────────────────────────────── */

const PHONE_CHARTS = ['TrendChart', 'BarList', 'RankingPanel', 'TradingCalendar', 'ForecastChart', 'AnalysisSeries', 'AnalysisRanking', 'ProgressBar', 'LineChart', 'BarChart', 'PieChart', 'CustomPaint'];
const PHONE_SHARED = ['CenterFrame', 'LegalPage', 'StrategyPage', 'WorkforcePage', 'EnterprisePage', 'SectionedPage', 'OwnPage', 'AsyncView', 'Loadable', 'SectionCard', 'FigureRow', 'StatusChip', 'LeadFigure', 'FigureStrip', 'MetricGrid', 'MetricTile', 'StateBlock', 'PanelSkeleton', 'ScreenTitle', 'Notice', 'MoneyText', 'DecisionBar', 'FactsLine'];
const PHONE_CENTERS = [
    [/screens\/legal\/(audit|closing)/, 'Legal: audit and closing'], [/screens\/legal\//, 'Legal and compliance'], [/screens\/strategy\//, 'Strategy'],
    [/screens\/workforce\/|ui\/office\//, 'AI workforce and virtual office'], [/screens\/enterprise\//, 'Enterprise center (V7)'], [/screens\/consolidation\//, 'Finance'],
    [/login|lock_|password|second_factor|setup_|update_|way_back|unreached|shell/, 'Entrance'], [/cash_flow|planned_cash/, 'Treasury'], [/invoice|account_kinds/, 'Finance'],
    [/customers/, 'Customers'], [/supplier|purchase|logistics/, 'Supply'], [/outlook|what_if|budgets|reorder/, 'Forecasts and planning'],
    [/assistant|notifications|notice|ask_sheet/, 'AI assistant and notices'], [/settings|users|user_form|permissions|recover|errors|odoo|sync|alert_rules|files_set|brands|data_quality|comparison/, 'Settings and administration'],
];

export function phoneScreens() {
    const found = [];
    for (const file of under(join(LIB, 'ui'), '.dart')) {
        if (/ui\/widgets\//.test(file)) continue;
        const source = read(file);
        for (const { 1: name, index } of source.matchAll(/^class (\w+(?:Screen|Page|Sheet)) extends (?:StatelessWidget|StatefulWidget|\w*Screen)\b/gm)) {
            // A file that holds several screens is divided at the next one; its private parts count for the one before.
            const rest = source.slice(index);
            const end = rest.slice(1).search(/^class \w+(?:Screen|Page|Sheet) extends (?:StatelessWidget|StatefulWidget|\w*Screen)\b/m);
            const body = end < 0 ? rest : rest.slice(0, end + 1);
            if (/^_.*(Screen|Page)$/.test(name)) continue;
            const has = (words) => words.filter((word) => new RegExp(`\\b${word}(?:<[^>]*>)?\\(`).test(body));
            found.push({ name, file: short(file), kind: /Sheet$/.test(name) ? 'sheet' : 'screen', center: PHONE_CENTERS.find(([fits]) => fits.test(file))?.[1] ?? 'Dashboard and analysis', shared: has(PHONE_SHARED), charts: has(PHONE_CHARTS) });
        }
    }

    return found;
}

/* ── Said ────────────────────────────────────────────────────────────────────────────────── */

const count = (rows, of) => Object.entries(rows.reduce((sums, row) => ({ ...sums, [of(row)]: (sums[of(row)] ?? 0) + 1 }), {})).sort(([, one], [, other]) => other - one);
const said = (list) => list.join(', ') || '-';

async function main() {
    const web = await webPages();
    const phone = phoneScreens();
    const done = existsSync(join(HERE, 'progress.json')) ? new Set(JSON.parse(readFileSync(join(HERE, 'progress.json'), 'utf8')).done) : new Set();
    if (process.argv.includes('--json')) return console.log(JSON.stringify({ web, phone }));

    const ORDER = CENTERS.map(([name]) => name).concat('Other');
    const summary = [
        `${web.length} web pages, ${new Set(web.map(({ file }) => file)).size} page files, ${phone.filter(({ kind }) => kind === 'screen').length} phone screens and ${phone.filter(({ kind }) => kind === 'sheet').length} phone sheets. Done: ${web.filter(({ name }) => done.has(name)).length} of the web, ${phone.filter(({ name }) => done.has(name)).length} of the phone.`, '',
        '| Center | Web pages | Phone screens and sheets |', '|---|--:|--:|',
        ...ORDER.map((center) => [center, web.filter((one) => one.center === center).length, phone.filter((one) => one.center === center).length]).filter(([, a, b]) => a + b > 0).map((row) => `| ${row.join(' | ')} |`), '',
        '| Page type | Web pages |', '|---|--:|', ...count(web, ({ template }) => template).sort(([one], [other]) => parseInt(one.slice(1)) - parseInt(other.slice(1))).map((row) => `| ${row.join(' | ')} |`), '',
        '| Chart (web) | Pages |', '|---|--:|', ...count(web.flatMap(({ charts, drawn }) => [...charts.map((one) => `${one} (${CHARTS[one]})`), ...drawn]), (one) => one).map((row) => `| ${row.join(' | ')} |`), '',
        '| Chart (phone) | Screens |', '|---|--:|', ...count(phone.flatMap(({ charts }) => charts), (one) => one).map((row) => `| ${row.join(' | ')} |`),
    ];
    if (process.argv.includes('--counts')) return console.log(summary.join('\n'));

    const lines = ['# Every page of Premier Dash', '', 'Written by `node docs/design/inventory.mjs`. Do not edit by hand: a page is ticked by writing its name into `docs/design/progress.json` (`{"done": ["sales", "SalesScreen"]}`).', '',
        'A page type is a proposal the script makes from the name and the parts of a page. "Shared" are the parts the page itself brings in that another file uses as well; charts are counted through everything the page brings in.', '', ...summary, '', '# Web', ''];
    for (const center of ORDER) {
        const rows = web.filter((one) => one.center === center);
        if (rows.length === 0) continue;
        lines.push(`## ${center} (${rows.length})`, '', '| | Page | Route | File | Type | Frame | Shared parts | Charts |', '|---|---|---|---|---|---|---|---|');
        rows.forEach((one) => lines.push(`| ${done.has(one.name) ? 'x' : ' '} | ${one.name} | \`${one.path.replaceAll('|', '\\|')}\` | ${one.file ?? '-'} | ${one.template} | ${one.frame} | ${said(one.shared)} | ${said([...one.charts, ...one.drawn])} |`));
        lines.push('');
    }
    lines.push('# Phone', '');
    for (const center of ORDER) {
        const rows = phone.filter((one) => one.center === center);
        if (rows.length === 0) continue;
        lines.push(`## ${center} (${rows.length})`, '', '| | Screen | File | Shared parts | Charts |', '|---|---|---|---|---|');
        rows.forEach((one) => lines.push(`| ${done.has(one.name) ? 'x' : ' '} | ${one.name} | ${one.file} | ${said(one.shared)} | ${said(one.charts)} |`));
        lines.push('');
    }
    writeFileSync(join(HERE, 'INVENTORY.md'), `${lines.join('\n').trimEnd()}\n`);
    console.log(summary[0]);
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    await main();
    process.exit(0);
}
