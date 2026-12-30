/*
 * Whose a source of an account is: the form that says it, and the one that takes it back. Both stand on the page of an account
 * beside the days of the source, in the list of what was found in it, and in the step of connecting that asks for it.
 */
import { computed, ref } from 'vue';
import { ZONES } from '../lib/enterprise/connecting.js';
import { formatDate } from '../lib/format.js';
import { inLanguage } from '../lib/legalWords.js';
import { inLocale } from '../lib/bilingual.js';
import { useDialog } from './useDialog.js';
import { useEnterpriseApi } from './useEnterpriseView.js';
import { useEnterpriseStore } from '../stores/enterprise.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

/** @param {(answer: object) => unknown} changed after one was given or taken back */
export function useWhoseSource(changed) {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.center.steps.${key}`, values);
    const api = useEnterpriseApi();
    const store = useEnterpriseStore();
    const dialog = useDialog(changed);
    const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
    /** The one before stood by the same number: said once, it can be told apart in the same form. */
    const alike = ref([]);
    const ended = computed(() => alike.value.filter(({ ended_at: at }) => at));
    const ANOTHER = 'another';

    const companies = computed(() => store.companies.filter(({ closed }) => !closed).map((one) => ({ value: String(one.id), label: inLocale(one, 'name', locale.value) })));

    const give = (one) => {
        alike.value = [];
        dialog.ask({
            title: word('whoseTitle', { source: one.name }), action: word('give'),
            get fields() {
                return [
                    { key: 'company_id', type: 'choice', label: word('company'), required: true, options: companies.value, wide: true },
                    { key: 'zone', type: 'text', label: word('zone'), hint: word('zoneHint'), required: true, options: ZONES() },
                    { key: 'currency', type: 'text', label: word('currency'), hint: word('currencyHint') },
                    // One whose account is over goes on where it stopped, so that nothing of it is counted twice.
                    { key: 'before', type: 'choice', label: word('whichBefore'), required: true, wide: true, when: () => ended.value.length > 0, options: [
                        ...ended.value.map(({ id, name, ended_at: at }) => ({ value: String(id), label: word('sameAs', { source: name, day: formatDate(at, locale.value) }) })), { value: ANOTHER, label: word('another') },
                    ] },
                    { key: 'is_another', type: 'yes_no', label: word('isAnother'), wide: true, when: () => alike.value.length > ended.value.length, hint: `${word('alike')}: ${alike.value.map(({ name }) => name).join(', ')}` },
                ];
            },
            held: { company_id: String(one.company?.id ?? store.company?.id ?? ''), zone: one.zone ?? 'Asia/Kuwait', currency: one.currency ?? '' },
            send: async ({ before, ...body }) => {
                try {
                    const answer = await api.put(`/sources/${one.id}/company`, { ...body, company_id: Number(body.company_id), currency: body.currency || null, is_another: body.is_another === true || before === ANOTHER, ...(before && before !== ANOTHER ? { goes_on_from: Number(before) } : {}) });
                    useUiStore().toast(word('given', { company: named(answer.data.company) }), 'success');

                    return answer;
                } catch (error) {
                    alike.value = error.payload?.sources ?? [];
                    throw error;
                }
            },
        });
    };
    const takeBack = (one) => dialog.ask({
        title: word('takeBackTitle', { source: one.name }), about: named(one.company), body: word('takeBackSays', { company: named(one.company) }), action: word('takeBack'), danger: true, fields: [], send: () => api.delete(`/sources/${one.id}/company`),
    });

    return { dialog, give, takeBack };
}
