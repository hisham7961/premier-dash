<script setup>
/*
 * Who an employee is at a glance: its portrait, how it stands in one word, why it is held back, what it has in hand, and what its work has
 * held so far as a line for each measure. The three it works with grip into it on orchid. The page names it above.
 */
import { computed } from 'vue';
import LeadArea from '../../layout/LeadArea.vue';
import LevelNote from '../shared/LevelNote.vue';
import RecordOf from './RecordOf.vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import WhoLine from '../shared/WhoLine.vue';
import { STATES } from '../../../lib/workforce/states.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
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
const facts = computed(() => { const it = fared.data.value?.data.load; return it ? ['open', 'late', 'in_review', 'stuck'].filter((key) => key === 'open' || it[key] > 0).map((key) => ({ key, label: t(`workforce.people.load.${key}`), tone: ['late', 'stuck'].includes(key) ? 'danger' : undefined, metric: { value: it[key], state: 'ok' }, kind: 'count' })) : []; });
</script>

<template>
  <LeadArea class="head" :class="`head--${STATES.deployment[one.state]?.[0] ?? 'neutral'}`" form="step" :rows="[170, 170]" :label="inOneLine([inLocale(one, 'title', locale), inLocale(one.department, 'name', locale)], locale)" :statement="t(`workforce.parts.states.deployment.${one.state}`)" :facts="facts">
    <template #acts><span class="head__level"><LevelNote :level="one.level" short /></span></template>
    <div class="head__who">
      <WhoFace :who="whoOf({ ...one, kind: 'employee' })" :size="320" />
      <div class="head__says">
        <p v-if="about" class="head__about"><bdi>{{ about }}</bdi></p>
        <p v-for="line in notes" :key="line" class="head__note" dir="auto">{{ isolateFigures(line) }}</p>
        <RecordOf v-if="fared.data.value" :measures="fared.data.value.data.measures" />
      </div>
    </div>
    <template #beside="{ grips }">
      <Tile :title="word('withWhom')" hue="orchid" :grips="grips">
        <div class="head__with"><dl class="head__lines">
          <div v-for="line in lines" :key="line.key"><dt>{{ word(line.key) }}</dt><dd><WhoLine :who="line.who" :size="44" /></dd></div>
        </dl></div>
      </Tile>
    </template>
    <template v-if="$slots.acts" #others><Tile :title="word('more')"><slot name="acts" /></Tile></template>
  </LeadArea>
</template>

<style scoped>
.head--warning :deep(.area__figure) { color: var(--watch); }
.head--danger :deep(.area__figure) { color: var(--critical); }
.head__level { font-size: var(--type-1); color: var(--text-2); }
.head__who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-5); }
.head__says { display: grid; flex: 1 1 260px; gap: var(--space-3); min-width: 0; }
.head__about { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); white-space: pre-line; }
.head__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.head__says .record { margin-block-start: var(--space-3); }
.head__with { container-type: inline-size; }
.head__lines { display: grid; margin: 0; }
.head__lines > div { padding-block: var(--space-3); }
.head__lines > div:first-child { padding-block-start: 0; }
.head__lines > div + div { border-block-start: 1px solid var(--line); }
/* As wide as the page the three stand beside each other. */
@container (min-width: 700px) { .head__lines { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-5); } .head__lines > div + div { border: 0; } .head__lines > div { padding: 0; } }
.head__lines dt { margin-block-end: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.head__lines dd { margin: 0; }
/* The portrait is large, and the sign that it is an employee of the machine stays a sign beside it. */
.head__who > :deep(.face .face__mark svg) { inline-size: 32px; block-size: 32px; }
.head :deep(.area__figure) { font-size: var(--type-6); line-height: var(--leading-tight); }
@media (max-width: 1279px) { .head__who > :deep(.face) { inline-size: 220px !important; block-size: 220px !important; } }
@media (max-width: 640px) { .head__who { gap: var(--space-4); } .head__who > :deep(.face) { inline-size: 144px !important; block-size: 144px !important; } }
</style>
