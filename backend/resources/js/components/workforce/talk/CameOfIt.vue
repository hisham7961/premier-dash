<script setup>
/*
 * What came of a meeting, as the piece that grips into its table: for one that ended the short telling of it and what of that is the reader's; for one that runs
 * how much stands in its minutes by now, with the last of each in its own words, and what is kept of it; for one that is still to come what it will speak of.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import InShort from './InShort.vue';
import Tile from '../../layout/Tile.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatList } from '../../../lib/format.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    meeting: { type: Object, required: true },
    /** `[{ kind, points }]`, the parts of the minutes in their order. */
    parts: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key) => t(`workforce.talk.meeting.${key}`);
/** A question before its answer, and of all of them the last that was said. */
const lastOf = (points) => { const one = points.find(({ state }) => state === 'open') ?? points.at(-1); return { by: one.by, words: one.words ?? (one.found ? saidIn(one.found, locale.value) : null) }; };
const isAhead = computed(() => !['open', 'ended'].includes(props.meeting.state));
const held = computed(() => props.parts.filter(({ points }) => points.length > 0));
const none = computed(() => formatList(props.parts.filter(({ points }) => points.length === 0).map(({ kind }) => word(`parts.${kind}`)), locale.value));
</script>

<template>
  <Tile hue="teal" :title="word(isAhead ? 'parts.agenda' : meeting.in_short ? 'parts.short' : 'parts.soFar')" :grips="grips">
    <ol v-if="isAhead" class="came__agenda"><li v-for="(line, i) in meeting.agenda" :key="i"><bdi>{{ line }}</bdi></li></ol>
    <InShort v-else-if="meeting.in_short" :short="meeting.in_short" />
    <ul v-else class="came__tally">
      <li v-for="one in held" :key="one.kind">
        <strong class="big"><FigureText :value="one.points.length" kind="count" /></strong>
        <div><span>{{ word(`parts.${one.kind}`) }}</span><template v-for="last in [lastOf(one.points)]" :key="one.kind"><p v-if="last.words"><bdi>{{ last.words }}</bdi></p><WhoLine v-if="last.by?.being" :who="last.by" :size="32" /></template></div>
      </li>
    </ul>
    <p v-if="!isAhead && !meeting.in_short && held.length > 0 && none" class="came__none">{{ word('parts.empty') }}: {{ none }}</p>
    <p v-if="!isAhead && !meeting.in_short && held.length === 0" class="came__none">{{ word('none.recordYet') }}</p>
    <div v-if="$slots.default" class="came__kept"><slot /></div>
  </Tile>
</template>

<style scoped>
.came__agenda { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; counter-reset: came; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.came__agenda li { display: flex; align-items: baseline; gap: var(--space-4); counter-increment: came; }
.came__agenda li::before { content: counter(came); min-inline-size: 1ch; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.came__tally { display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.came__tally li { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.came__tally strong { font-size: var(--type-6); }
.came__tally p { margin: var(--space-1) 0 var(--space-3); font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.came__none { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.came__kept { margin-block-start: auto; padding-block-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.came__kept :deep(h3) { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: var(--weight-name); }
.came__kept :deep(p) { max-inline-size: 68ch; margin: 0; }
</style>
