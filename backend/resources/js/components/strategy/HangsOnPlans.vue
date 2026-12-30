<script setup>
/*
 * The plans a record led to, each with how far its work is, and the way to put it on another. For the page of
 * any record that can hang on a plan.
 */
import { computed } from 'vue';
import CenterRegion from './CenterRegion.vue';
import DecisionBar from './DecisionBar.vue';
import RowList from '../legal/RowList.vue';
import { asWritten } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../composables/useStrategyView.js';

const props = defineProps({
    /** The kind and the number of the record, as the plan knows it. */
    kind: { type: String, required: true },
    record: { type: Number, required: true },
    /** `PlanLinks::of()`. */
    plans: { type: Array, required: true },
    withheld: { type: Number, default: 0 },
    note: { type: String, default: null },
});
const emit = defineEmits(['done']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.plans.hangs.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const mayPrepare = computed(() => auth.can('strategy.prepare'));
const material = useStrategyResource((ask) => ask('/plan-material', { only: 'places' }), { ready: () => mayPrepare.value });
const places = computed(() => material.data.value?.data.places ?? []);

const rows = computed(() => props.plans.map((one) => ({
    key: one.link_id, one, name: one.plan, to: one.link,
    state: sentenceOf((one.stands ?? one.plan_state).label, locale.value), tone: { done: 'positive', held_up: 'warning', dropped: 'neutral', in_force: 'info', underway: 'info' }[(one.stands ?? one.plan_state).value] ?? 'neutral',
    about: [
        one.name ? `${t(`strategy.plans.items.${one.item}`)}: ${asWritten(one.name)}` : t('strategy.plans.links.goneItem'),
        one.stands && one.plan_state.value !== 'in_force' ? word('planIs', { state: sentenceOf(one.plan_state.label, locale.value) }) : null,
        one.stands?.on ? word('saidOn', { day: day(one.stands.on) }) : null,
        one.stands?.due_on && !['done', 'dropped'].includes(one.stands.value) ? word('dueOn', { day: day(one.stands.due_on) }) : null,
    ].filter(Boolean),
})));
/** Nothing hangs on a plan yet: one low piece with that sentence under its name and the one act beside it. */
const isBare = computed(() => props.plans.length === 0 && props.withheld === 0);
const acts = computed(() => (places.value.length === 0 ? [] : [{
    key: 'hang', label: word('add'), said: t('strategy.plans.form.linked'), fields: [
        { key: 'place', type: 'choice', label: t('strategy.plans.form.hangsOn'), required: true, options: places.value.map((one) => ({ value: `${one.plan_id}/${one.item}/${one.key}`, label: `${asWritten(one.plan)}: ${asWritten(one.name)}` })) },
        { key: 'because', type: 'text', wide: true, label: t('strategy.plans.form.linkBecause') },
    ],
}]));

function hang(_key, { place, because }) {
    const [plan, item, ...key] = place.split('/');

    return center.post(`/plans/${plan}/links`, { kind: props.kind, record_id: props.record, item, item_key: key.join('/'), role: 'led_to', because });
}
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="isBare ? word(mayPrepare && material.data.value && places.length === 0 ? 'noPlan' : 'none') : plans.length > 0 ? note : null" :withheld="withheld > 0">
    <template v-if="acts.length > 0" #actions><DecisionBar :acts="acts" :act="hang" @done="emit('done')" /></template>
    <RowList v-if="rows.length > 0" :rows="rows" />
  </CenterRegion>
</template>

<style scoped>
.hang { margin-top: var(--space-4); }
</style>
