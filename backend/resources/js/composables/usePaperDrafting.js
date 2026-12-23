/*
 * The forms the papers of a group are written in: a new version of its structure, policy or accounts,
 * a policy put right, and an entry of the group. `may` and what governs come from the group itself.
 */
import { useRouter } from 'vue-router';
import { consolidation as api } from '../api/endpoints.js';
import { choicesOf, companyOptions, GOVERNS, PAPER_PAGES, structureToBeginWith } from '../lib/consolidation.js';
import { formatDate, formatNumber } from '../lib/format.js';
import { inLocale } from '../lib/bilingual.js';
import { today } from '../lib/legalRisk.js';
import { useDialog } from './useDialog.js';
import { useGroup } from './useGroup.js';
import { useI18n } from '../i18n/index.js';

/** The first day of the year, which is where a version most often begins. */
const yearBegins = () => `${today().slice(0, 4)}-01-01`;

export function usePaperDrafting(changed = () => {}) {
    const { t, locale } = useI18n();
    const { id, group, reload } = useGroup();
    const router = useRouter();
    const dialog = useDialog(changed);
    const word = (key, params) => t(`consolidation.drafting.${key}`, params);
    const number = (n) => formatNumber(n, { locale: locale.value });

    const open = (kind) => ({ data }) => {
        reload();
        router.push({ name: PAPER_PAGES[kind], params: { group: id.value, paper: data.id } });
    };
    /** The version in force, whole, or null where there is none yet. */
    const governing = async (kind) => {
        const paper = group.value.governs[GOVERNS[kind]];

        return paper ? (await api.paper(id.value, kind, paper.id)).data : null;
    };
    const from = () => ({ key: 'effective_from', type: 'date', label: word('from'), hint: word('fromHint'), required: true, start: yearBegins() });
    const note = () => ({ key: 'note', type: 'long', label: word('note'), hint: word('noteHint') });

    const policyFields = (options) => {
        const choice = (key, list, more = {}) => ({ key, type: 'choice', label: t(`consolidation.policy.${key}`), required: true, wide: true, options: choicesOf(list, locale.value), ...more });

        return [
            from(),
            { key: 'currency_code', type: 'choice', label: t('consolidation.policy.currency'), required: true, options: options.currencies.map((code) => ({ value: code, label: code })) },
            choice('flows_rate', options.flows_rates, { hint: word('flowsHint') }),
            choice('equity_rate', options.equity_rates, { hint: word('equityHint') }),
            choice('rate_source', options.rate_sources),
            { key: 'rate_company_id', type: 'choice', label: word('rateCompany'), required: true, wide: true, options: companyOptions(group.value.companies, t), when: ({ rate_source: source }) => source === 'company' },
            choice('period_alignment', options.period_alignments),
            choice('minority_method', options.minority_methods, { required: false, hint: word('minorityHint') }),
            note(),
        ];
    };
    const policyHeld = (policy) => (policy ? {
        currency_code: policy.currency, flows_rate: policy.flows_rate?.code, equity_rate: policy.equity_rate?.code, rate_source: policy.rate_source?.code,
        rate_company_id: policy.rate_company?.id, period_alignment: policy.period_alignment?.code,
        // `none` says that nothing was stated. It is none of the choices, and is refused if it goes back.
        minority_method: policy.minority_method?.code === 'none' ? null : policy.minority_method?.code,
    } : {});
    const policySent = (body) => ({ ...body, ...(body.rate_company_id ? { rate_company_id: Number(body.rate_company_id) } : {}) });

    const NEW = {
        async structures() {
            const current = await governing('structures');

            return {
                body: word(current ? 'structureFrom' : 'structureFirst'),
                fields: [from(), note()],
                send: (body) => api.draft(id.value, 'structures', { ...structureToBeginWith(current, group.value.head), ...body }),
            };
        },
        async policies() {
            const [{ data: options }, current] = await Promise.all([api.options(), governing('policies')]);

            return {
                body: word(current ? 'policyFrom' : 'policyFirst'),
                size: 'lg',
                held: policyHeld(current),
                fields: policyFields(options),
                send: (body) => api.draft(id.value, 'policies', policySent(body)),
            };
        },
        async charts() {
            const [{ data: options }, { data: versions }] = await Promise.all([api.options(), api.papers(id.value, 'charts', {})]);
            const earlier = versions.filter(({ status }) => status.code !== 'discarded');
            const starts = options.starts.filter(({ code }) => code !== 'version' || earlier.length > 0);
            const current = group.value.governs.chart;

            return {
                body: word('chartNew'),
                held: { start: current ? 'version' : 'types', from_id: current?.id },
                fields: [
                    { key: 'start', type: 'choice', label: word('start'), hint: word('startHint'), required: true, wide: true, options: choicesOf(starts, locale.value) },
                    { key: 'from_id', type: 'choice', label: word('fromVersion'), required: true, wide: true, options: earlier.map((one) => ({ value: one.id, label: word('versionLine', { n: number(one.number), from: formatDate(one.effective_from, locale.value) }) })), when: ({ start }) => start === 'version' },
                    from(), note(),
                ],
                send: ({ from_id: version, ...body }) => api.draft(id.value, 'charts', { ...body, ...(version ? { from_id: Number(version) } : {}) }),
            };
        },
    };

    /** A new version of one of the three that are in force from a day on. */
    const draftVersion = (kind) => dialog.ask(async () => ({
        title: word(`new.${kind}`), action: word('begin'), said: word('begun'), after: open(kind), ...await NEW[kind](),
    }), kind);

    const changePolicy = (policy) => dialog.ask(async () => {
        const { data: options } = await api.options();

        return {
            title: word('changePolicy'),
            action: t('app.save'),
            size: 'lg',
            held: { ...policyHeld(policy), effective_from: policy.effective_from, note: policy.note },
            fields: policyFields(options),
            send: (body) => api.change(id.value, 'policies', policy.id, policySent(body)),
        };
    }, 'policy');

    /** From when a structure or a list of accounts is to be in force. The rest of it is written on the page. */
    const changeDay = (kind, paper, whole) => dialog.ask({
        title: word('changeDay'),
        action: t('app.save'),
        held: { effective_from: paper.effective_from, note: paper.note },
        fields: [from(), note()],
        send: (body) => api.change(id.value, kind, paper.id, { ...whole, ...body }),
    }, 'day');

    const why = () => [
        { key: 'reason', type: 'long', label: word('reason'), hint: word('reasonHint'), required: true },
        { key: 'evidence', type: 'long', label: word('evidence'), hint: word('evidenceHint'), required: true },
    ];

    async function entryForm(entry) {
        const [{ data: options }, { data: chart }] = await Promise.all([api.options(), api.paper(id.value, 'charts', group.value.governs.chart.id)]);
        const accounts = chart.accounts.map((account) => ({ value: account.code, label: `${account.code} ${inLocale(account, 'name', locale.value)}` }));
        const amount = (metric) => metric?.meta?.exact ?? metric?.value ?? undefined;

        return {
            size: 'lg',
            held: entry ? {
                kind: entry.kind.code, effective_on: entry.effective_from, reason: entry.reason, evidence: entry.evidence,
                lines: entry.lines.map((line) => ({ account_code: line.account_code, company_id: line.company?.id, debit: amount(line.debit), credit: amount(line.credit), description: line.description })),
            } : { lines: [{}, {}] },
            fields: [
                { key: 'kind', type: 'choice', label: word('entryKind'), required: true, wide: true, options: choicesOf(options.entry_kinds, locale.value) },
                { key: 'effective_on', type: 'date', label: word('entryOn'), hint: word('entryOnHint'), required: true },
                { key: 'lines', type: 'rows', label: word('lines'), hint: word('linesHint'), add: word('addLine'), required: true, of: [
                    { key: 'account_code', type: 'choice', label: word('account'), required: true, wide: true, options: accounts },
                    { key: 'debit', type: 'number', label: word('debit') },
                    { key: 'credit', type: 'number', label: word('credit') },
                    { key: 'company_id', type: 'choice', label: word('forCompany'), hint: word('forCompanyHint'), options: companyOptions(group.value.companies, t) },
                    { key: 'description', type: 'text', label: word('description') },
                ] },
                ...why(),
            ],
        };
    }
    const entrySent = (body) => ({ ...body, lines: (body.lines ?? []).map((line) => ({ ...line, ...(line.company_id ? { company_id: Number(line.company_id) } : {}) })) });

    const draftEntry = () => dialog.ask(async () => ({
        title: word('new.entries'), action: word('saveEntry'), body: word('entryBody'), said: word('begun'), after: open('entries'),
        ...await entryForm(null),
        send: (body) => api.draft(id.value, 'entries', entrySent(body)),
    }), 'entries');

    const changeEntry = (entry) => dialog.ask(async () => (entry.reverses ? {
        title: word('changeEntry'),
        action: t('app.save'),
        body: word('reversalBody'),
        held: { effective_on: entry.effective_from, reason: entry.reason, evidence: entry.evidence },
        fields: [{ key: 'effective_on', type: 'date', label: word('entryOn'), required: true }, ...why()],
        send: (body) => api.change(id.value, 'entries', entry.id, body),
    } : {
        title: word('changeEntry'),
        action: t('app.save'),
        ...await entryForm(entry),
        send: (body) => api.change(id.value, 'entries', entry.id, entrySent(body)),
    }), 'entry');

    /** An approved entry stays as it is. What takes it back is another, turned round, that is approved in its turn. */
    const reverseEntry = (entry) => dialog.ask({
        title: word('reverse', { n: number(entry.number) }),
        action: word('reverseAction'),
        body: word('reversalBody'),
        held: { effective_on: today() },
        fields: [{ key: 'effective_on', type: 'date', label: word('entryOn'), required: true }, ...why()],
        send: (body) => api.reverse(id.value, entry.id, body),
        said: word('begun'),
        after: open('entries'),
    }, 'reverse');

    return { dialog, draftVersion, changePolicy, changeDay, draftEntry, changeEntry, reverseEntry };
}
