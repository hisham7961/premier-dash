/* What can be recorded about what a business does and which countries it deals with. */
import { industries as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useDatedRecordActs } from '../../../composables/useDatedRecordActs.js';
import { inLocale } from '../../../lib/bilingual.js';
import { choices as listed } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

/**
 * @param {ReturnType<typeof import('../../../composables/useDialog.js').useDialog>} dialog
 * @param {import('vue').Ref<number|null>} entity
 * @param {import('vue').Ref<object[]>} onTheList the activities the platform knows by name
 */
export function useIndustryActs(dialog, entity, onTheList) {
    const { t, locale } = useI18n();
    const choices = useChoices();
    const dated = useDatedRecordActs(dialog);

    const since = () => ({ key: 'effective_from', type: 'date', label: t('legal.industries.form.since'), required: true });
    const against = () => ({ key: 'checked_against', type: 'text', label: t('legal.industries.form.against'), hint: t('legal.industries.form.againstHint'), wide: true });
    const licensed = ({ kind }) => kind === 'licensed_activity';

    /** An activity is named by its row, a place by its own words. */
    const named = ({ of, says }) => (of ? [of, says] : [says]);

    return {
        /** @param {object} held what is known already: an activity's code, or the words of a licence */
        activity: (held = {}) => dialog.ask({
            title: t('legal.industries.form.recordTitle'),
            body: t('legal.industries.form.recordIntro'),
            held,
            fields: [
                { key: 'kind', type: 'choice', label: t('legal.industries.form.which'), options: listed(['licensed_activity', 'actual_activity'], t, 'legal.industries.form.kind'), required: true },
                { key: 'code', type: 'choice', label: t('legal.industries.form.activity'), hint: t('legal.industries.form.activityHint'), options: onTheList.value.map((one) => ({ value: one.code, label: inLocale(one, 'label', locale.value) })), required: true },
                { key: 'label', type: 'text', label: t('legal.industries.form.asWritten'), when: licensed },
                { key: 'classification', type: 'text', label: t('legal.industries.form.classification'), when: licensed },
                { key: 'authority', type: 'text', label: t('legal.industries.form.issuer'), when: licensed },
                since(),
                against(),
            ],
            send: (body) => api.record(entity.value, body),
            said: t('legal.industries.form.recorded'),
        }),

        place: () => dialog.ask({
            title: t('legal.industries.form.placeTitle'),
            fields: [
                choices.country({ key: 'country', required: true }),
                { key: 'kind', type: 'choice', label: t('legal.industries.form.which'), options: listed(['market', 'customer_country', 'supplier_country'], t, 'legal.industries.form.placeKind'), required: true },
                since(),
                against(),
            ],
            send: (body) => api.record(entity.value, body),
            said: t('legal.industries.form.recorded'),
        }),

        confirm: (fact) => dated.confirm((body) => api.confirm(entity.value, fact.id, body), ...named(fact)),
        end: (fact) => dated.end((body) => api.end(entity.value, fact.id, body), ...named(fact)),
    };
}
