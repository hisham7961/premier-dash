/*
 * A link is drawn for whoever may open what it leads to. `useOpenable` is the one question, and a
 * file that leads somewhere asks it, or stands here with the reason why whoever sees the link has the
 * page as well. What the legal center leads to outside itself is held at the end.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { asksOf, PAGES } from './testing/pages.mjs';

const read = (file) => readFileSync(new URL(file, import.meta.url), 'utf8');
const files = readdirSync(new URL('.', import.meta.url), { recursive: true }).filter((name) => name.endsWith('.vue') && !/(^|\/)(legal|outside)\//.test(name));
const LEADS = /<(router-link|RouterLink)\b|<(UiButton|RoundWay)\b[^>]*\s:?to=|'router-link'|:is="[^"]*\bRouterLink\b|router\.push\(/;
/** `useOpening` of the drawings is `useOpenable` with the way to go there, and `useApprovalsWay` is `useOpenable` for the one way to an answer. */
const ASKS = /import \{ useOpenable \}|import \{ [^}]*\buseOpening\b[^}]*\} from|import \{ useApprovalsWay \}|import (OpenableName|OpenableLink) from/;

/** A page and the pages it leads to, each of which asks for nothing the first does not. */
const NO_MORE_THAN_ITSELF = {
    'pages/ExplorerPage.vue': ['explorer', ['statistics']],
    'pages/OutlookPage.vue': ['outlook', ['statistics']],
    'pages/StatisticsPage.vue': ['statistics', ['explorer']],
    'pages/admin/RecoveriesPage.vue': ['admin.recoveries', ['admin.recovery', 'settings']],
    'pages/admin/RecoveryPage.vue': ['admin.recovery', ['admin.recoveries']],
    'pages/consolidation/GroupCenter.vue': ['consolidation.group', ['consolidation']],
    'pages/strategy/know/OnboardingPage.vue': ['strategy.onboarding', ['strategy.knowledge']],
    'pages/strategy/know/KnowledgePage.vue': ['strategy.knowledge', ['strategy.onboarding']],
    'pages/enterprise/keep/HangsOnPage.vue': ['enterprise.things_we_need', ['enterprise.plans', 'enterprise.plan']],
    'components/strategy/officer/DayLights.vue': ['strategy.officer', ['strategy.officer']],
    'components/strategy/know/QuestionPanel.vue': ['strategy.onboarding', ['strategy.knowledge', 'strategy.brands', 'strategy.assets']],
    'components/strategy/know/TickShelves.vue': ['strategy.knowledge', ['strategy.knowledge', 'strategy.brands']],
    'components/strategy/know/BroughtTables.vue': ['strategy.knowledge', ['strategy.knowledge']],
    'components/strategy/know/BroughtPapers.vue': ['strategy.knowledge', ['strategy.knowledge']],
    'components/strategy/know/ImportRecord.vue': ['strategy.knowledge', ['strategy.brands', 'strategy.assets']],
    'components/strategy/know/PaperRecord.vue': ['strategy.knowledge', ['strategy.brands']],
    'components/strategy/know/AssetList.vue': ['strategy.assets', ['strategy.assets']],
    'components/strategy/know/AssetBoard.vue': ['strategy.assets', ['strategy.assets']],
    'components/strategy/know/BrandField.vue': ['strategy.brands', ['strategy.brand']],
    'components/strategy/presence/AdviceField.vue': ['strategy.presenceAdvice', ['strategy.presenceAdvice']],
    'components/strategy/presence/SiteLights.vue': ['strategy.presence', ['strategy.presenceSite']],
    'components/strategy/look/FitField.vue': ['strategy.finds', ['strategy.find']],
    'components/strategy/look/FoundPlaces.vue': ['strategy.finds', ['strategy.find']],
    'components/strategy/look/ListBoard.vue': ['strategy.watchlists', ['strategy.watchlist']],
    'components/strategy/look/RunColumns.vue': ['strategy.research', ['strategy.run']],
    'components/strategy/look/RunsByKind.vue': ['strategy.research', ['strategy.run']],
    'components/strategy/look/SeenLanes.vue': ['strategy.watchlist', ['strategy.watched']],
    'components/strategy/markets/GapShelves.vue': ['strategy.gaps', ['strategy.gaps']],
    'pages/strategy/markets/MarketPage.vue': ['strategy.market', ['strategy.entry']],
    'pages/strategy/markets/GapsPage.vue': ['strategy.gaps', ['strategy.gaps']],
    'components/strategy/know/BrandList.vue': ['strategy.brands', ['strategy.brand']],
    'components/strategy/know/OfferRecord.vue': ['strategy.brands', ['strategy.brand', 'strategy.knowledge']],
    'components/strategy/chances/ChanceBoard.vue': ['strategy.opportunities', ['strategy.opportunities']],
    'components/strategy/chances/ChanceNext.vue': ['strategy.opportunity', ['strategy.opportunity']],
    'components/strategy/plans/PlanVersions.vue': ['strategy.plan', ['strategy.plan']],
    'pages/strategy/board/DecisionPage.vue': ['strategy.decision', ['strategy.boardSession']],
    'pages/strategy/board/SessionPage.vue': ['strategy.boardSession', ['strategy.boardSession']],
    'pages/strategy/plans/AnalysesPage.vue': ['strategy.analyses', ['strategy.analysis']],
    'pages/strategy/group/PortfolioPage.vue': ['strategy.portfolio', ['strategy.portfolioRecord']],
    'pages/strategy/group/CapitalPage.vue': ['strategy.portfolioCapital', ['strategy.portfolioRecord']],
    'pages/strategy/group/RecordsPage.vue': ['strategy.portfolioRecords', ['strategy.portfolioRecord']],
    'pages/strategy/group/RecordPage.vue': ['strategy.portfolioRecord', ['strategy.portfolio']],
    'pages/workforce/memory/MemoryPage.vue': ['workforce.memory', ['workforce.memory']],
    'pages/workforce/gov/ApprovalsPage.vue': ['workforce.approvals', ['workforce.approvals.one']],
    'pages/workforce/studio/NewEmployeePage.vue': ['workforce.studio.new', ['workforce.studio.new', 'workforce.studio.version']],
    'pages/workforce/academy/MaterialPage.vue': ['workforce.material', ['workforce.material']],
    'components/workforce/ops/HoursOfDay.vue': ['workforce.schedules', ['workforce.schedules.item']],
    'components/workforce/studio/StepsBoard.vue': ['workforce.studio.version', ['workforce.studio.version']],
    'components/workforce/plan/KeepPart.vue': ['workforce.ask', ['workforce.projects.item']],
    'components/workforce/arrange/PublishDialog.vue': ['workforce.rooms.arrange', ['workforce.rooms.versions']],
    'components/workforce/arrange/Workshop.vue': ['workforce.rooms.arrange', ['workforce.rooms']],
    'components/workforce/ops/CountLinks.vue': ['workforce.tower', ['workforce.tower.count']],
    'pages/workforce/academy/MaterialPage.vue': ['workforce.material', ['workforce.material']],
    'pages/enterprise/files/FilesPage.vue': ['enterprise.files', ['enterprise.file']],
    'pages/enterprise/assure/BeginImprovementPage.vue': ['enterprise.improvement.new', ['enterprise.improvement']],
    'pages/enterprise/keep/WriteProcedurePage.vue': ['enterprise.procedure.new', ['enterprise.procedure']],
    'pages/enterprise/hub/EventsPage.vue': ['enterprise.events', ['enterprise.event', 'enterprise.follows']],
};

/** What is drawn or followed only after somebody was asked. */
const ASKED_ANOTHER_WAY = {
    'pages/LoginPage.vue': 'before anybody signed in',
    'pages/ForcePasswordPage.vue': 'to the start, which the guard chooses',
    'pages/SettingsPage.vue': 'to the page to sign in on',
    'pages/ForbiddenPage.vue': 'to the start, which the guard chooses',
    'pages/NotFoundPage.vue': 'to the start, which the guard chooses',
    'pages/admin/OdooPage.vue': 'the next step of connecting an account, which the server names by what its reader may do',
    'pages/admin/SyncPage.vue': 'beside the permission to manage accounts',
    'components/marks/Reaches.vue': 'a drawing, given its ways by whoever draws it, who has asked',
    'components/marks/NearField.vue': 'a drawing, given its ways by the page that lists the same names, which asks',
    'components/strategy/look/MovedField.vue': 'a drawing, given its ways by the lists it stands above, which ask',
    'components/strategy/rivals/MoveLine.vue': 'a drawing, given its ways by the list under it, which asks',
    'components/strategy/know/VersionLine.vue': 'to another version of what is being read',
    'components/UiButton.vue': 'the button itself: whoever gives it a way is asked here',
    'components/layout/RoundWay.vue': 'the round button of a corner: whoever gives it a way is asked here',
    'components/SearchBox.vue': 'the server leaves out what the reader may not open',
    'components/center/CenterNavSheet.vue': 'given the pages of its centre, about which its caller has asked',
    'components/SideNav.vue': 'given the places of this reader, about which `useAreas` has asked',
    'components/frame/PageMap.vue': 'the same places again, each with its pages',
    'components/frame/PagesRow.vue': 'given its pages by the shell, a centre or a module, each of which has asked',
    'components/enterprise/connect/StreamList.vue': 'to another part of the page it stands on',
    'components/enterprise/connect/WordsNobodyKnows.vue': 'to what its reader has just added a word to, beside the server\'s word on whether they may',
    'pages/enterprise/assure/LeakPage.vue': 'to the improvement just begun: the server offers to follow it only to whoever may see improvements (LeakTold)',
    'pages/enterprise/builder/VersionPage.vue': 'to what its reader has just begun to write, beside the server\'s word on what they may do',
    'pages/enterprise/keep/ProcedurePage.vue': 'to writing the procedure being read, beside the server\'s word on whether its reader keeps it',
    'components/assistant/SourcesRead.vue': 'given its ways by the answer, which has asked',
    'components/AnswerOffer.vue': 'to what the reader has just made',
    'components/AskPanel.vue': 'the panel is opened by whoever may ask',
    'components/notices/NoticeRow.vue': 'given by the page that lists the notices, which asks',
    'components/notices/WaitingAlerts.vue': 'the server names an account only to whoever opens its page',
    'components/consolidation/GroupReasons.vue': 'inside a group its reader has opened, and only to a page with its own answer',
    'components/consolidation/GroupGoverns.vue': 'to the papers of the group being read, which ask for no more',
    'components/consolidation/LineParts.vue': 'to the line of the report being read, beside the server\'s word on whether amounts are theirs',
    'components/consolidation/PaperLead.vue': 'to the entry that this one reverses, or that reverses it, which asks for no more',
    'components/consolidation/ReportLead.vue': 'to the pages of the same group, given by the report that is being read',
    'components/consolidation/ReportPeriods.vue': 'to a report of the list, beside the server\'s word on whether amounts are theirs',
    'components/strategy/chances/ChancePapers.vue': 'to the paper just begun, beside the server\'s word on whether amounts are theirs',
    'pages/consolidation/GroupsPage.vue': 'to a group of the list, which asks for no more',
    'pages/consolidation/VersionsPage.vue': 'to a paper of the group, which asks for no more',
    'pages/consolidation/PaperPage.vue': 'to a paper of the group, which asks for no more',
    'pages/consolidation/GroupLinePage.vue': 'to a part of the line being read',
    'pages/consolidation/GroupReportPage.vue': 'to the report just asked for',
    'pages/consolidation/GroupEntriesPage.vue': 'to the papers of the same group',
};

test('whatever leads somewhere asks whether its reader may follow it', () => {
    const silent = files.filter((name) => LEADS.test(read(name)) && !ASKS.test(read(name)));

    assert.deepEqual(silent.sort(), [...Object.keys(NO_MORE_THAN_ITSELF), ...Object.keys(ASKED_ANOTHER_WAY)].sort());
});

test('the one way to an answer asks before it gives an address', () => {
    const way = read('composables/useApprovalsWay.js');

    assert.match(way, /import \{ useOpenable \}/);
    assert.match(way, /return computed\(\(\) => opens\([^;]*\?\? opens\(/);
});

test('a page that leads on without asking leads to pages that ask for no more than it does', () => {
    for (const [file, [from, to]] of Object.entries(NO_MORE_THAN_ITSELF)) {
        for (const id of to) {
            assert.ok(PAGES.has(from) && PAGES.has(id), `${file}: ${from} or ${id} is no page`);
            assert.deepEqual(asksOf(id).filter((key) => !asksOf(from).includes(key)), [], `${file} leads to ${id}`);
        }
    }
});

test('what leads out of the legal center asks whether its reader may follow it', () => {
    const inside = readdirSync(new URL('.', import.meta.url), { recursive: true }).filter((name) => /^(pages|components)\/legal\/.*\.vue$/.test(name));
    const outside = [...PAGES.values()].filter(({ address, all = [] }) => !address.startsWith('/legal') && address !== '/' && all.length > 0).map(({ address }) => address.split('/:')[0]);
    const leading = inside.filter((name) => outside.some((address) => new RegExp(`(to="|path: '|:to="[\`'])${address}["'\`/?]`).test(read(name))));

    assert.ok(leading.length >= 5);
    assert.deepEqual(leading.filter((name) => !ASKS.test(read(name))).sort(), [
        'pages/legal/ProductMarketsPage.vue', // to the product, beside its permission
    ]);
});

test('whatever an adviser from outside can open asks before it draws the way to another page', () => {
    // By a component or by the question itself. The rest stands here with why it needs none.
    const ASKED_BY = /useOpenable\(|useOpening\(|<Openable(Name|Link)\b/;
    const LEADS_BY = /<(router-link|RouterLink)\b/;
    const table = read('router.js');
    const files = new Map([...table.matchAll(/name: '([^']+)',\s*component: \(\) => import\('\.\/([^']+)'\)/g)].map(([, name, file]) => [name, file]));
    const theirs = [...PAGES.values()].filter(({ engaged_for: area, for_advisers: own }) => area || own).map(({ id }) => files.get(id));
    const seen = new Set();
    const follow = (file) => {
        if (seen.has(file) || file === 'router.js') return;
        seen.add(file);
        for (const [, next] of read(file).matchAll(/(?:from|import\()\s*'(\.[^']+)'/g)) follow(new URL(next, `file:///${file}`).pathname.slice(1));
    };
    theirs.forEach(follow);

    assert.ok(theirs.length > 40 && theirs.every(Boolean) && seen.size > 200);
    assert.deepEqual([...seen].filter((file) => file.endsWith('.vue') && LEADS_BY.test(read(file)) && !ASKED_BY.test(read(file))).sort(), [
        'components/frame/PagesRow.vue', // to the pages it is given, about which whoever draws it has asked
        'components/legal/EachCompany.vue', // to the same page, of one company
        'components/legal/calendar/MonthsAhead.vue', // to a day of the same page
        'components/legal/duty/EarlierPeriods.vue', // to the same page, narrowed
        'components/legal/tax/BalancesOfEvery.vue', // to the same page, of one company
        'pages/legal/SourcesPage.vue', // to another part of the same page
    ]);

    // What is asked elsewhere in a file does not answer for a link beside it, so none names a record's own page.
    const beside = [...seen].filter((file) => file.endsWith('.vue') && /<router-link\b[^>]*:to="[^"]*name: 'legal\.(duty|filing|document|letter|case|risk|rule)'/.test(read(file)));
    assert.deepEqual(beside, []);
});
