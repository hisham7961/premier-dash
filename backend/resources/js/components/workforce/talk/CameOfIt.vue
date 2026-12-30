<script setup>
/*
 * What came of a meeting, as the piece that grips into its table: for one that ended the short telling of it and what of that is the reader's; for one that runs
 * how much stands in its minutes by now; for one that is still to come what it will speak of.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import InShort from './InShort.vue';
import Tile from '../../layout/Tile.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    meeting: { type: Object, required: true },
    /** `[{ kind, points }]`, the parts of the minutes in their order. */
    parts: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
const word = (key) => t(`workforce.talk.meeting.${key}`);
const isAhead = computed(() => !['open', 'ended'].includes(props.meeting.state));
const held = computed(() => props.parts.filter(({ points }) => points.length > 0));
</script>

<template>
  <Tile hue="teal" :title="word(isAhead ? 'parts.agenda' : meeting.in_short ? 'parts.short' : 'parts.soFar')" :grips="grips">
    <ol v-if="isAhead" class="came__agenda"><li v-for="(line, i) in meeting.agenda" :key="i"><bdi>{{ line }}</bdi></li></ol>
    <InShort v-else-if="meeting.in_short" :short="meeting.in_short" />
    <ul v-else class="came__tally">
      <li v-for="one in parts" :key="one.kind" :class="{ 'is-none': one.points.length === 0 }"><strong class="big"><FigureText :value="one.points.length" kind="count" /></strong><span>{{ word(`parts.${one.kind}`) }}</span></li>
    </ul>
    <p v-if="!isAhead && !meeting.in_short && held.length === 0" class="came__none">{{ word('none.recordYet') }}</p>
  </Tile>
</template>

<style scoped>
.came__agenda { display: grid; gap: var(--space-3); margin: 0; padding-inline-start: var(--space-5); font-size: var(--type-3); line-height: var(--leading-head); }
.came__tally { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4) var(--space-3); margin: 0; padding: 0; list-style: none; }
.came__tally li { display: grid; gap: var(--space-1); align-content: start; font-size: var(--type-1); line-height: var(--leading-body); }
.came__tally strong { font-size: var(--type-6); }
.came__tally .is-none strong { font-weight: var(--weight-text); }
.came__none { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
