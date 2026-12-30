<script setup>
/* One schedule in a line of a `ul`: its rhythm as a sentence, how it stands, when it comes next and what came of the last time. */
import { computed } from 'vue';
import OneLine from '../shared/OneLine.vue';
import LastTime from './LastTime.vue';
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
    /** What came of the last time is the same in the whole list, and said once under it. */
    lastIsUsual: { type: Boolean, default: false },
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
  <OneLine :name="saidIn(schedule.names, locale)" :to="`/workforce/schedules/${schedule.id}`">
    <template #under>
      <span class="rhythm">{{ isolateFigures(rhythmOf(schedule, t, locale)) }}</span>
      <p v-if="stands !== 'on' || schedule.waits" class="whole"><StateMark of="schedule" :state="stands" :why="whyOf(schedule, locale)" /></p>
      <WaysOut :ways="schedule.ways" />
    </template>
    <template #end>
      <dl class="times">
        <div>
          <dt>{{ word('next') }}</dt>
          <dd>{{ schedule.next_at ? isolateFigures(when(schedule.next_at)) : word('noTime', { state: t(`workforce.parts.states.schedule.${stands}`) }) }}</dd>
        </div>
        <div>
          <dt>{{ word('last') }}</dt>
          <dd v-if="schedule.last">{{ isolateFigures(formatDate(schedule.last.slot, locale)) }} <LastTime :last="schedule.last" :class="{ 'sr-only': lastIsUsual }" /><WaysOut :ways="schedule.last.ways" /></dd>
          <dd v-else>{{ word('never') }}</dd>
          <dd v-if="schedule.missed_in_a_row > 1" class="missed">{{ isolateFigures(tn('workforce.ops.schedules.missedInARow', schedule.missed_in_a_row)) }}</dd>
        </div>
      </dl>
    </template>
    <template v-if="acts.length > 0" #acts>
      <UiButton v-for="act in acts" :key="act" size="sm" :variant="act === 'pause' ? 'ghost' : 'secondary'" :loading="opening === `${act} ${schedule.id}`" @click="emit('act', act)">{{ t(`workforce.ops.acts.${act}`) }}</UiButton>
    </template>
  </OneLine>
</template>

<style scoped>
.rhythm { color: var(--text-2); }
.whole { flex: 1 0 100%; }
.times { display: grid; grid-template-columns: minmax(8rem, 10rem) minmax(8rem, 16rem); gap: var(--space-2) var(--space-5); margin: 0; text-align: start; line-height: var(--leading-body); }
dt { font-size: var(--type-0); color: var(--text-3); }
dd { margin: 0; color: var(--text); }
.missed { color: var(--critical); }
</style>
