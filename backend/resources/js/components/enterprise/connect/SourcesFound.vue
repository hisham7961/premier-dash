<script setup>
/* What stands in an account, each with the company it belongs to, and the saying of whose it is. */
import { formatDate } from '../../../lib/format.js';
import { computed, ref } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { SOURCE, ZONES } from '../../../lib/enterprise/connecting.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi } from '../../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../../stores/enterprise.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({ sources: { type: Array, required: true }, bare: { type: Boolean, default: false } });
const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.steps.${key}`, values);
const api = useEnterpriseApi();
const store = useEnterpriseStore();
const dialog = useDialog(() => emit('changed'));
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
/** The one before stood by the same number: said once, it can be told apart in the same form. */
const alike = ref([]);
const ended = computed(() => alike.value.filter(({ ended_at: at }) => at));
const ANOTHER = 'another';

const rows = computed(() => props.sources.map((one) => ({
    key: one.id, one, name: one.name, tone: one.held_back_at ? 'warning' : SOURCE[one.state], state: one.held_back_at ? t('enterprise.center.account.heldBack') : inLanguage(locale.value, one.state_label, one.state_label_ar),
    about: [
        [inLanguage(locale.value, one.kind_label, one.kind_label_ar), one.currency, one.zone].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
        one.company ? asWritten(named(one.company)) : word('nobody'), inLanguage(locale.value, one.held_back_why, one.held_back_why_ar),
    ].filter(Boolean),
})));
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
    title: word('takeBackTitle', { source: one.name }), body: word('takeBackSays', { company: named(one.company) }), action: word('takeBack'), danger: true, fields: [], send: () => api.delete(`/sources/${one.id}/company`),
});
</script>

<template>
  <div>
    <NothingYet v-if="rows.length === 0" :text="t('enterprise.center.account.sourceNone')" />
    <RowList v-else :rows="rows" :bare="bare">
      <template #acts="{ row }">
        <UiButton v-if="row.one.may.includes('give')" size="sm" :variant="row.one.state === 'given' ? 'ghost' : 'primary'" @click="give(row.one)">{{ row.one.state === 'given' ? t('enterprise.center.account.act.change') : word('give') }}</UiButton>
        <UiButton v-if="row.one.may.includes('take_back')" size="sm" variant="ghost" @click="takeBack(row.one)">{{ word('takeBack') }}</UiButton>
      </template>
    </RowList>
    <LegalDialog :dialog="dialog" />
  </div>
</template>
