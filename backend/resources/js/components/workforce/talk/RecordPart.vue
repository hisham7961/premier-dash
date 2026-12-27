<script setup>
/* Who said what, with which source, in the order it came: the words of people, and what the AI employees found for this meeting. */
import { computed } from 'vue';
import CameOut from './CameOut.vue';
import PointItem from './PointItem.vue';
import WhoLine from '../shared/WhoLine.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { isolateFigures } from '../../figureText.js';
import { formatTime } from '../../../lib/format.js';
import { recordOf } from '../../../lib/workforce/talk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    minutes: { type: Object, required: true },
    empty: { type: String, required: true },
});
defineEmits(['act']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.meeting.${key}`, values);
const entries = computed(() => recordOf(props.minutes));
</script>

<template>
  <WorkforceRegion :title="word('parts.record')" :is-empty="() => entries.length === 0" :empty="empty">
    <ol class="record">
      <li v-for="one in entries" :key="one.key">
        <div class="record__who">
          <WhoLine :who="one.kind === 'found' ? one.found.who : one.point.by" :size="32" />
          <span class="record__when">{{ isolateFigures(word(`record.${one.kind}`, { time: formatTime(one.at, locale) })) }}</span>
        </div>
        <div v-if="one.kind === 'found'" class="record__what">
          <p class="record__asked"><span>{{ word('askedFor') }}</span>{{ ' ' }}<bdi>{{ one.found.asked_for }}</bdi></p>
          <CameOut :came="one.found.gave" />
        </div>
        <ul v-else class="record__what"><PointItem :point="one.point" kind="said" :minutes="minutes" beneath named @act="(act, about) => $emit('act', act, about)" /></ul>
      </li>
    </ol>
  </WorkforceRegion>
</template>

<style scoped>
.record { container-type: inline-size; margin: 0; padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.record > li { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) var(--space-5); padding: var(--space-4) 0; border-block-end: 1px solid var(--border); }
.record > li:last-child { border-block-end: 0; }
.record__who { display: grid; gap: var(--space-1); align-content: start; min-width: 0; }
.record__when { padding-inline-start: var(--space-7); font-size: var(--type-1); color: var(--text-muted); }
.record__what { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); min-width: 0; margin: 0; padding: 0; list-style: none; }
.record__asked { max-width: 68ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.record__asked span { color: var(--text-muted); }
/* By its own width: beside the two columns of the shell it is narrow on a wide screen as well. */
@container (min-width: 620px) { .record > li { grid-template-columns: 15rem minmax(0, 1fr); } }
@media (max-width: 640px) { .record { padding-inline: var(--space-4); } }
</style>
