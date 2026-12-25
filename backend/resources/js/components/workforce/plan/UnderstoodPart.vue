<script setup>
/* What the Chief of Staff took out of a request: what it is about, each part with where that is known from, and what was asked for and does not happen. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ plan: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.understood.${key}`, values);
const text = (one) => inLocale(one, 'text', locale.value);
const day = (on) => formatDate(on, locale.value);

const facts = computed(() => {
    const { purpose, inputs, period, decides, model } = props.plan.understood;
    const span = period === null ? null : period.range ? t(`range.${period.range}`, {}, '') || null : word('between', { from: day(period.from), to: day(period.to) });

    return [
        { key: 'purpose', label: word('purpose'), value: text(purpose) },
        ...inputs.map((one) => ({ key: one.key, label: word(`takes.${one.key}`), value: text(one), note: text(one.from) })),
        { key: 'period', label: word('period'), value: span, sentence: true },
        { key: 'decides', label: word('decides'), value: purpose ? text(decides) : null, sentence: true },
        { key: 'by', label: word('by'), value: purpose ? text(props.plan.made_by) : null, note: model ? t('workforce.chief.ask.byModel', { model: asWritten(model) }) : null, sentence: true },
    ];
});
</script>

<template>
  <FactList :facts="facts" />
  <SaidLines v-if="plan.understood.outside.length > 0" class="outside" tone="danger" :title="word('outside')" :said="plan.understood.outside" />
</template>

<style scoped>
.outside { margin-block-start: 14px; }
</style>
