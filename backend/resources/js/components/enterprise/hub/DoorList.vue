<script setup>
/*
 * The sources that can tell by themselves, each a lane: how its address stands before its name, what came through it by
 * day, and under it what it tells of and what is wrong with it. A lane nothing came through is a bare thread, broken where
 * nothing is let in. The first thing this reader can do stands in the block beside or behind the one round button.
 */
import { computed } from 'vue';
import DayField from './DayField.vue';
import DropMenu from '../../ui/DropMenu.vue';
import UiIcon from '../../UiIcon.vue';
import { DOOR_HUE, say } from '../../../lib/enterprise/hub.js';
import { calledBy, comma, inOneLine } from '../../../lib/bilingual.js';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    doors: { type: Array, required: true },
    /** Over how many days what was turned away is counted. */
    days: { type: Number, required: true },
    /** What came, as `DayField` takes it. */
    items: { type: Array, required: true },
    chosen: { type: Object, default: () => ({}) },
    held: { type: Array, default: null },
    near: { type: [Number, String], default: null },
    /** When each last told is said beside this drawing already. */
    isLastTold: Boolean,
    /** `actsOf` of `useDoors`. */
    actsOf: { type: Function, required: true },
});
const emit = defineEmits(['choose']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.messages.${key}`, values);
const n = (count) => formatNumber(count, { locale: locale.value });
const at = (given) => formatDateTime(given, locale.value);
const doorOf = (lane) => props.doors.find(({ source }) => source.id === lane.key) ?? null;
const lanes = computed(() => props.doors.map(({ source, hook }) => ({ key: source.id, name: source.name, isShut: hook?.state.code !== 'open' })));
const stateOf = (lane) => { const door = doorOf(lane); return door === null ? null : door.hook ? say(door.hook.state, locale.value) : word('noDoor'); };
const codeOf = (lane) => { const door = doorOf(lane); return door === null ? 'gone' : door.hook?.state.code ?? 'none'; };
/** What every address has, on one line; that nothing came yet is said where the lane is bare. */
const toldOf = (lane) => {
    const { hook, tells } = doorOf(lane);

    return [
        codeOf(lane) === 'open' ? null : stateOf(lane),
        tells.length > 0 ? `${word('tells')}: ${formatList(tells.map((one) => say(one, locale.value)), locale.value)}` : null,
        hook && !(props.isLastTold && hook.last_at) ? `${word('last')}: ${hook.last_at ? at(hook.last_at) : word('never')}` : null,
        hook ? `${word('ends')} \u2068${hook.ends_with}\u2069` : null,
        hook?.before_until ? word('until', { at: at(hook.before_until) }) : null,
    ].filter(Boolean);
};
const refused = (one) => [`${say(one, locale.value)}: ${n(one.times)}`, one.off_by ? word('offBy', { n: n(Math.round(one.off_by / 60)) }) : null].filter(Boolean).join(comma(locale.value));
const wrongOf = (lane) => {
    const hook = doorOf(lane)?.hook;
    if (!hook) return [];

    return [
        hook.why_not ? say(hook.why_not, locale.value) : null,
        hook.refused.length > 0 ? `${word('refused', { n: n(props.days) })}: ${inOneLine(hook.refused.map(refused), locale.value)}` : null,
        hook.is_quiet ? word('quiet') : null,
    ].filter(Boolean);
};
const acts = (lane) => (doorOf(lane) === null ? [] : props.actsOf(doorOf(lane)));
</script>

<template>
  <DayField :items="items" :lanes="lanes" :by-day="false" :chosen="chosen" :held="held" :near="near" :label="word('doors')" :say="(many) => isolateFigures(tn('enterprise.hub.messages.many', many))" @choose="emit('choose', $event)">
    <template #mark="{ lane }"><i class="plug" :class="[`plug--${codeOf(lane)}`, `hue-${DOOR_HUE[codeOf(lane)] ?? 'graphite'}`]" aria-hidden="true" /></template>
    <template #act="{ lane }">
      <DropMenu v-if="acts(lane).length > 0" :label="calledBy(word('more'), lane.name)" look="round">
        <template #opener><UiIcon name="more" :size="18" /></template>
        <button v-for="act in acts(lane)" :key="act.key" type="button" :aria-label="act.title" @click="act.run">{{ act.label }}</button>
      </DropMenu>
    </template>
    <template #under="{ lane }">
      <template v-if="doorOf(lane)">
        <p class="told"><span v-if="codeOf(lane) === 'open'" class="sr-only">{{ stateOf(lane) }}</span><span v-for="line in toldOf(lane)" :key="line">{{ isolateFigures(line) }}</span></p>
        <p v-for="line in wrongOf(lane)" :key="line" class="told told--wrong"><UiIcon name="alert" :size="14" />{{ isolateFigures(line) }}</p>
      </template>
    </template>
  </DayField>
</template>

<style scoped>
.plug { flex: none; align-self: center; inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); border: 3px solid var(--hue); }
.plug--open { background: var(--hue); }
.plug--none, .plug--gone { border-style: dashed; border-width: 2px; }
.told { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.told--wrong { flex-wrap: nowrap; align-items: baseline; gap: var(--space-2); color: var(--amber-ink); }
.told--wrong svg { flex: none; translate: 0 2px; }
</style>
