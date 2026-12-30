/*
 * Recording that a product hurt somebody, opening a case to take it back, and giving somebody work
 * about either.
 *
 * The first two can start from a product or from a report, which then says what it is about, and both
 * end on the record that was made.
 */
import { useRouter } from 'vue-router';
import { legalWork, productFiles as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { calledApart } from '../../../lib/bilingual.js';
import { heldBy } from '../../../lib/holders.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

export const SOURCES = ['consumer', 'healthcare_professional', 'distributor', 'authority', 'other'];
export const SEVERITIES = ['not_known', 'not_serious', 'serious', 'life_threatening', 'fatal'];
const KINDS = ['recall', 'field_corrective_action'];

export function useCaseActs(dialog) {
    const { t } = useI18n();
    const choices = useChoices();
    const router = useRouter();

    const named = (values, prefix) => values.map((value) => ({ value, label: t(`${prefix}.${value}`) }));

    /** The product it is about, found by name. `product` is one already known, `{ id, name }`. */
    const productField = (product) => ({
        key: 'product_id',
        type: 'pick',
        label: t('legal.products.about'),
        required: true,
        options: product ? [{ value: product.id, label: product.name }] : [],
        start: product?.id ?? '',
        search: async (words) => (await api.products({ search: words, per_page: 20 })).data.map((row) => ({ value: row.id, label: row.name, note: row.reference })),
    });

    const recordReport = (product = null) => dialog.ask(async () => ({
        title: t('legal.products.reports.add'),
        body: t('legal.products.reports.addIntro'),
        size: 'lg',
        fields: [
            await choices.holder(),
            productField(product),
            { key: 'narrative', type: 'long', label: t('legal.products.reports.narrative'), required: true },
            { key: 'severity', type: 'choice', label: t('legal.products.reports.severity'), options: named(SEVERITIES, 'legal.products.reports.howSerious'), required: true },
            await choices.place({ label: t('legal.products.market'), required: true }),
            { key: 'reported_on', type: 'date', label: t('legal.products.reports.reported'), start: today(), required: true },
            { key: 'occurred_on', type: 'date', label: t('legal.products.reports.occurred') },
            { key: 'source', type: 'choice', label: t('legal.products.reports.source'), options: named(SOURCES, 'legal.products.reports.kindOfSource'), required: true },
            { key: 'batch', type: 'text', label: t('legal.products.one.batch') },
            { key: 'patient_description', type: 'long', label: t('legal.products.reports.patient') },
            { key: 'reporter_name', type: 'text', label: t('legal.products.reports.reporterName') },
            { key: 'reporter_contact', type: 'text', label: t('legal.products.reports.reporterContact') },
        ],
        send: heldBy((body) => api.recordReport(body)),
        after: ({ data }) => router.push(`/legal/products/reports/${data.id}`),
    }), 'report');

    /** `seen` is where the batch of `report` was seen lying and going out, said in the reason, which a person reads and mends. */
    const openRecall = ({ product = null, report = null, seen = null } = {}) => dialog.ask(async () => {
        const markets = await choices.place();

        return {
            title: t('legal.products.recalls.add'),
            body: t('legal.products.recalls.addIntro'),
            action: t('legal.products.recalls.addDo'),
            size: 'lg',
            fields: [
                await choices.holder(),
                productField(product),
                { key: 'title', type: 'text', label: t('legal.products.recalls.title'), required: true, wide: true },
                { key: 'reason', type: 'long', label: t('legal.products.recalls.reason'), required: true, start: seen ?? '' },
                { key: 'kind', type: 'choice', cards: true, label: t('legal.shared.kind'), options: named(KINDS, 'legal.products.recalls.kind').map((one) => ({ ...one, body: t(`legal.products.recalls.kindMeans.${one.value}`) })), required: true },
                { ...markets, key: 'jurisdiction_ids', type: 'several', label: t('legal.products.recalls.markets') },
                { key: 'batches', type: 'words', label: t('legal.products.recalls.batches'), options: report?.batch ? [{ value: report.batch, label: report.batch }] : [], start: report?.batch ? [report.batch] : [] },
            ],
            send: heldBy((body) => api.openRecall({ ...body, ...(report?.id ? { product_adverse_event_id: report.id } : {}) })),
            after: ({ data }) => router.push(`/legal/products/recalls/${data.id}`),
        };
    }, 'recall');

    /**
     * Something to do about one record, given to one of the people who can open it.
     *
     * @param {{ kind: string, record: object, send: (body: object) => Promise, held?: object, name?: string }} work
     *     `held` is what is proposed, and `name` the button that asks.
     */
    const giveWork = ({ kind, record, send, held = {}, name = 'task' }) => dialog.ask(async () => ({
        title: t('legal.products.recalls.addTask'),
        about: record.title ?? record.product,
        note: record.reference ?? null,
        fields: [
            { key: 'title', type: 'text', label: t('legal.products.recalls.task'), required: true, wide: true },
            { key: 'detail', type: 'long', label: t('legal.products.recalls.detail') },
            {
                key: 'responsible_user_id', type: 'choice', label: t('legal.products.recalls.responsible'), hint: t('legal.products.recalls.responsibleHint'), required: true,
                options: (await legalWork.holders({ kind, entity: record.legal_entity_id, company: record.company_id })).data.map((person) => ({ value: person.id, label: calledApart(person) })),
            },
            { key: 'target_on', type: 'date', label: t('legal.products.recalls.dueOn') },
        ],
        held,
        send,
    }), name);

    return { recordReport, openRecall, giveWork };
}
