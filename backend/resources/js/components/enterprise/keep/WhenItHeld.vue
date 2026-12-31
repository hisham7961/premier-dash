<script setup>
/*
 * What held when: each version that has a first day as a bar over the same years, full for the days it has held and hatched for those that are to
 * come, up to its last day or the day somebody looks at it again. Pressed, the page shows what held then; any other day is asked for under them.
 * Time runs to the right in both languages.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The versions that were agreed, the newest first, as the server sends them. */
    versions: { type: Array, required: true },
    today: { type: String, required: true },
    /** The day that is shown, and the version that held on it. */
    on: { type: String, required: true },
    holds: { type: Number, default: null },
});
const emit = defineEmits(['see']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const day = (on) => formatDate(on, locale.value);
const at = (on) => Date.parse(`${on}T00:00:00Z`);
const endOf = ({ to, review_on: review }) => to ?? (review > props.today ? review : props.today);
const first = computed(() => Math.min(at(props.today), ...props.versions.map(({ from }) => at(from))));
const long = computed(() => Math.max(1, Math.max(at(props.today), ...props.versions.map((one) => at(endOf(one)))) - first.value));
const farOf = (on) => ((Math.min(Math.max(at(on), first.value), first.value + long.value) - first.value) / long.value) * 100;
const rows = computed(() => props.versions.map((one) => {
    const [from, to, now] = [farOf(one.from), farOf(endOf(one)), farOf(props.today)];
    const until = Math.min(Math.max(now, from), to);
    const isNow = one.from <= props.today && (one.to === null || one.to >= props.today);

    return {
        id: one.id, name: word('version', { n: one.version }), span: word('span', { from: day(one.from), to: one.to ? day(one.to) : word('openEnd') }), review: isNow && one.review_on ? word('reviewLine', { day: day(one.review_on) }) : null,
        held: { insetInlineStart: `${from}%`, inlineSize: `${until - from}%` }, ahead: { insetInlineStart: `${until}%`, inlineSize: `${to - until}%` }, hasHeld: until > from, isAhead: to > until,
        goes: isNow ? props.today : one.from, isShown: one.id === props.holds,
    };
}));
</script>

<template>
  <div class="when">
    <ul>
      <li v-for="one in rows" :key="one.id" :class="{ 'is-shown': one.isShown && rows.length > 1 }">
        <button type="button" :aria-pressed="one.isShown" @click="emit('see', one.goes)">{{ one.name }}</button>
        <span class="when__bar" dir="ltr" aria-hidden="true">
          <Stretch v-if="one.hasHeld" hue="teal" :round="6" :style="one.held" />
          <Stretch v-if="one.isAhead" look="open" hue="teal" :round="6" :style="one.ahead" />
          <i v-if="one.isShown && on !== today" :style="{ insetInlineStart: `${farOf(on)}%` }" />
        </span>
        <span class="when__says">{{ one.span }}</span>
        <span v-if="one.review" class="when__says">{{ one.review }}</span>
      </li>
    </ul>
    <UiField class="when__day" :label="word('onDay')" for-id="procedure-day"><UiInput id="procedure-day" type="date" :model-value="on" @update:model-value="emit('see', $event)" /></UiField>
  </div>
</template>

<style scoped>
.when { display: flex; flex-direction: column; flex: 1; gap: var(--space-4); }
.when ul { display: grid; gap: var(--space-2); margin: 0 calc(-1 * var(--space-2)); padding: 0; list-style: none; }
.when li { position: relative; display: grid; gap: var(--space-1); padding: var(--space-2); border-radius: var(--corner-inner); }
.when li:hover, .when li.is-shown { background: var(--up); }
.when button { justify-self: start; padding: 0; font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); text-align: start; color: inherit; background: none; border: 0; cursor: pointer; }
/* All of the line is pressed, and its name is what it is called. */
.when button::after { content: ''; position: absolute; inset: 0; z-index: 1; border-radius: var(--corner-inner); }
.when button:focus-visible { outline: none; }
.when button:focus-visible::after { outline: 2px solid var(--signal-ink); }
.when__bar { position: relative; block-size: 22px; margin-block: var(--space-1); background: var(--up); border-radius: var(--corner-mark); }
.when li.is-shown .when__bar { background: none; }
.when__bar svg { position: absolute; inset-block: 0; block-size: 100%; }
.when__bar i { position: absolute; inset-block: calc(-1 * var(--space-1)); inline-size: 3px; background: var(--text); border-radius: var(--corner-mark); transform: translateX(-50%); }
.when__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.when__day { margin-block-start: auto; }
</style>
