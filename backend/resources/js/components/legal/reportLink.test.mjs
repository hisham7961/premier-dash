/*
 * A register of the center leads to its report, and the report is about whoever was being read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { openPage } from '../../testing/openPage.mjs';
import { dutyRow, everyEntity, statusReport } from '../../testing/legalDuty.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import ar from '../../i18n/ar.js';
import en from '../../i18n/en.js';

const at = (path) => new URL(path, import.meta.url);
const under = (folder, kind) => readdirSync(at(folder), { recursive: true })
    .filter((name) => name.endsWith(kind))
    .map((name) => readFileSync(new URL(name, at(folder)), 'utf8')).join('\n');

const REPORTING = '../../../../app/Domain/Reporting/Definition/';

test('each register that has a report is one step from it on both clients, under the name the report has', () => {
    const catalogue = readFileSync(at(`${REPORTING}ReportCatalogue.php`), 'utf8');
    const registers = [...readFileSync(at(`${REPORTING}LegalReports.php`), 'utf8').matchAll(/const (\w+) = '(legal_\w+)';/g)];
    const [web, phone] = [under('./', '.vue') + under('../../pages/legal/', '.vue'), under('../../../../../mobile/lib/ui/screens/legal/', '.dart')];

    assert.equal(registers.length, 5);

    for (const [, constant, report] of registers) {
        const [, name, nameAr] = catalogue.match(new RegExp(`LegalReports::${constant},\\s+category: 'legal',\\s+label: '([^']+)',\\s+labelAr: '([^']+)'`));

        assert.ok(new RegExp(`<ReportLink [^>]*?report="${report}"|<LegalRegister\\s(?:=>|[^>])*?\\sreport="${report}"`).test(web), `no page of the web leads to ${report}`);
        assert.ok(new RegExp(`reportLine\\(\\s*context,\\s*'${report}'`).test(phone), `no page of the handset leads to ${report}`);
        assert.deepEqual([en.legal.frame.report[report], ar.legal.frame.report[report]], [name, nameAr]);
    }
});

/** The company being read keeps its books in the second Odoo company, and the first is chosen at the top. */
const duties = (who = {}) => openPage('/legal/status', {
    companies: [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }],
    selected: [1],
    ...who,
    answers: {
        '/legal/entities': legalEntities({ company_links: [{ id: 1, company_id: 2, company_name: 'Second Trading', link_state: 'verified' }] }),
        '/legal/status/1': statusReport({ rows: [dutyRow()] }), '/legal/status': everyEntity(),
        '/reports': { data: [], meta: {} }, '/reports/saved': { data: [] }, '/reports/schedules': { data: [] },
        '/analytics/metrics': { data: [], meta: {} }, '/ai/capabilities': { data: {} },
    },
});

test('the report opens on the company whose register was being read, and not on the one chosen at the top', async () => {
    const page = await duties();
    try {
        await page.click('Open the report “Legal duties and where they stand”');

        assert.equal(page.where().fullPath, '/reports?report=legal_duties');
        assert.deepEqual(page.companies(), [2]);
    } finally {
        page.close();
    }
});

test('nobody is led to a report centre that would turn them away', async () => {
    const page = await duties({ permissions: ['legal.view'] });
    try {
        assert.doesNotMatch(page.text(), /Open the report/);
    } finally {
        page.close();
    }
});
