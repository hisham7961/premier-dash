<script setup>
/* What stands in an account, each with the company it belongs to, and the saying of whose it is. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { SOURCE } from '../../../lib/enterprise/connecting.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhoseSource } from '../../../composables/useWhoseSource.js';

const props = defineProps({ sources: { type: Array, required: true }, bare: { type: Boolean, default: false }, /** The name of one that was given leads to its page. */ opens: { type: Boolean, default: false } });
const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.steps.${key}`, values);
const { dialog, give, takeBack } = useWhoseSource(() => emit('changed'));
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);

const rows = computed(() => props.sources.map((one) => ({
    key: one.id, one, name: one.name, to: props.opens && one.state === 'given' ? `/enterprise/integrations/sources/${one.id}` : undefined, tone: one.held_back_at ? 'warning' : SOURCE[one.state], state: one.held_back_at ? t('enterprise.center.account.heldBack') : inLanguage(locale.value, one.state_label, one.state_label_ar),
    about: [
        [inLanguage(locale.value, one.kind_label, one.kind_label_ar), one.currency, one.zone].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
        one.company ? asWritten(named(one.company)) : word('nobody'), inLanguage(locale.value, one.held_back_why, one.held_back_why_ar),
    ].filter(Boolean),
})));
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
