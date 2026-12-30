<script setup>
/* What the Chief of Staff took out of a request: what it is about, each part with where that is known from, and what was asked for and does not happen. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ plan: { type: Object, required: true }, /** Who decides is told by the drawing of the plan beside it. */ rest: { type: Boolean, default: false } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.understood.${key}`, values);
const text = (one) => inLocale(one, 'text', locale.value);
const day = (on) => formatDate(on, locale.value);

const facts = computed(() => {
    const { purpose, inputs, period, days, decides, model } = props.plan.understood;
    const between = (one) => word('between', { from: day(one.from), to: day(one.to) });
    const span = period ? (period.range ? t(`range.${period.range}`, {}, '') || null : between(period)) : null;
    // Which days a named time is, and where it is known from.
    const beside = [period?.range && days ? between(days) : null, props.plan.understood.period_from ? text(props.plan.understood.period_from) : null].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

    return [
        { key: 'purpose', label: word('purpose'), value: text(purpose) },
        ...inputs.map((one) => ({ key: one.key, label: word(`takes.${one.key}`), value: text(one), note: text(one.from) })),
        { key: 'period', label: word('period'), value: span, note: beside || null, sentence: true },
        { key: 'decides', label: word('decides'), value: purpose && !props.rest ? text(decides) : null, sentence: true },
        { key: 'by', label: word('by'), value: purpose ? text(props.plan.made_by) : null, note: model ? t('workforce.chief.ask.byModel', { model: asWritten(model) }) : null, sentence: true },
    ];
});
</script>

<template>
  <FactList :facts="facts" />
  <SaidLines v-if="plan.understood.outside.length > 0" class="outside" tone="danger" :title="word('outside')" :said="plan.understood.outside" />
</template>

<style scoped>
.outside { margin-block-start: var(--space-3); }
</style>
