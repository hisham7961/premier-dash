/*
 * Every surface of the product, read out of its source: what somebody can see, by a name that stays.
 *
 * `coverage.mjs` writes the register from this. Nothing is typed in here that can be read, except the two
 * things a program cannot know: which center an address belongs to, and which type of page a name stands for.
 *
 * A surface is `{ id, kind, name, center, file, on, states }`: `on` are the pages it is seen on, `states` those it
 * is known to have. What is seen only within one page (a tab, a dialog, a part of its own) has `within`, and
 * is closed with a few words in that page's line; everything else has a line of its own.
 */
import { execFileSync } from 'node:child_process';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { basename, dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

export const HERE = dirname(fileURLToPath(import.meta.url));

/** The centers, each by the name its files have, what it is called, and which addresses are its own. */
export const CENTERS = [
    ['entrance', 'Entrance', /^\/(login|password|nowhere|:|join|outside|portal)|not-found|forbidden|unreached/],
    ['dashboard', 'Dashboard and analysis', /^\/($|statistics|explorer|abc|dashboards|insights|definitions|reports|exports|targets|subscriptions$)/],
    ['forecasts', 'Forecasts and planning', /^\/(outlook|what-if|budgets|reorder)/],
    ['finance', 'Finance', /^\/(finance|invoices)/],
    ['treasury', 'Treasury', /^\/(cash-flow|payments)/],
    ['sales', 'Sales', /^\/(sales|orders)/],
    ['customers', 'Customers', /^\/customers/],
    ['stock', 'Stock and products', /^\/(inventory|stock|products)/],
    ['supply', 'Supply', /^\/(purchase-orders|suppliers|deliveries)/],
    ['assistant', 'AI assistant and notices', /^\/(assistant|notifications)/],
    ['closing', 'Legal: audit and closing', /^\/legal\/(audit|closing)/],
    ['legal', 'Legal and compliance', /^\/legal/],
    ['strategy', 'Strategy', /^\/strategy/],
    ['workforce', 'AI workforce and virtual office', /^\/workforce/],
    ['enterprise', 'Enterprise center (V7)', /^\/enterprise/],
    ['settings', 'Settings and administration', /^\/(admin|settings)/],
    ['shared', 'Between the centers', null],
];
export const nameOf = (center) => CENTERS.find(([key]) => key === center)?.[1] ?? center;
export const centerOf = (path) => CENTERS.find(([, , fits]) => fits?.test(path))?.[0] ?? 'shared';

/** The drawings of the web, and what each shows. */
export const CHARTS = {
    TrendChart: 'line', AnalysisChart: 'line and bars', ForecastChart: 'forecast', WaterfallChart: 'waterfall', CourseChart: 'course against plan',
    ScatterPlot: 'scatter', CalendarHeatmap: 'calendar heat', RankingPanel: 'ranking bars', ProgressBar: 'progress',
    StepGraph: 'steps', ScoreCard: 'score', StageBar: 'stages', TargetCard: 'target',
};
const DRAWN = [[/<canvas|OfficeStage|from 'three'/, '3D model'], [/<svg(?![^>]*icon)/, 'drawn by hand']];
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

const under = (folder, fits) => (existsSync(folder) ? readdirSync(folder, { recursive: true }).filter((name) => fits.test(name)).map((name) => join(folder, name)).sort() : []);

/** Reads files once. */
function reader() {
    const texts = new Map();

    return (file) => texts.get(file) ?? texts.set(file, existsSync(file) ? readFileSync(file, 'utf8') : '').get(file);
}

/** Where a bracket that opens at `from` closes, over strings and what stands in them. */
export function closes(source, from) {
    const open = source[from];
    const close = { '{': '}', '(': ')', '[': ']' }[open];
    let depth = 0;
    for (let at = from; at < source.length; at++) {
        const sign = source[at];
        if (sign === '\\') { at++; continue; }
        if (sign === '/' && source[at + 1] === '/' && source[at - 1] !== ':') { at = source.indexOf('\n', at); if (at < 0) break; continue; }
        if (sign === "'" || sign === '"') { const end = new RegExp(`(?<!\\\\)${sign}|\\n`, 'g'); end.lastIndex = at + 1; at = end.exec(source)?.index ?? source.length; continue; }
        if (sign === open) depth++;
        if (sign === close && --depth === 0) return at;
    }

    return source.length;
}

/** The innermost brace that is open at a place. */
function opensBefore(source, at) {
    let depth = 0;
    for (let i = at - 1; i >= 0 && at - i < 6000; i--) {
        if (source[i] === '}') depth++;
        if (source[i] === '{' && depth-- === 0) return i;
    }

    return -1;
}

/**
 * The keys of the words an expression says: `t('a.b')`, `word('b')` with the file's own `const word = (key) => t(`a.${key}`)`,
 * and both of `word(is ? 'b' : 'c')`. Null where the words come from elsewhere.
 */
export function keysIn(expression, source) {
    const call = /\b(\w+)\(/.exec(expression);
    if (!call || /^(?:async|function|if)$/.test(call[1])) return null;
    const within = expression.slice(call.index + call[0].length, closes(expression, call.index + call[0].length - 1));
    const keys = [...within.matchAll(/(?:^|[?:(,]|=>|&&|\|\|)\s*(['"`])([A-Za-z][^'"`\s]*)\1/g)].map(([, , key]) => key.replace(/\$\{[^}]*\}/g, '*')).filter((key, at) => at === 0 || !within.includes(`, '${key}'`));
    if (keys.length === 0) return null;
    const own = call[1] === 't' || keys[0].includes('.') && !/^words?$/.test(call[1]) ? '' : new RegExp(`(?:const|function) ${call[1]}\\b[^\\n]*?t\\(\`([\\w.]+?)\\.?\\$\\{`).exec(source)?.[1] ?? null;

    return keys.map((key) => (own === null ? `*.${key}` : [own, key].filter(Boolean).join('.')));
}

/** What stands beside a template's tag, up to where it ends. */
function tagsOf(source, names) {
    return [...source.matchAll(new RegExp(`<(${names})\\b`, 'g'))].map((found) => {
        let at = found.index + found[0].length;
        for (let quote = null; at < source.length; at++) {
            if (quote) { if (source[at] === quote) quote = null; } else if (source[at] === '"' || source[at] === "'") quote = source[at];
            else if (source[at] === '>') break;
        }

        return { name: found[1], attributes: source.slice(found.index, at), at: found.index };
    });
}
const attribute = (attributes, name) => new RegExp(`[\\s:]${name}="([^"]*)"`).exec(attributes)?.[1] ?? null;

/** What a surface is called by: the first of its keys, or where it is written. */
const bySay = (kind, keys, file, at) => ({ id: `${kind}:${(keys?.[0].replace(/^\*/, basename(file).replace(/\.\w+$/, '')) ?? [basename(file).replace(/\.\w+$/, ''), at].filter(Boolean).join('.')).replace(/[^\w.*-]+/g, '_')}`, name: keys?.join(' or ') ?? null });
/** The function a place in a source lies in. */
const inside = (source, at) => [...source.slice(0, at).matchAll(/(?:function (\w+)|(?:const|let) (\w+) = (?:async )?(?:\([^)\n]*\)|\w+) =>|^ {4,}(\w+): (?:async )?(?:\([^)\n]*\)|\w+) =>|^ {4,}(?:async )?(\w+)\([^)\n]*\) \{)/gm)].at(-1)?.slice(1).find(Boolean) ?? null;

/** Gives each its name once: what is called the same twice is told apart by its file, and then by its number. */
function called(all) {
    for (const same of [Map.groupBy(all, ({ id }) => id), null]) {
        if (!same) break;
        for (const [, mine] of same) if (mine.length > 1) for (const one of mine) one.id = `${one.id}@${basename(one.file).replace(/\.\w+$/, '')}`;
    }
    for (const [, mine] of Map.groupBy(all, ({ id }) => id)) mine.slice(1).forEach((one, at) => { one.id += `~${at + 2}`; });

    return all;
}

const STATES_OF_AN_ANSWER = ['loading', 'error', 'forbidden', 'offline', 'old'];

/** The web of a tree: its pages, what each opens and holds, what is outside the application, and its parts. */
export async function web(root) {
    const JS = join(root, 'backend/resources/js');
    const read = reader();
    const short = (file) => relative(root, file).replace('backend/resources/js/', '');
    const base = (file) => basename(file).replace(/\.\w+$/, '');
    const brought = new Map();
    const brings = (file) => brought.get(file) ?? brought.set(file, [...read(file).matchAll(/(?:from|import)\s*\(?\s*'(\.[^']+)'/g)].map(([, way]) => resolve(dirname(file), way)).filter((found) => /\.(vue|js)$/.test(found) && !/\/(i18n|testing|stores)\//.test(found) && existsSync(found))).get(file);
    const known = new Map();
    const closure = (file) => {
        if (known.has(file)) return known.get(file);
        const seen = new Set();
        const queue = [file];
        while (queue.length > 0) for (const next of brings(queue.shift())) if (!seen.has(next) && next !== file && !/\/router\.js$/.test(next)) { seen.add(next); queue.push(next); }
        known.set(file, seen);

        return seen;
    };

    const from = (path) => import(pathToFileURL(join(JS, path)).href);
    await from('testing/openPage.mjs');
    // The tests live on one fixed day, and whoever reads the register does not.
    (await import('node:test')).mock.timers.reset();
    const { router, routes } = await from('router.js');
    const files = new Map();
    const walk = (route) => {
        const way = /import\(['"]([^'"]+\.vue)['"]\)/.exec(String(route.component))?.[1];
        if (way && route.name) files.set(route.name, join(JS, way.slice(way.indexOf('pages/'))));
        route.children?.forEach(walk);
    };
    routes.forEach(walk);

    const all = under(JS, /\.(vue|js)$/).filter((file) => !/\/(testing|i18n)\/|\.test\./.test(file));
    const vues = all.filter((file) => file.endsWith('.vue'));
    const users = new Map();
    for (const file of all) for (const part of new Set(brings(file))) users.set(part, [...(users.get(part) ?? []), file]);

    // What a page is asked about its text is asked of each file once: a part stands in many pages.
    const HINTS = [[/busy|:loading=/, 'sending'], [/toast\(|said:/, 'done'], [/refusals/, 'refused'], [/waiting|awaiting|pending/i, 'waiting']];
    const onceRead = new Map();
    const readOnce = (file) => {
        if (!onceRead.has(file)) {
            const text = read(file);
            const isMark = CHARTS[base(file)] || /UiIcon|SideNav|TopBar|OfficerMark|WhoFace|MarkSign/.test(file);
            onceRead.set(file, {
                draws: new Set(isMark ? [] : DRAWN.filter(([mark]) => mark.test(text))),
                folds: (text.match(/<details/g) ?? []).length,
                asks: /useResource\(/.test(text),
                says: [...text.matchAll(/state="(loading|empty|missing|error|forbidden|off|offline|unknown)"/g)].map(([, one]) => one),
                hints: new Set(HINTS.filter(([hint]) => hint.test(text))),
            });
        }

        return onceRead.get(file);
    };

    const pages = router.getRoutes().filter(({ name, redirect }) => typeof name === 'string' && redirect === undefined).map(({ name, path, meta }) => {
        const file = files.get(name) ?? null;
        const parts = file ? closure(file) : new Set();
        const names = new Set([...parts].map(base));
        const sources = [file, ...parts].filter(Boolean);
        const own = file ? brings(file).filter((one) => one.endsWith('.vue')) : [];
        const texts = sources.map(readOnce);
        const drawn = DRAWN.filter((mark) => texts.some(({ draws }) => draws.has(mark))).map(([, word]) => word);

        return {
            id: `web:${name}`, kind: 'page', name, center: centerOf(path), file: file ? short(file) : null, on: [name], address: path.replace(/\(\\\\?d\+\)/g, ''),
            template: templateOf({ name, path, meta }),
            frame: Object.keys(FRAMES).filter((one) => names.has(one)).map((one) => FRAMES[one])[0] ?? 'none',
            shared: [...new Set(own.filter((one) => (users.get(one) ?? []).length > 1).map(base))].filter((one) => !FRAMES[one]).sort(),
            charts: [...[...names].filter((one) => CHARTS[one]), ...drawn], parts: [...parts].filter((one) => one.endsWith('.vue')).length,
            folds: texts.reduce((sum, { folds }) => sum + folds, 0),
            states: [...new Set([...(names.has('ResourceState') || texts.some(({ asks }) => asks) ? STATES_OF_AN_ANSWER : []), ...texts.flatMap(({ says }) => says), ...HINTS.filter((hint) => texts.some(({ hints }) => hints.has(hint))).map(([, state]) => state)])],
        };
    });
    const pagesOf = new Map();
    for (const { name } of pages) for (const part of files.has(name) ? [files.get(name), ...closure(files.get(name))] : []) pagesOf.set(part, [...(pagesOf.get(part) ?? []), name]);
    const pageNamed = new Map(pages.map((page) => [page.name, page]));
    /** Where a file's surface is seen, and whose it is by that. */
    const place = (file) => {
        const on = pagesOf.get(file) ?? [];
        const centers = new Set(on.map((name) => pageNamed.get(name).center));

        return { file: short(file), on, center: centers.size === 1 ? [...centers][0] : /\/outside\//.test(file) ? 'entrance' : 'shared', ...(on.length === 1 ? { within: `web:${on[0]}` } : {}) };
    };
    const template = (file) => { const source = read(file); const start = source.indexOf('<template'); return start < 0 ? '' : source.slice(start, source.lastIndexOf('</template>')); };

    /* What opens over a page: its own cover in a template, or a description that the shared form draws. */
    const COVERS = 'UiModal|ActDialog|ActForm|ActSheet|SheetSurface|LegalDialog';
    const opens = [];
    const questions = [];
    for (const file of all.filter((one) => !/\.test\.|useDialog\.js$|outside\/words\.js$|\/legal\/(LegalDialog|ActForm|ActDialog)\.vue$/.test(one))) {
        const source = read(file);
        for (const { index } of source.matchAll(/\btitle(?::|,)/g)) {
            const start = opensBefore(source, index);
            if (start < 0 || start > source.lastIndexOf('</script>') && file.endsWith('.vue')) continue;
            const literal = source.slice(start, closes(source, start) + 1);
            if (literal.length > 5000 || !/\b(send|fields|tells)\b\s*[:(,]/.test(literal) || !/\b(action|send)\b/.test(literal) || /defineProps/.test(source.slice(start - 20, start))) continue;
            const said = source.slice(index, index + 200).split('\n')[0];
            opens.push({ ...bySay('dialog', said[5] === ':' ? keysIn(said, source) : null, file, inside(source, index)), kind: /\bfields\s*:\s*\[\s*\]/.test(literal) || !/\bfields\b/.test(literal) ? 'question' : 'dialog', ...place(file) });
        }
        if (file.endsWith('.vue')) for (const { name, attributes } of tagsOf(template(file), COVERS)) {
            const title = attribute(attributes, 'title');
            if (name === 'LegalDialog' || title === null || /^(spec\??\.|title$)/.test(title)) continue;
            opens.push({ ...bySay('dialog', keysIn(title, source), file), kind: 'dialog', ...place(file) });
        }
        for (const { index } of source.matchAll(/window\.confirm\(/g)) questions.push({ ...bySay('question', keysIn(source.slice(index + 15, closes(source, index + 14)), source), file, inside(source, index)), kind: 'question', ...place(file) });
        for (const { index } of source.matchAll(/\.tell\(/g)) opens.push({ ...bySay('dialog', keysIn(source.slice(index + 6, closes(source, index + 5)), source), file, inside(source, index)), kind: 'question', ...place(file) });
    }

    /* What stands in a page and has a shape of its own. */
    const within = [];
    for (const file of vues) {
        const [source, text] = [read(file), template(file)];
        const isDialog = tagsOf(text, COVERS).length > 0;
        for (const { attributes } of tagsOf(text, 'SegmentedTabs')) {
            const by = /v-model="([\w.]+)"|:model-value="([\w.]+)/.exec(attributes)?.slice(1).find(Boolean) ?? 'tabs';
            within.push({ id: `tabs:${base(file)}.${by}`, kind: 'tabs', name: keysIn(attribute(attributes, 'aria-label') ?? '', source)?.[0] ?? by, ...place(file) });
        }
        tagsOf(text, 'form').forEach((_, at) => within.push({ id: `form:${base(file)}${at > 0 ? `~${at + 1}` : ''}`, kind: 'form', name: base(file), ...place(file) }));
        if (!isDialog && !/^Ui|FormFields/.test(base(file)) && (tagsOf(text.replace(/<form[\s\S]*?<\/form>/g, ''), 'UiSelect|select|SearchBox').length > 0 || /type="search"/.test(text) || /(Filter|Finder|Picker)s?$/.test(base(file)))) within.push({ id: `filter:${base(file)}`, kind: 'filter', name: base(file), ...place(file) });
        if (/<aside\b/.test(text) || /Panel$/.test(base(file))) within.push({ id: `panel:${base(file)}`, kind: 'panel', name: base(file), ...place(file) });
        if (/<ol[^>]*(?:step|stage)|aria-current="step"|:aria-current="[^"]*'step'/i.test(text) || /(Wizard|Steps|Stepper)$/.test(base(file))) within.push({ id: `steps:${base(file)}`, kind: 'steps', name: base(file), ...place(file) });
    }

    /* What the application is not the only one to draw. */
    const outside = [
        ...under(join(JS, 'outside'), /Page\.vue$/).map((file) => ({ id: `outside:${base(file)}`, kind: 'outside', name: base(file), file: short(file), center: 'entrance', on: [], states: ['loading', 'error', 'ended', 'done'] })),
        ...under(join(root, 'backend/resources/views'), /\.blade\.php$/).map((file) => ({ id: `view:${basename(file, '.blade.php')}`, kind: 'outside', name: basename(file, '.blade.php'), file: relative(root, file), center: 'entrance', on: [], states: [] })),
        { id: 'error:server', kind: 'error', name: 'what the server says for itself', file: 'backend/bootstrap/app.php', center: 'entrance', on: [], states: ['404', '403', '419', '429', '500', '503'] },
    ];

    /* Parts: whatever is no page and no surface outside. */
    const itself = new Set(files.values());
    // A component that is a form, a filter, a panel or steps has its line as that.
    const isTold = new Set(within.filter(({ kind }) => kind !== 'tabs').map(({ file }) => file));
    const parts = vues.filter((file) => !itself.has(file) && !(isTold.has(short(file)) && !CHARTS[base(file)] && !/Table|Matrix|Grid$/.test(base(file))) && !/\/outside\/\w+Page\.vue$/.test(file)).map((file) => {
        const by = (users.get(file) ?? []).filter((one) => one.endsWith('.vue') || !/index\.js$/.test(one));
        const at = place(file);

        return { id: `part:${short(file).replace(/^(components|pages)\//, '').replace(/\.vue$/, '')}`, kind: CHARTS[base(file)] ? 'drawing' : /Table|Matrix|Grid$/.test(base(file)) ? 'table' : 'part', name: base(file), ...at, used: by.length };
    });

    return { pages, tabs: called(within.filter(({ kind }) => kind === 'tabs')), opens: called([...opens, ...questions]), within: called(within.filter(({ kind }) => kind !== 'tabs')), outside, parts };
}

/** What the server makes for people beside its pages: files, papers and messages. */
export function papers(root) {
    const app = join(root, 'backend');
    const read = reader();
    const routes = JSON.parse(execFileSync('php', ['artisan', 'route:list', '--json', '--except-vendor'], { cwd: app, maxBuffer: 64e6, stdio: ['ignore', 'pipe', 'ignore'] }));
    const found = new Map();
    for (const { uri, method, action } of routes) {
        if (!/^App\\/.test(action ?? '') || !/(?:\/(?:export|exports|file|download|copy|paper|workpaper|tax-working-paper|template)|download\/\{token\})$/.test(uri) || /DELETE|PUT|PATCH/.test(method)) continue;
        const [owner, act] = action.split('@');
        const file = `backend/app/${owner.slice(4).replaceAll('\\', '/')}.php`;
        const body = read(join(root, file));
        const start = body.indexOf(`function ${act}(`);
        const own = body.slice(start, body.indexOf('\n    }', start));
        // An address that writes a record and answers with it makes no file.
        if (!/export|Export|download|Download|deliver|Deliver|StoredFile|stream|sendFile|file\(|->send\(|response\(/.test(own.replaceAll('response()->json(', ''))) continue;
        const name = `${owner.split('\\').at(-1).replace(/Controller$/, '')}.${act}`;
        // It copies a set of rooms and answers with its number: what it hands out is no file.
        if (name === 'RoomSets.copy') continue;
        if (!found.has(name)) found.set(name, { id: `file:${name}`, kind: 'file', name, file, address: `/${uri}`, center: centerOf(`/${uri.replace(/^api\/v1\//, '').replace(/^finance\/consolidation/, 'finance').replace(/^ai\//, 'assistant/').replace(/^analytics\/(reorder|what-if)/, '$1').replace(/^analytics\//, 'explorer/').replace(/^outside\//, 'outside/')}`), on: [], states: [] });
    }
    const writer = read(join(app, 'app/Domain/Reporting/ReportWriter.php'));
    const formats = [...new Set([...writer.matchAll(/^\s+((?:'\w+'(?:, )?)+) => \$this->/gm)].flatMap(([, all]) => [...all.matchAll(/'(\w+)'/g)].map(([, one]) => one)))];
    const types = [...read(join(app, 'app/Domain/Notifications/NotificationTypes.php')).matchAll(/const [A-Z_]+ = '([\w.]+)'/g)].map(([, one]) => one);

    return [
        ...found.values(),
        ...formats.map((format) => ({ id: `paper:${format}`, kind: 'paper', name: format, file: 'backend/app/Domain/Reporting/ReportWriter.php', center: 'shared', on: [], states: ['Arabic', 'English', 'many rows', 'nothing in it'] })),
        ...under(join(app, 'app/Domain/Notifications/Channels'), /Channel\.php$/).filter((file) => !/\/Channel\.php$/.test(file)).map((file) => ({ id: `letter:${basename(file, 'Channel.php').toLowerCase()}`, kind: 'letter', name: basename(file, 'Channel.php'), file: relative(root, file), center: 'assistant', on: [], states: types })),
    ];
}

/* ── The phone ───────────────────────────────────────────────────────────────────────────── */

const PHONE_CHARTS = ['TrendChart', 'BarList', 'RankingPanel', 'TradingCalendar', 'ForecastChart', 'AnalysisSeries', 'AnalysisRanking', 'ProgressBar', 'LineChart', 'BarChart', 'PieChart', 'CustomPaint'];
const PHONE_SHARED = ['CenterFrame', 'LegalPage', 'StrategyPage', 'WorkforcePage', 'EnterprisePage', 'SectionedPage', 'OwnPage', 'AsyncView', 'Loadable', 'SectionCard', 'FigureRow', 'StatusChip', 'LeadFigure', 'FigureStrip', 'MetricGrid', 'MetricTile', 'StateBlock', 'PanelSkeleton', 'ScreenTitle', 'Notice', 'MoneyText', 'DecisionBar', 'FactsLine'];
const PHONE_CENTERS = [
    [/screens\/legal\/(audit|closing)/, 'closing'], [/screens\/legal\//, 'legal'], [/screens\/strategy\//, 'strategy'],
    [/screens\/workforce\/|ui\/office\//, 'workforce'], [/screens\/enterprise\//, 'enterprise'], [/screens\/consolidation\//, 'finance'], [/ui\/widgets\//, 'shared'],
    [/login|lock_|password|second_factor|setup_|update_|way_back|unreached|shell/, 'entrance'], [/cash_flow|planned_cash/, 'treasury'], [/invoice|account_kinds/, 'finance'],
    [/customers/, 'customers'], [/supplier|purchase|logistics/, 'supply'], [/outlook|what_if|budgets|reorder/, 'forecasts'],
    [/assistant|notifications|notice|ask_sheet/, 'assistant'], [/settings|users|user_form|permissions|recover|errors|odoo|sync|alert_rules|files_set|brands|data_quality|comparison/, 'settings'],
];
/**
 * What each class of the app is called here: by its own name, and where two files have a class of that name, with the
 * folder in front of it (`strategy/plans/PlanScreen`). `also` are other trees whose names count: two releases that are
 * compared call the same class the same.
 *
 * @returns {function} the name of a class in a file; its `twice` holds the names of each class that has more than one
 */
export function phoneNames(root, also = []) {
    const files = new Map();
    for (const tree of [root, ...also]) {
        const lib = join(tree, 'mobile/lib/ui');
        for (const file of under(lib, /\.dart$/)) for (const [, name] of readFileSync(file, 'utf8').matchAll(/^(?:\w+ )*?class (\w+)/gm)) {
            // What is private to its file and no page or form is on no list.
            if (name.startsWith('_') && !/(Screen|Sheet|Dialog)$/.test(name)) continue;
            const has = files.get(name) ?? files.set(name, new Map()).get(name), path = relative(lib, file);
            has.set(path, new Set([...(has.get(path) ?? []), tree]));
        }
    }
    const folderOf = (file) => dirname(file).replace(/^screens\//, '');
    const twice = {};
    for (const [name, all] of files) {
        // A class that went to another file, or to another folder, is the same thing in both releases: only those that one release alone has are two.
        const most = (fits) => Math.max(...[root, ...also].map((tree) => [...all].filter(([file, trees]) => trees.has(tree) && fits(file)).length));
        if (most(() => true) < 2) continue;
        twice[name] = Object.fromEntries([...all.keys()].map((file) => [`mobile/lib/ui/${file}`, `${folderOf(file)}/${most((one) => folderOf(one) === folderOf(file)) > 1 ? `${basename(file, '.dart')}/` : ''}${name}`]));
    }

    return Object.assign((name, file) => twice[name]?.[`mobile/lib/ui/${file.replace(/^.*mobile\/lib\/ui\//, '')}`] ?? name, { twice });
}

const phoneCenter = (file) => PHONE_CENTERS.find(([fits]) => fits.test(file))?.[1] ?? 'dashboard';

export function phone(root) {
    const LIB = join(root, 'mobile/lib');
    const read = reader();
    const short = (file) => relative(root, file).replace('mobile/lib/ui/', '');
    const nameOf = phoneNames(root);
    const files = under(join(LIB, 'ui'), /\.dart$/);
    // Every word of a file that is called, or that something of it is called by: each file is read for them once.
    const calls = new Map(files.map((file) => [file, new Set([...read(file).matchAll(/\b(\w+)(?=(?:\.\w+)?\()/g)].map(([, one]) => one))]));
    const usersOf = (name, own) => files.filter((file) => calls.get(file).has(name)
        && (file !== own || new RegExp(`\\b${name}(?:\\.\\w+)?\\(`).test(read(file).replace(new RegExp(`(?:const |^  )${name}(?:\\.\\w+)?\\(`, 'gm'), ''))));
    const [screens, opens, parts, within] = [[], [], [], []];
    for (const file of files) {
        const source = read(file);
        const center = phoneCenter(file);
        const classes = [...source.matchAll(/^(?:abstract |final )?class (\w+)(?:<[^>{]*>)? extends (StatelessWidget|StatefulWidget|\w*Screen|CustomPainter)\b/gm)];
        const isScreen = (name) => /(Screen|Page|Sheet)$/.test(name) && !/^_.*(Screen|Page)$/.test(name) && !/ui\/widgets\//.test(file);
        const bodyOf = ({ index }) => { const next = classes.find((other) => other.index > index && isScreen(other[1])); return source.slice(index, next?.index); };
        for (const found of classes) {
            const name = found[1];
            if (isScreen(name)) {
                // A file that holds several screens is divided at the next one; its private parts count for the one before.
                const body = bodyOf(found);
                const has = (words) => words.filter((word) => new RegExp(`\\b${word}(?:<[^>]*>)?\\(`).test(body));
                screens.push({
                    id: `phone:${nameOf(name, file)}`, kind: /Sheet$/.test(name) ? 'sheet' : 'screen', name: nameOf(name, file), file: short(file), center, on: [nameOf(name, file)], shared: has(PHONE_SHARED), charts: has(PHONE_CHARTS),
                    states: [...new Set([...(/AsyncView|Loadable|Snapshot|\.fetch\(/.test(body) ? ['loading', 'error', 'forbidden', 'offline', 'old'] : []), ...(/empty/i.test(body) ? ['empty'] : []), ...(/\bbusy\b|sending/i.test(body) ? ['sending'] : []), ...(/refus/i.test(body) ? ['refused'] : []), ...(/waiting|pending/i.test(body) ? ['waiting'] : [])])],
                });
            } else if (!name.startsWith('_')) {
                const by = usersOf(name, file);
                parts.push({ id: `phonepart:${nameOf(name, file)}`, kind: PHONE_CHARTS.includes(name) || found[2] === 'CustomPainter' ? 'drawing' : 'part', name: nameOf(name, file), file: short(file), center, by: by.map(short), used: by.length });
            }
        }
        const around = (at) => [...source.slice(0, at).matchAll(/(?:^|\n) {0,4}(?:static |late |final )*[\w<>?,\s]*?\b(\w+)\((?:[^;{}]|\{[^{}]*\})*?\)\s*(?:async\s*)?(?:\{|=>)/g)].at(-1)?.[1] ?? null;
        const holder = (at) => classes.filter(({ index }) => index < at).at(-1)?.[1]?.replace(/^_/, '') ?? basename(file, '.dart');
        const mine = screens.filter((one) => one.file === short(file));
        const own = { file: short(file), center, on: mine.map(({ name }) => name), ...(mine.length === 1 ? { within: mine[0].id } : {}) };
        for (const { 1: how, index } of source.matchAll(/\b(showSheet|showModalBottomSheet|showDialog|showGeneralDialog|showDatePicker|showDateRangePicker|showMenu|openSheet|openBareSheet|showDoings|askSure|pickDay)(?:<[^>()]*(?:<[^>]*>)?[^>()]*>)?\(/g)) {
            if (/Future<[^=;]*$/.test(source.slice(Math.max(0, index - 40), index))) continue;
            // What the kit opens for whoever asks it is told at the one who asks.
            if (/^(openSheet|openBareSheet|showDoings|askSure|pickDay)$/.test(how) && /ui\/kit\//.test(file)) continue;
            const call = source.slice(index, closes(source, source.indexOf('(', index)) + 1);
            const key = /title:\s*(?:Text\()?\s*\w+(?:\.\w+)*\(\s*'([\w.]+)'/.exec(call)?.[1] ?? /'((?:[a-z]\w*\.)+\w+)'/.exec(call)?.[1] ?? null;
            const name = key ?? [holder(index), around(index)].filter(Boolean).join('.');
            opens.push({ id: `phonesheet:${name}`, kind: /^(showDialog|showGeneralDialog|askSure)$/.test(how) ? 'question' : /Picker|pickDay/.test(how) ? 'picker' : 'sheet', name, ...own });
        }
        for (const { 1: how, index } of source.matchAll(/\b(SegmentedButton|TabBar|ChoiceMenu|SectionedPage)(?:<[^>]*>)?\(/g)) {
            if (new RegExp(`(?:class|const) ${how}`).test(source.slice(Math.max(0, index - 14), index + how.length))) continue;
            within.push({ id: `phonetabs:${[holder(index), around(index)].filter(Boolean).join('.')}`, kind: how === 'ChoiceMenu' ? 'filter' : 'tabs', name: how, ...own });
        }
        if (/\b(?:TextField|TextFormField|FormFields?|ActFields?)\(/.test(source) && mine.length > 0) within.push({ id: `phoneform:${basename(file, '.dart')}`, kind: 'form', name: basename(file, '.dart'), ...own });
    }

    /* On which screens a part is seen: those of the files that use it, or of those that use what is there instead. */
    const screensOf = Map.groupBy(screens, ({ file }) => file);
    const partsOf = Map.groupBy(parts, ({ file }) => file);
    for (const part of parts) {
        const [on, seen, queue] = [new Set(), new Set(), [...part.by]];
        while (queue.length > 0) {
            const file = queue.shift();
            if (seen.has(file)) continue;
            seen.add(file);
            const mine = screensOf.get(file);
            if (mine) for (const { name } of mine) on.add(name); else queue.push(...(partsOf.get(file) ?? []).flatMap(({ by }) => by ?? []));
        }
        part.on = [...on];
        if (on.size === 1) part.within = `phone:${part.on[0]}`;
    }
    for (const part of parts) delete part.by;
    for (const one of [...opens, ...within]) if (one.on.length === 0) { one.on = [...new Set((partsOf.get(one.file) ?? []).flatMap(({ on }) => on))]; if (one.on.length === 1) one.within = `phone:${one.on[0]}`; }

    return { screens, opens: called(opens), within: called(within), parts };
}
