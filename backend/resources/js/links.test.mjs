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
const LEADS = /<(router-link|RouterLink)\b|'router-link'|router\.push\(/;
const ASKS = /import \{ useOpenable \}|import (OpenableName|OpenableLink) from/;

/** A page and the pages it leads to, each of which asks for nothing the first does not. */
const NO_MORE_THAN_ITSELF = {
    'pages/ExplorerPage.vue': ['explorer', ['statistics']],
    'pages/OutlookPage.vue': ['outlook', ['statistics']],
    'pages/StatisticsPage.vue': ['statistics', ['explorer']],
    'pages/DashboardPage.vue': ['dashboard', ['definitions']],
    'pages/DecisionsPage.vue': ['decisions', ['insights']],
    'pages/admin/RecoveriesPage.vue': ['admin.recoveries', ['admin.recovery', 'settings']],
    'pages/admin/RecoveryPage.vue': ['admin.recovery', ['admin.recoveries']],
    'pages/consolidation/GroupCenter.vue': ['consolidation.group', ['consolidation']],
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
    'pages/admin/UsersPage.vue': 'beside the permission to recover an account',
    'components/SearchBox.vue': 'the server leaves out what the reader may not open',
    'components/AnswerOffer.vue': 'to what the reader has just made',
    'components/AskPanel.vue': 'the panel is opened by whoever may ask',
    'components/notices/NoticeRow.vue': 'given by the page that lists the notices, which asks',
    'components/notices/WaitingAlerts.vue': 'the server names an account only to whoever opens its page',
    'components/consolidation/GroupReasons.vue': 'inside a group its reader has opened, and only to a page with its own answer',
    'components/consolidation/ReportsTable.vue': 'beside the server\'s word on whether amounts are theirs',
    'pages/consolidation/GroupsPage.vue': 'to a group of the list, which asks for no more',
    'pages/consolidation/VersionsPage.vue': 'to a paper of the group, which asks for no more',
    'pages/consolidation/PaperPage.vue': 'to a paper of the group, which asks for no more',
    'pages/consolidation/GroupLinePage.vue': 'to a part of the line being read',
    'pages/consolidation/GroupReportPage.vue': 'to the report just asked for',
    'pages/consolidation/GroupEntriesPage.vue': 'to the papers of the same group',
    'pages/consolidation/GroupOverviewPage.vue': 'to the reports of the same group',
};

test('whatever leads somewhere asks whether its reader may follow it', () => {
    const silent = files.filter((name) => LEADS.test(read(name)) && !ASKS.test(read(name)));

    assert.deepEqual(silent.sort(), [...Object.keys(NO_MORE_THAN_ITSELF), ...Object.keys(ASKED_ANOTHER_WAY)].sort());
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
        'pages/legal/CrossingPage.vue', // to the invoice, beside its permission
        'pages/legal/ProductMarketsPage.vue', // to the product, beside its permission
    ]);
});
