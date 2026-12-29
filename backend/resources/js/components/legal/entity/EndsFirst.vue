<script setup>
/*
 * What runs out first of what a company holds, with the weight of a figure, and under it every other day on which something ends,
 * along the days. What has passed and still stands on record leads, because nothing presses more.
 *
 *     <EndsFirst :things="endingOf(facts, registrations, words)" :grips="grips" />
 */
import { computed } from 'vue';
import DayLead from '../DayLead.vue';
import DayLine from '../../DayLine.vue';
import { daysTo } from '../../../lib/entityWords.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, name, about?, on, to? }`, in any order. */
    things: { type: Array, required: true },
    grips: { type: Object, default: undefined },
    label: { type: String, default: null },
    /** Where nothing has a day. */
    none: { type: Object, default: null },
});

const { t, tn } = useI18n();
const dated = computed(() => props.things.map((one) => ({ ...one, days: daysTo(one.on, today()) })).sort((a, b) => a.days - b.days));
const first = computed(() => dated.value[0] ?? null);
const write = (days) => (days === 0 ? t('legal.record.endsToday') : tn(days > 0 ? 'legal.frame.dueIn' : 'legal.frame.dueAgo', Math.abs(days)));
</script>

<template>
  <DayLead v-if="first" :label="label ?? t('legal.folder.endsFirst')" :on="first.on" :title="first.name" :to="first.to" :lines="[first.about]" :grips="grips">
    <slot />
    <template #drawing><DayLine :items="dated" :label="label ?? t('legal.folder.endsFirst')" :today="t('legal.folder.today')" :write="write" :height="236" /></template>
  </DayLead>
  <DayLead v-else :label="label ?? t('legal.folder.endsFirst')" :statement="none?.statement ?? t('legal.folder.noEnd')" :lines="[none?.body ?? t('legal.folder.noEndBody')]" :grips="grips"><slot /></DayLead>
</template>
