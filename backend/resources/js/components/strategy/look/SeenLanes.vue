<script setup>
/*
 * When each followed thing was last seen, a lane each up to now on the right: a mark on the day of the last visit, and from there a line that is
 * calm as long as the next visit was not due and turns amber where nobody has looked since it was. What was never seen is hatched all along, and
 * what rests or is only suggested has a grey mark on its last visit and nothing after it.
 * Time runs from the left in both languages. With `now` the first day and today stand over the lanes. `bare` is the one lane of a page that is about that thing: no name beside it.
 *
 *     <SeenLanes :items="[{ id, name, to, stand, seen, due, says }]" :label />   `seen` and `due` are times in milliseconds, or null.
 */
import { computed } from 'vue';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import StandMark from '../../marks/StandMark.vue';
import { isolateFigures } from '../../figureText.js';
import { RouterLink } from 'vue-router';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, now: { type: String, default: null }, bare: { type: Boolean, default: false } });
const { locale } = useI18n();
const firstOf = (now) => Math.min(now - 86400000, ...props.items.map(({ seen }) => seen ?? now));
const first = computed(() => formatDate(new Date(firstOf(Date.now())).toISOString().slice(0, 10), locale.value));
const lanes = computed(() => {
    const now = Date.now();
    const from = firstOf(now);
    const at = (time) => Math.max(0, Math.min(100, ((time - from) / (now - from)) * 100));

    return props.items.map((one) => {
        const start = one.seen === null ? 0 : at(one.seen);
        const due = one.due === null ? 100 : at(Math.max(one.due, one.seen ?? 0));

        // What nobody is to look at has a last visit and nothing after it.
        if (['suggested', 'snoozed', 'paused', 'stopped'].includes(one.stand)) return { ...one, start, calm: 0, late: 0, rests: true };

        return { ...one, start, calm: Math.max(0, due - start), late: one.stand === 'fresh' || one.due === null ? 0 : 100 - Math.max(due, start) };
    });
});
</script>

<template>
  <ul class="lanes" :class="{ 'is-bare': bare }" :aria-label="label">
    <li v-if="now" class="lanes__ends" aria-hidden="true"><bdi>{{ first }}</bdi><b><bdi>{{ now }}</bdi></b></li>
    <li v-for="one in lanes" :key="one.id">
      <StandMark v-if="!bare" :code="one.stand" />
      <span v-if="bare" class="sr-only">{{ isolateFigures(one.says) }}</span>
      <span v-else class="lanes__name"><RouterLink :to="one.to"><bdi>{{ one.name }}</bdi></RouterLink><small>{{ isolateFigures(one.says) }}</small></span>
      <span class="lanes__track" :class="{ 'is-never': one.seen === null }" aria-hidden="true">
        <template v-if="one.seen !== null">
          <i v-if="!one.rests" :style="{ left: `${one.start}%`, width: `${one.calm}%` }" /><i v-if="!one.rests" class="is-late" :style="{ right: 0, width: `${one.late}%` }" /><em :class="{ 'is-resting': one.rests }" :style="{ left: `${one.start}%` }" />
        </template>
      </span>
    </li>
  </ul>
</template>

<style scoped>
.lanes { display: grid; gap: var(--space-3); margin: auto 0; padding: 0; list-style: none; container-type: inline-size; }
.lanes li { display: grid; grid-template-columns: 20px minmax(0, var(--lane-name, 18rem)) minmax(0, 1fr); align-items: center; gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); }
/* The two ends of the time they lie on, over the tracks alone. */
.lanes .lanes__ends { display: flex; justify-content: space-between; direction: ltr; margin-inline-start: 0; color: var(--text-3); }
.lanes__ends b { color: var(--text); font-weight: var(--weight-name); }
/* The name has a line of its own, and what is said of it stands under it. */
.lanes__name { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.lanes a { overflow-wrap: anywhere; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); text-decoration: none; }
.lanes a:hover { text-decoration: underline; }
.lanes small { font-size: var(--type-1); color: var(--text-3); }
.lanes__track { position: relative; direction: ltr; block-size: 22px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.lanes__track.is-never { background: repeating-linear-gradient(135deg, var(--rest-lit) 0 1.5px, transparent 1.5px 7px); }
.lanes__track i { position: absolute; inset-block: 7px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.lanes__track .is-late { background: repeating-linear-gradient(90deg, var(--amber-hue) 0 5px, transparent 5px 9px); }
.lanes__track em { position: absolute; inset-block: 0; inline-size: 22px; translate: -11px 0; border-radius: 50%; background: radial-gradient(circle at 35% 30%, var(--teal-lit), var(--teal-deep)); }
.lanes__track .is-resting { background: var(--rest-lit); }
.lanes.is-bare { margin: 0; }
.lanes.is-bare li { grid-template-columns: minmax(0, 1fr); padding-inline: var(--space-3); }
@container (max-width: 34rem) {
    .lanes li { grid-template-columns: 20px minmax(0, 1fr); }
    .lanes__track { grid-column: 1 / -1; }
}
</style>
