<script setup>
/*
 * What a schedule does, as its sentence, and under it its last times as marks from the oldest to the latest: whole where it was begun, lower where that was later than
 * its time, hatched where it did not happen. The next one stands at their end, still open. The mark that is pressed is told under them, at first the latest.
 * Before its first time the days of the week it would come on stand in their place.
 */
import { computed, ref } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import WeekOfIt from './WeekOfIt.vue';
import WaysOut from '../shared/WaysOut.vue';
import WhoFace from '../shared/WhoFace.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatBucket, formatDate, formatNumber } from '../../../lib/format.js';
import { hereOf } from '../../../lib/workforce/gov.js';
import { isolateFigures } from '../../figureText.js';
import { partsOf } from '../../../lib/workforce/alongTheDay.js';
import { rhythmOf } from '../../../lib/workforce/ops.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `GET schedules/{id}` */
    schedule: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.ops.schedule.${key}`);
const FORMS = { given: 'whole', told: 'whole', made_up: 'late', still_open: 'out', missed: 'out', refused: 'out' };
const HUES = { success: 'teal', warning: 'amber', danger: 'coral' };
const day = (on) => formatNumber(Number(on.slice(8)), { locale: locale.value });
const month = (on) => formatBucket(on, 'month', locale.value).replace(/[\s\d٠-٩]+$/, '');
const dayAndMonth = (on) => formatBucket(on, 'day', locale.value);
/** A time that was finished and became nothing of its own is the summary that was told. */
const cameTo = (turn) => turn.came_to ?? (turn.state === 'finished' && props.schedule.does === 'day_end' ? 'told' : null);
const marks = computed(() => [...props.schedule.before].reverse().map((turn, n, all) => {
    const look = toldAs('turn', cameTo(turn));

    return { ...turn, look, form: FORMS[look.key] ?? 'out', hue: HUES[look.tone] ?? 'chalk', word: t(`workforce.parts.states.turn.${look.key}`), why: asWritten(saidIn(turn.why, locale.value)) || null, month: n === 0 || all[n - 1].slot.slice(0, 7) !== turn.slot.slice(0, 7) ? month(turn.slot) : null };
}));
const next = computed(() => (props.schedule.next_there ? partsOf(props.schedule.next_there).day : null));
const pressed = ref(null);
const told = computed(() => marks.value.find(({ slot }) => slot === pressed.value) ?? marks.value.at(-1) ?? null);
/** The last time is told by the name of its work and how that stands; of those before it the way is known. */
const last = computed(() => (told.value && props.schedule.last?.slot === told.value.slot ? props.schedule.last : null));
const lastWhy = computed(() => told.value?.why ?? (last.value ? asWritten(saidIn(last.value.why, locale.value)) || null : null));
/** What was missing for it, and the way there. What the schedule itself still lacks stands beside this with its way. */
const ways = computed(() => (last.value?.ways ?? []).filter((way) => !(props.schedule.ways ?? []).some((one) => JSON.stringify(one) === JSON.stringify(way))));
const work = computed(() => {
    const one = told.value;
    if (!one) return null;
    if (one.order) return { to: `/workforce/work/${one.order}`, says: t('workforce.ops.schedules.openWork'), of: 'order', record: last.value?.order };
    if (one.project) return { to: `/workforce/projects/${one.project}`, says: t('workforce.ops.schedules.openProject'), of: 'project', record: last.value?.project };

    return null;
});
const stateOf = ({ of, record }) => { const state = record?.stage ?? record?.state; return state ? t(`workforce.parts.states.${of}.${toldAs(of, state).key}`) : null; };
</script>

<template>
  <Tile rank="lead" class="said" :title="word('what')" :grips="grips">
    <div class="said__what">
      <WhoFace v-if="schedule.who ?? schedule.for" :who="schedule.who ?? schedule.for" :size="64" />
      <div>
        <p class="said__sentence">{{ isolateFigures(rhythmOf(schedule, t, locale)) }}</p>
        <p v-if="schedule.who" class="said__post"><OpenableLink :to="hereOf(schedule.who.to)"><bdi>{{ inLocale(schedule.who, 'title', locale) }}</bdi></OpenableLink></p>
      </div>
    </div>
    <WeekOfIt v-if="marks.length === 0" class="said__week" :schedule="schedule" />
    <h3 class="said__head">{{ word('times') }}</h3>
    <p v-if="marks.length === 0" class="said__none">{{ word('noTimes') }}</p>
    <template v-else>
      <ol class="said__times">
        <li v-for="one in marks" :key="one.slot">
          <button type="button" class="said__mark" :class="[`hue-${one.hue}`, `is-${one.form}`]" :aria-pressed="told.slot === one.slot" :aria-label="`${formatDate(one.slot, locale)}: ${one.word}`" @click="pressed = one.slot"><i aria-hidden="true" /><span aria-hidden="true" class="num">{{ day(one.slot) }}</span><small aria-hidden="true">{{ one.month }}</small></button>
        </li>
        <li v-if="next" class="said__mark is-next"><i aria-hidden="true" /><span class="num">{{ day(next) }}</span><small><span class="sr-only">{{ dayAndMonth(next) }}</span>{{ ' ' }}{{ t('workforce.ops.schedules.next') }}</small></li>
      </ol>
      <div class="said__told" :class="`hue-${told.hue}`" role="status">
        <p><b>{{ isolateFigures(formatDate(told.slot, locale)) }}</b><span class="said__came"><UiIcon :name="told.look.icon" :size="16" />{{ told.word }}</span></p>
        <p v-if="lastWhy">{{ isolateFigures(lastWhy) }}</p>
        <WaysOut :ways="ways" />
        <p v-if="work"><OpenableLink :to="work.to"><bdi v-if="work.record?.title">{{ work.record.title }}</bdi><template v-else>{{ work.says }}</template></OpenableLink><span v-if="work.record && stateOf(work)">{{ ' ' }}{{ stateOf(work) }}</span></p>
      </div>
    </template>
  </Tile>
</template>

<style scoped>
.said { container: said / inline-size; }
.said p { margin: 0; }
.said__what { display: flex; align-items: start; gap: var(--space-4); }
.said__sentence { max-inline-size: 30ch; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.said__post { margin-block-start: var(--space-1) !important; font-size: var(--type-1); color: var(--text-2); }
.said__head { margin: auto 0 var(--space-3); padding-block-start: var(--space-5); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.said__week { --day-high: 96px; --day-edge: var(--edge); margin-block: auto 0 !important; padding-block-start: var(--space-5) !important; }
.said__none { font-size: var(--type-3); color: var(--text-2); }
/* Time runs from left to right in both languages. */
.said__times { display: flex; align-items: end; gap: var(--space-1); margin: 0; padding: 0; list-style: none; direction: ltr; }
/* A few of them stand where the reading begins. */
html[dir='rtl'] .said__times { justify-content: flex-end; }
.said__times > li { flex: 1 1 0; min-inline-size: 0; max-inline-size: 96px; }
.said__mark { display: grid; grid-template-rows: 112px auto 18px; justify-items: center; inline-size: 100%; padding: var(--space-1) 0; border: 0; border-radius: var(--corner-small); background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); line-height: var(--leading-body); }
button.said__mark { cursor: pointer; }
.said__mark i { align-self: end; inline-size: min(100% - 6px, 56px); block-size: 100%; border-radius: var(--corner-mark); background: var(--hue); }
.said__mark small { font-size: var(--type-0); color: var(--text-3); white-space: nowrap; }
.said__mark.is-late i { block-size: 64%; }
.said__mark.is-out i { block-size: 36%; background: repeating-linear-gradient(135deg, var(--hue) 0 3px, transparent 3px 7px); box-shadow: inset 0 0 0 1px var(--hue); }
.said__mark.is-next i { background: none; border: 2px dashed var(--sky-hue); }
.said__mark[aria-pressed='true'] { background: var(--up); color: var(--text); font-weight: var(--weight-name); }
.said__told { display: grid; gap: var(--space-1); min-block-size: 76px; margin-block-start: var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.said__told p { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.said__told b { font-weight: var(--weight-name); color: var(--text); }
.said__came { display: inline-flex; align-items: center; gap: var(--space-2); font-weight: var(--weight-name); color: var(--hue-ink); }
@container said (max-width: 619px) {
    .said__sentence { font-size: var(--type-4); }
    .said__times > li:nth-last-child(n + 12) { display: none; }
    /* The sentence comes before the face: its hour is the first figure. */
    .said__what { flex-direction: column-reverse; }
}
</style>
