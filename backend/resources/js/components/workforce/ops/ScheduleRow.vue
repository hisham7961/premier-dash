<script setup>
/* One schedule in a line of a `ul`: its rhythm as a sentence, how it stands, when it comes next and what came of the last time. */
import { computed } from 'vue';
import LastTime from './LastTime.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import WaysOut from '../shared/WaysOut.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { rhythmOf, standsAs, whyOf } from '../../../lib/workforce/ops.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of `GET schedules`. */
    schedule: { type: Object, required: true },
    /** The name of the act that is being opened, as `useDialog` has it. Null where nothing is offered here. */
    opening: { type: String, default: null },
    offers: { type: Boolean, default: false },
});
const emit = defineEmits(['act']);

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.schedules.${key}`, words);
const stands = computed(() => standsAs(props.schedule));
const when = (at) => formatDateTime(at, locale.value, props.schedule.zone);
/** What brings it on is here, the rest on its page. */
const acts = computed(() => (props.offers ? props.schedule.may.filter((act) => ['turn_on', 'go_on', 'pause'].includes(act)) : []));
</script>

<template>
  <li class="schedule">
    <div class="schedule__what">
      <p class="schedule__name"><OpenableName :to="`/workforce/schedules/${schedule.id}`"><bdi>{{ saidIn(schedule.names, locale) }}</bdi></OpenableName></p>
      <p class="schedule__says">{{ isolateFigures(rhythmOf(schedule, t, locale)) }}</p>
      <p v-if="stands !== 'on' || schedule.waits" class="schedule__line"><StateMark of="schedule" :state="stands" :why="whyOf(schedule, locale)" /></p>
      <WaysOut :ways="schedule.ways" />
    </div>
    <dl class="schedule__times">
      <div>
        <dt>{{ word('next') }}</dt>
        <dd>{{ schedule.next_at ? isolateFigures(when(schedule.next_at)) : word('noTime', { state: t(`workforce.parts.states.schedule.${stands}`) }) }}</dd>
      </div>
      <div>
        <dt>{{ word('last') }}</dt>
        <dd v-if="schedule.last"><span class="schedule__at">{{ isolateFigures(formatDate(schedule.last.slot, locale)) }}</span> <LastTime :last="schedule.last" /><WaysOut :ways="schedule.last.ways" /></dd>
        <dd v-else>{{ word('never') }}</dd>
        <dd v-if="schedule.missed_in_a_row > 1" class="schedule__missed">{{ isolateFigures(tn('workforce.ops.schedules.missedInARow', schedule.missed_in_a_row)) }}</dd>
      </div>
    </dl>
    <div v-if="acts.length > 0" class="schedule__acts">
      <UiButton v-for="act in acts" :key="act" size="sm" :variant="act === 'pause' ? 'ghost' : 'secondary'" :loading="opening === `${act} ${schedule.id}`" @click="emit('act', act)">{{ t(`workforce.ops.acts.${act}`) }}</UiButton>
    </div>
  </li>
</template>

<style scoped>
.schedule { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) var(--space-5); padding: var(--space-4) 0; border-block-end: 1px solid var(--border); }
.schedule:last-child { border-block-end: 0; }
.schedule p, .schedule dl, .schedule dd { margin: 0; }
.schedule__what { display: grid; gap: var(--space-1); align-content: start; justify-items: start; }
.schedule__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.schedule__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.schedule__times { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.schedule__times > div { display: grid; grid-template-columns: 84px minmax(0, 1fr); gap: var(--space-1) var(--space-2); }
.schedule__times dt { color: var(--text-muted); }
.schedule__times dd { grid-column: 2; color: var(--text); }
.schedule__at { margin-inline-end: var(--space-1); }
.schedule__missed { color: var(--danger-text); }
.schedule__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
@media (min-width: 900px) {
    .schedule { grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr) 124px; align-items: start; }
    .schedule__acts { justify-content: flex-end; }
}
</style>
