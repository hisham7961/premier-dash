<script setup>
/*
 * What is measured of an employee and not drawn in the lead of its page: what was sent back or broke off, and what is not known yet, each reason
 * once with the names it holds for. The way to all of it stands under it. Where that is not open to this reader there is nothing here and nothing
 * said about it.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Untold from '../../ui/Untold.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { isDrawn, measured } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
const read = useWorkforceResource((ask) => ask(`/performance/${props.one.id}`));
const isThere = computed(() => !(read.state.value === 'forbidden' || read.error.value?.status === 404));
const measures = computed(() => read.data.value?.data.measures ?? []);
const noteOf = (one) => saidIn(one.why ?? one.state, locale.value);
const undrawn = computed(() => measures.value.filter((one) => !isDrawn(one)).map((one) => ({ key: one.key, label: inLocale(one, 'name', locale.value), value: measured(one, t, locale.value), note: noteOf(one) })));
const facts = computed(() => undrawn.value.filter(({ value }) => value !== null));
const untold = computed(() => [...Map.groupBy(undrawn.value.filter(({ value }) => value === null), ({ note }) => note || word('unknown'))].map(([why, ones]) => ({ why, names: ones.map(({ label }) => label) })));
/** What is said of those the lead draws, and what more than one of the others says, stands once under them. */
const once = computed(() => { const notes = facts.value.map(({ note }) => note); return [...new Set([...measures.value.filter(isDrawn).map(noteOf), ...notes.filter((note, at) => notes.indexOf(note) !== at)])].filter(Boolean); });
</script>

<template>
  <WorkforceRegion v-if="isThere" :title="word('performance')" :resource="read" :is-empty="(answer) => answer.data.measures.length === 0" :empty="word('performanceNone')">
    <dl v-if="facts.length > 0" class="measures"><div v-for="one in facts" :key="one.key"><dt>{{ one.label }}</dt><dd><strong>{{ isolateFigures(one.value) }}</strong><span v-if="one.note" :class="{ 'sr-only': once.includes(one.note) }">{{ one.note }}</span></dd></div></dl>
    <p v-for="note in once" :key="note" class="usual">{{ isolateFigures(note) }}</p>
    <Untold v-if="untold.length > 0" class="untold" :groups="untold" />
    <OpenableLink class="way" :to="`/workforce/performance/${one.id}`">{{ word('performanceAll') }}</OpenableLink>
  </WorkforceRegion>
</template>

<style scoped>
.measures { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 210px), 1fr)); gap: var(--space-5) var(--space-5); margin: 0; }
.measures dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.measures dd { display: grid; margin: 0; }
.measures strong { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.measures dd > span, .usual { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.usual { margin: var(--space-4) 0 0; }
.untold:not(:first-child) { margin-block-start: var(--space-5); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
</style>
