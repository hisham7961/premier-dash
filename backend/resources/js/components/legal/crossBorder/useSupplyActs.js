/* What can be recorded about a supply, a transfer of data or a product's kind. */
import { crossBorder as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useDatedRecordActs } from '../../../composables/useDatedRecordActs.js';
import { useUiStore } from '../../../stores/ui.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { choices as listed, today } from '../../../lib/legalRisk.js';
import { DATA_CATEGORIES, SUPPLY_KINDS, routeText } from '../../../lib/crossBorder.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

/**
 * @param {ReturnType<typeof import('../../../composables/useDialog.js').useDialog>} dialog
 * @param {import('vue').Ref<number|null>} entity
 */
export function useSupplyActs(dialog, entity) {
    const { t, locale } = useI18n();
    const choices = useChoices();
    const dated = useDatedRecordActs(dialog);

    const kind = (more = {}) => ({ key: 'supply_kind', type: 'choice', label: t('legal.crossBorder.field.supply_kind'), options: listed(SUPPLY_KINDS, t, 'legal.crossBorder.moves'), ...more });
    const country = (key, more = {}) => choices.country({ key, label: t(`legal.crossBorder.field.${key}`), ...more });
    const against = () => ({ key: 'checked_against', type: 'text', label: t('legal.shared.checkedAgainst'), hint: t('legal.industries.form.againstHint'), wide: true });
    const isSupply = ({ record_kind: record }) => record !== 'data_transfer';

    /* What a person holds of a record already: only what somebody recorded, never what the books suggest. */
    const heldOf = (values) => Object.fromEntries((values ?? [])
        .filter(({ value, source }) => value !== null && source?.table === 'cross_border_facts')
        .map(({ field, value }) => [field, value]));

    return {
        /** @param {object} supply the answer about one document; what people recorded is where the form starts */
        describe: (supply) => dialog.ask({
            title: t(supply.description ? 'legal.crossBorder.supply.correct' : 'legal.crossBorder.supply.describe'),
            about: supply.document.name,
            note: inOneLine([supply.document.counterparty, formatDate(supply.document.date, locale.value), routeText(supply.countries, { t, locale: locale.value })], locale.value),
            body: t('legal.crossBorder.supply.describeIntro'),
            size: 'lg',
            held: heldOf(supply.values),
            // What moved and from where to where settles a direction; whose it was and where it lay is asked after it.
            fields: [
                kind(),
                country('dispatch_country'),
                country('destination_country'),
                { key: 'customer_is_a_business', type: 'yes_no', label: t('legal.crossBorder.field.customer_is_a_business') },
                country('supplier_country'),
                country('customer_country'),
                country('storage_country'),
                against(),
            ],
            send: (body) => api.describe(entity.value, supply.id, body),
        }),

        describeClass: (held = {}, replaces = null) => dialog.ask({
            title: t('legal.crossBorder.supply.describeClass'),
            about: replaces ? held.transaction_class : null,
            body: t('legal.crossBorder.supply.classesNote'),
            size: 'lg',
            held: { effective_from: today(), ...held },
            fields: [
                { key: 'record_kind', type: 'choice', label: t('legal.crossBorder.supply.recordKind'), options: listed(['data_transfer', 'supply'], t, 'legal.crossBorder.supply.kindOf'), required: true },
                { key: 'transaction_class', type: 'text', label: t('legal.crossBorder.supply.name'), required: true },
                { key: 'data_category', type: 'choice', label: t('legal.crossBorder.field.data_category'), options: listed(DATA_CATEGORIES, t, 'legal.crossBorder.data'), when: (values) => !isSupply(values) },
                kind({ when: isSupply }),
                country('dispatch_country'),
                country('destination_country'),
                country('storage_country'),
                { key: 'customer_is_a_business', type: 'yes_no', label: t('legal.crossBorder.field.customer_is_a_business'), when: isSupply },
                country('supplier_country', { when: isSupply }),
                country('customer_country', { when: isSupply }),
                { key: 'effective_from', type: 'date', label: t('legal.crossBorder.supply.since'), required: true },
                against(),
            ],
            send: (body) => api.recordClass(entity.value, { ...body, ...(replaces ? { replaces_id: replaces } : {}) }),
        }),

        confirm: (record) => dated.confirm((body) => api.confirmRecord(entity.value, record.id, body), record.says),
        end: (record) => dated.end((body) => api.endRecord(entity.value, record.id, body), record.says),
        refuse: (record) => dated.refuse(record, (body) => api.endRecord(entity.value, record.id, body), record.says),

        /** @param {object} product `{ product_id, name, classification }` */
        classify: (product) => dialog.ask({
            title: t('legal.crossBorder.kinds.classifyTitle'),
            about: product.name,
            held: { effective_from: today(), kind: product.classification?.kind ?? '', basis: product.classification?.basis ?? '' },
            fields: [
                { ...kind({ required: true }), key: 'kind', label: t('legal.crossBorder.kinds.forTax') },
                { key: 'effective_from', type: 'date', label: t('legal.crossBorder.supply.since'), required: true },
                { key: 'basis', type: 'long', label: t('legal.crossBorder.kinds.restsOn'), hint: t('legal.crossBorder.kinds.classifyIntro'), required: true },
                choices.acceptedText({ wide: true }),
                against(),
            ],
            send: (body) => api.classify(entity.value, { ...body, product_id: product.product_id }),
        }),

        confirmKind: (classification, name) => dated.confirm((body) => api.confirmClassification(entity.value, classification.id, body), name),

        /** Put the approved rules to one document or kind again, and say what came of it. */
        ask: async (about, id, after) => {
            const ui = useUiStore();
            try {
                await api.ask(entity.value, about, id);
                ui.toast(t('legal.crossBorder.answer.asked'), 'positive');
                await after();
            } catch (error) {
                ui.toast(refusalsOf(error, t, locale.value)[0], 'danger');
            }
        },
    };
}
