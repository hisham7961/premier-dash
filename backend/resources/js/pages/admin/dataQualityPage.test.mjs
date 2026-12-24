/*
 * Tax that is one amount in the books and another by the approved rules, on the page of data quality:
 * each amount by its name, in the reader's language, and the way to the page that shows both.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { openPage } from '../../testing/openPage.mjs';

const READER = ['admin.view', 'admin.view_sync_health'];

/** One finding of the check, as the server writes it. The company and the place are made up. */
const finding = (over = {}) => ({
    check: 'tax_agreement', dataset: 'tax_figures', state: 'warning', severity: 'medium',
    title: {
        en: 'Invented Entity: the amounts of value added tax in Fixtureland do not agree for one period',
        ar: 'شركة تجريبية: مبالغ ضريبة القيمة المضافة في بلاد التجربة لا تتطابق في فترة واحدة',
    },
    detail: {
        en: 'January to March 2026: the books recorded \u206670.000 KWD\u2069 of tax on sales, and the approved rules work out to \u206660.000 KWD\u2069.',
        ar: 'يناير إلى مارس 2026: سجّلت الدفاتر ضريبة على المبيعات قدرها \u206670.000 KWD\u2069، وتُفضي القواعد المعتمدة إلى \u206660.000 KWD\u2069.',
    },
    company: 'First Trading', company_id: 1, connection: 'Main', connection_id: 1, affected_metrics: [], last_verified_at: null,
    evidence: {
        from: '2026-01-01', to: '2026-03-31', in_the_books: '70.000 KWD', by_the_rules: '60.000 KWD', apart: '10.000 KWD',
        periods_compared: 1, periods_apart: 1, periods_not_compared: 0,
    },
    remediation: { en: 'Open the comparison.', ar: 'افتح المقارنة.' },
    link: '/legal/tax-position/reconciliation?company=1&period=2026-Q1&entity=7',
    ...over,
});

const report = (group, row) => ({
    '/admin/data-quality': {
        data: {
            confirmed: [], warnings: [], unknowns: [], healthy: [], [group]: [row],
            counts: { confirmed: 0, warnings: 0, unknowns: 0, healthy: 0, [group]: 1 }, severities: {},
            methodology: { checks_run: 31, conditions_total: 31 }, scope: { companies: [{ id: 1, name: 'First Trading' }], connections: [] },
        },
        meta: {},
    },
    '/kpis/definitions': { data: [], meta: {} },
});

test('each of the amounts is named, and the finding opens the page that shows both', async () => {
    const page = await openPage('/admin/data-quality', { answers: report('warnings', finding()), permissions: [...READER, 'legal.view', 'tax.view_exposure'] });
    await page.click('Warnings (1)');

    for (const pair of ['In the books\n70.000 KWD', 'By the approved rules\n60.000 KWD', 'Difference\n10.000 KWD', 'Periods that differ\n1']) {
        assert.ok(page.text().includes(pair), `${pair}\n\nis not in\n\n${page.text()}`);
    }
    assert.match(page.text(), /Tax figures/);
    assert.ok(page.all('a').some((link) => link.props.href === finding().link), 'the finding leads nowhere');
    page.close();

    // Whoever may not open that page reads the finding all the same, and is shown no way to it.
    const without = await openPage('/admin/data-quality', { answers: report('warnings', finding()), permissions: READER });
    await without.click('Warnings (1)');
    assert.match(without.text(), /Difference\n10\.000 KWD/);
    assert.ok(!without.all('a').some((link) => link.props.href === finding().link));
    without.close();
});

test('it is told in Arabic, with every figure kept where it stands', async () => {
    const page = await openPage('/admin/data-quality', { answers: report('warnings', finding()), permissions: READER, locale: 'ar' });
    await page.click('تحذيرات (1)');

    for (const pair of ['في الدفاتر\n70.000 KWD', 'وفق القواعد المعتمدة\n60.000 KWD', 'الفرق\n10.000 KWD', 'الفترات المختلفة\n1']) {
        assert.ok(page.text().includes(pair), `${pair}\n\nis not in\n\n${page.text()}`);
    }
    assert.match(page.text(), /أرقام الضريبة/);
    assert.deepEqual(page.driftingFigures(), []);
    page.close();
});

test('what could not be compared stands among the unknown ones, with its reason', async () => {
    const page = await openPage('/admin/data-quality', {
        answers: report('unknowns', finding({
            state: 'unknown', severity: 'none',
            title: { en: 'Differences between the tax figures could not be checked', ar: 'تعذّر فحص الفروق بين أرقام الضريبة' },
            detail: { en: 'No approved rule states a rate of this tax for these days, so nothing was compared with the rules.', ar: 'لا تنص أي قاعدة معتمدة على نسبة لهذه الضريبة عن هذه الأيام.' },
            evidence: { from: '2026-01-01', to: '2026-03-31', periods_compared: 0, periods_not_compared: 1 },
        })),
        permissions: READER,
    });
    await page.click('Unknown (1)');

    assert.match(page.text(), /No approved rule states a rate of this tax for these days/);
    assert.ok(page.text().includes('Periods not compared\n1'));
    assert.doesNotMatch(page.text(), /In the books|By the approved rules/);
    page.close();
});

test('the page says as of when every record was gone through, and has it done again', async () => {
    const answers = report('warnings', finding());
    const worked = { at: '2026-06-20T08:00:00+00:00', changed_since: true, being_worked_out: false };
    answers['/admin/data-quality'].data.worked_out = worked;
    answers['POST /admin/data-quality/again'] = { data: {} };
    const page = await openPage('/admin/data-quality', { answers, permissions: READER });
    assert.match(page.text(), /Checks that go through every record: as of Jun 20/);
    assert.match(page.text(), /Records have changed since then/);

    answers['/admin/data-quality'].data.worked_out = { ...worked, being_worked_out: true };
    await page.click('Check again now');
    assert.match(page.text(), /Being checked now/);
    page.close();
});

test('the figures a finding spoils go by their names, in the language of the reader, and never by an id', async () => {
    const row = finding({
        affected_metrics: ['revenue', 'of_an_older_release'],
        affected_figures: [{ key: 'revenue', name: 'Revenue (orders)', name_ar: 'الإيراد (حسب أوامر البيع)' }],
    });

    for (const [locale, tab, name] of [['en', 'Warnings (1)', 'Revenue (orders)'], ['ar', 'تحذيرات (1)', 'الإيراد (حسب أوامر البيع)']]) {
        const page = await openPage('/admin/data-quality', { answers: report('warnings', row), permissions: READER, locale });
        await page.click(tab);
        assert.ok(page.text().includes(name), page.text());
        assert.doesNotMatch(page.text(), /\brevenue\b|of_an_older_release/);
        page.close();
    }
});
