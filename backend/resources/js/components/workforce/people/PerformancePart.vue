<script setup>
/*
 * How good the work of an employee was where somebody checked it, as the page of its performance tells it. Where that
 * is not open to this reader there is nothing here and nothing said about it.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { measured } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
const read = useWorkforceResource((ask) => ask(`/performance/${props.one.id}`));
const isThere = computed(() => !(read.state.value === 'forbidden' || read.error.value?.status === 404));
const facts = computed(() => (read.data.value?.data.measures ?? []).map((one) => ({
    key: one.key, label: inLocale(one, 'name', locale.value), value: measured(one, t, locale.value) ?? word('unknown'), isKnown: measured(one, t, locale.value) !== null, note: saidIn(one.why ?? one.state, locale.value),
})));
/** What is said of most of them stands once under them. */
const usual = computed(() => { const [most] = [...Map.groupBy(facts.value.filter(({ note }) => note), ({ note }) => note)].sort(([, one], [, other]) => other.length - one.length); return most && most[1].length > 3 ? most[0] : null; });
</script>

<template>
  <WorkforceRegion v-if="isThere" :title="word('performance')" :resource="read" :is-empty="(answer) => answer.data.measures.length === 0" :empty="word('performanceNone')">
    <dl class="measures"><div v-for="one in facts" :key="one.key"><dt>{{ one.label }}</dt><dd><strong :class="{ 'is-unknown': !one.isKnown }">{{ isolateFigures(one.value) }}</strong><span v-if="one.note" :class="{ 'sr-only': one.note === usual }">{{ one.note }}</span></dd></div></dl>
    <p v-if="usual" class="usual">{{ usual }}</p>
    <OpenableLink class="way" :to="`/workforce/performance/${one.id}`">{{ word('performanceAll') }}</OpenableLink>
  </WorkforceRegion>
</template>

<style scoped>
.measures { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 210px), 1fr)); gap: var(--space-5) var(--space-5); margin: 0; }
.measures dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.measures dd { display: grid; margin: 0; }
.measures strong { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.measures .is-unknown { font-size: var(--type-2); line-height: var(--leading-read); font-weight: var(--weight-word); color: var(--text-2); }
.measures dd > span, .usual { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.usual { margin: var(--space-4) 0 0; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
</style>
