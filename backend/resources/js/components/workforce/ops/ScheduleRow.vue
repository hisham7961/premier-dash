<script setup>
/*
 * One schedule in a line of a `ul`: who does it, how it stands, the hour it comes at next as its figure, and what came of the last time. Under a heading that
 * says how often (`grouped`) only what the heading leaves open is said; by itself its rhythm is a sentence.
 */
import { computed } from 'vue';
import OneLine from '../shared/OneLine.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import WaysOut from '../shared/WaysOut.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { isolateFigures } from '../../figureText.js';
import { formatBucket, formatDate } from '../../../lib/format.js';
import { hereOf } from '../../../lib/workforce/gov.js';
import { nextOf, partsOf } from '../../../lib/workforce/alongTheDay.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { calledBy, asWritten, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { daysOf, rhythmOf, standsAs, todayIn, whyOf } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of `GET schedules`. */
    schedule: { type: Object, required: true },
    /** The name of the act that is being opened, as `useDialog` has it. Null where nothing is offered here. */
    opening: { type: String, default: null },
    offers: { type: Boolean, default: false },
    /** What came of the last time is the same in the whole list, and said once under it. */
    lastIsUsual: { type: Boolean, default: false },
    /** It stands under a heading that says how often it comes. */
    grouped: { type: Boolean, default: false },
    /** Why most last times came to what they did, told once over the list. Here only another reason is seen. */
    toldWhy: { type: String, default: null },
    /** The same for how many times in a row it was missed. */
    toldTimes: { type: Number, default: null },
});
const emit = defineEmits(['act']);

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.schedules.${key}`, words);
const stands = computed(() => standsAs(props.schedule));
const name = computed(() => saidIn(props.schedule.names, locale.value));
const who = computed(() => props.schedule.who ?? props.schedule.for);
const whose = computed(() => inOneLine([
    ['week', 'month', 'quarter'].includes(props.schedule.every) ? daysOf(props.schedule, t) : null,
    asWritten(inLocale(who.value, 'name', locale.value)) ?? word('nobody'),
    props.schedule.does === 'day_end' ? t('workforce.ops.coming.summary') : asWritten(inLocale(props.schedule.who, 'department', locale.value)),
].filter(Boolean), locale.value));

/** The hour is the figure. One that has come and was not begun says so; one without a next time shows the hour it would come at, in the third ink. */
const next = computed(() => {
    if (!props.schedule.next_at) return { hour: props.schedule.at, says: word('noTime', { state: t(`workforce.parts.states.schedule.${stands.value}`) }), look: 'none' };
    const { day, hour } = partsOf(props.schedule.next_there);
    const on = day === todayIn(props.schedule.zone) ? t('workforce.ops.day.today') : formatBucket(day, 'day', locale.value);

    return nextOf([props.schedule]).due.length > 0 ? { hour, says: on, look: 'due' } : { hour, says: on, look: 'next' };
});
const last = computed(() => {
    const { last: one } = props.schedule;
    if (!one) return null;
    const told = toldAs('turn', one.came_to);
    const why = asWritten(saidIn(one.why, locale.value)) || null;

    return { ...told, word: t(`workforce.parts.states.turn.${told.key}`), why, isKnown: why === props.toldWhy, day: formatDate(one.slot, locale.value) };
});
/** A way that stands beside how the schedule stands is not given again beside its last time. */
const waysOfLast = computed(() => (props.schedule.last?.ways ?? []).filter((way) => !(props.schedule.ways ?? []).some((one) => JSON.stringify(one) === JSON.stringify(way))));
/** What it became: its work or its project, by name where this reader may know it. One that is called as the schedule is shows how it stands and leads there. */
const became = computed(() => ['order', 'project'].map((of) => ({ of, one: props.schedule.last?.[of] })).filter(({ one }) => one).map(({ of, one }) => (one.title === null
    ? { of, name: t('workforce.ops.list.closed') } : { of, name: one.title, to: hereOf(one.to), state: one.stage ?? one.state, isCalledSo: Boolean(one.stage ?? one.state) && one.title === name.value })));
/** What brings it on is here, the rest on its page. */
const acts = computed(() => (props.offers ? props.schedule.may.filter((act) => ['turn_on', 'go_on', 'pause'].includes(act)) : []));
</script>

<template>
  <OneLine class="turn" :who="who" :name="name" :to="`/workforce/schedules/${schedule.id}`">
    <template #under>
      <span>{{ isolateFigures(grouped ? whose : rhythmOf(schedule, t, locale)) }}</span>
      <p v-if="stands !== 'on' || schedule.waits" class="turn__whole"><StateMark of="schedule" :state="stands" :why="whyOf(schedule, locale)" /></p>
      <WaysOut :ways="schedule.ways" />
      <span v-for="one in became" :key="one.of" class="turn__whole turn__became"><OpenableName :to="one.to"><bdi :class="{ 'sr-only': one.isCalledSo }">{{ one.name }}</bdi><StateMark v-if="one.isCalledSo" :of="one.of" :state="one.state" /></OpenableName> <StateMark v-if="one.state && !one.isCalledSo" :of="one.of" :state="one.state" /></span>
    </template>
    <template #end>
      <dl class="turn__times" :class="{ 'turn__times--next': lastIsUsual && last }">
        <div :class="`is-${next.look}`">
          <dt class="sr-only">{{ word('next') }}</dt>
          <dd><b class="num">{{ next.hour }}</b><small :class="{ 'sr-only': next.look === 'none' }"><span v-if="next.look === 'due'" class="sr-only">{{ t('workforce.ops.health.due') }}: </span>{{ isolateFigures(next.says) }}</small></dd>
        </div>
        <div>
          <dt class="sr-only">{{ word('last') }}</dt>
          <dd v-if="last" :class="{ 'sr-only': lastIsUsual }">
            <span class="turn__came" :class="`is-${last.tone}`"><UiIcon :name="last.icon" :size="15" />{{ last.word }}</span>
            <small v-if="last.why" :class="{ 'sr-only': last.isKnown }">{{ isolateFigures(last.why) }}</small>
            <WaysOut :ways="waysOfLast" />
            <small>{{ isolateFigures(last.day) }}</small>
            <small v-if="schedule.missed_in_a_row > 1" :class="{ 'sr-only': toldTimes === schedule.missed_in_a_row }">{{ isolateFigures(tn('workforce.ops.schedules.missedInARow', schedule.missed_in_a_row)) }}</small>
          </dd>
          <dd v-else><small>{{ word('never') }}</small></dd>
        </div>
      </dl>
    </template>
    <template v-if="acts.length > 0" #acts>
      <span class="turn__act"><UiButton v-for="act in acts" :key="act" size="sm" :variant="act === 'pause' ? 'ghost' : 'secondary'" :icon="act === 'pause' ? 'pause' : null" :aria-label="calledBy(t(`workforce.ops.acts.${act}`), name)" :title="act === 'pause' ? t('workforce.ops.acts.pause') : null" :loading="opening === `${act} ${schedule.id}`" @click="emit('act', act)"><span :class="{ 'sr-only': act === 'pause' }">{{ t(`workforce.ops.acts.${act}`) }}</span></UiButton></span>
    </template>
  </OneLine>
</template>

<style scoped>
.turn { align-items: start; }
.turn__whole { flex: 1 0 100%; }
.turn__became { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); color: var(--text-2); }
.turn__times { display: grid; grid-template-columns: 76px minmax(0, 148px); gap: var(--space-2) var(--space-3); margin: 0; text-align: start; line-height: var(--leading-body); }
.turn__times dd { display: grid; margin: 0; }
.turn__times small { font-size: var(--type-1); color: var(--text-3); }
.turn__times b { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); color: var(--text); }
.turn__act { min-inline-size: 88px; margin-inline-start: auto; text-align: end; }
.is-none b { color: var(--text-3); }
.is-due small { color: var(--amber-ink); }
.turn__came { display: flex; align-items: center; gap: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
.turn__came :deep(svg) { flex: none; }
@container rows (max-width: 35.99rem) { .turn__act { min-inline-size: 0; } .turn__times { flex: 1 1 0; min-inline-size: 0; }
    /* Only the hour is seen of it: its day stands beside it. */
    .turn__times--next { grid-template-columns: minmax(0, 1fr); }
    .turn__times--next > :first-child dd { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
}
.turn__came.is-danger { color: var(--coral-ink); }
.turn__came.is-warning { color: var(--amber-ink); }
.turn__came.is-success :deep(svg) { color: var(--teal-ink); }
</style>
