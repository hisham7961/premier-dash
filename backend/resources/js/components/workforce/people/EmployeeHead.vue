<script setup>
/*
 * Who an employee is at a glance: its face, how it stands in one word, what it is and why it is held back, how good its
 * work was as a drawing, what it has in hand, and the three it works with. The page names it above.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import HowGood from '../shared/HowGood.vue';
import LeadTile from '../shared/LeadTile.vue';
import LevelNote from '../shared/LevelNote.vue';
import StateMark from '../shared/StateMark.vue';
import UiIcon from '../../UiIcon.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.employee.${key}`, values);
const lines = computed(() => ['manager', 'reviewer', 'responsible'].map((key) => ({ key, who: whoOf(props.one[key]) })));
const about = computed(() => inLocale(props.one, 'about', locale.value));
const days = computed(() => [
    props.one.from_on && word('from', { day: formatDate(props.one.from_on, locale.value) }), props.one.until_on && word('until', { day: formatDate(props.one.until_on, locale.value) }),
].filter(Boolean).join(' '));
const notes = computed(() => [
    inLocale(props.one, 'state_reason', locale.value), ...props.one.held_back.map((why) => saidIn(why, locale.value)),
    props.one.next_turn && `${word('nextTurn')} ${formatDateTime(props.one.next_turn, locale.value)}`, props.one.kind === 'shared' && word('shared'),
    props.one.assistant_of && `${word('assistantOf')} ${inLocale(props.one.assistant_of, 'name', locale.value)}`, days.value && `${word('days')} ${days.value}`,
].filter(Boolean));
/** How it fared is told to whoever may know it, and where it is closed nothing is said about it. */
const fared = useWorkforceResource((ask) => ask(`/performance/${props.one.id}`));
const load = computed(() => { const it = fared.data.value?.data.load; return it ? ['open', 'late', 'in_review', 'stuck'].filter((key) => key === 'open' || it[key] > 0).map((key) => ({ key, count: it[key] })) : []; });
</script>

<template>
  <div class="head">
    <LeadTile :who="whoOf({ ...one, kind: 'employee' })" :size="96" :over="[inLocale(one, 'title', locale), inLocale(one.department, 'name', locale)].filter(Boolean).join(locale === 'ar' ? '، ' : ', ')">
      <template #state><StateMark of="deployment" :state="one.state" /></template>
      <LevelNote :level="one.level" short />
      <p v-if="about" class="head__about"><bdi>{{ about }}</bdi></p>
      <p v-for="line in notes" :key="line">{{ isolateFigures(line) }}</p>
      <template v-if="$slots.acts" #acts><slot name="acts" /></template>
      <template v-if="fared.data.value" #figure>
        <dl class="head__load"><div v-for="part in load" :key="part.key" :class="{ 'is-late': ['late', 'stuck'].includes(part.key) }"><dt><UiIcon v-if="['late', 'stuck'].includes(part.key)" name="alert" :size="14" />{{ t(`workforce.people.load.${part.key}`) }}</dt><dd><FigureText :value="part.count" kind="count" /></dd></div></dl>
        <HowGood :measures="fared.data.value.data.measures" />
      </template>
    </LeadTile>
    <dl class="head__lines">
      <div v-for="line in lines" :key="line.key"><dt>{{ word(line.key) }}</dt><dd><WhoLine :who="line.who" :size="36" /></dd></div>
    </dl>
  </div>
</template>

<style scoped>
.head { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.head__about { white-space: pre-line; color: var(--text); }
.head__load { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0 0 var(--space-4); }
.head__load dt, .head__lines dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.head__load dd { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: 300; }
.head__load dt { display: flex; align-items: center; gap: var(--space-1); }
.head__load .is-late :is(dt, dd) { color: var(--watch); }
.head__lines { display: grid; align-content: start; gap: var(--space-4); margin: 0; padding: var(--space-5); border-radius: var(--corner-tile); background: var(--tile); }
.head__lines dt { margin-block-end: var(--space-1); }
.head__lines dd { margin: 0; }
@media (min-width: 640px) and (max-width: 1099px) { .head__lines { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (min-width: 1100px) { .head { grid-template-columns: minmax(0, 1fr) minmax(240px, 300px); } }
</style>
