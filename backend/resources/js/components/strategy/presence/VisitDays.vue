<script setup>
/*
 * Our visits to a site on their days: a mark for each visit, standing on its day, lit where the site answered, coral where it did not and hatched
 * where nothing could be said. The days on which nobody looked are the room between them. Time runs from the left in both languages.
 *
 *     <VisitDays :days="[{ on, visits, answered, not_known }]" :label />
 */
import { computed, ref } from 'vue';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useWidth } from '../../charts/width.js';

const props = defineProps({ days: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 170 } });
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 640);
const FOOT = 26;
const stamp = (day) => Date.parse(`${day}T00:00:00Z`);
const drawn = computed(() => {
    const all = [...props.days].sort((one, other) => stamp(one.on) - stamp(other.on));
    if (all.length === 0) return [];
    const [from, to] = [stamp(all[0].on), stamp(all.at(-1).on)];
    const wide = Math.max(8, Math.min(26, (width.value / all.length) * 0.7));
    const room = width.value - wide - 8;
    const x = all.map(({ on }) => (to === from ? room / 2 : ((stamp(on) - from) / (to - from)) * room));
    const gap = Math.min(wide + 3, room / Math.max(1, all.length - 1));
    for (let n = 1; n < x.length; n += 1) x[n] = Math.max(x[n], x[n - 1] + gap);
    x[x.length - 1] = Math.min(x.at(-1), room);
    for (let n = x.length - 2; n >= 0; n -= 1) x[n] = Math.min(x[n], x[n + 1] - gap);
    const most = Math.max(...all.map(({ visits }) => visits));
    const tall = Math.min(88, (props.height - FOOT) / most - 4);

    return all.map((day, n) => ({
        key: day.on, x: x[n] + 4, wide, tall, marks: [...Array(day.answered).fill('lit'), ...Array(Math.max(0, day.visits - day.answered - day.not_known)).fill('out'), ...Array(day.not_known).fill('open')],
        name: formatDate(day.on, locale.value), isNamed: n === 0 || n === all.length - 1,
    }));
});
/** No taller than the marks that stand in it: where nobody looked twice in a day there is no empty floor above them. */
const high = computed(() => Math.min(props.height, FOOT + Math.max(0, ...drawn.value.map(({ marks, tall }) => marks.length * (tall + 4)))));
</script>

<template>
  <div ref="host" class="days" role="img" :aria-label="label" :style="{ blockSize: `${high}px` }">
    <span v-for="(day, n) in drawn" :key="day.key" class="days__one" :style="{ left: `${day.x}px`, inlineSize: `${day.wide}px` }" :title="day.name">
      <i v-for="(mark, at) in day.marks" :key="at" :class="`is-${mark}`" :style="{ blockSize: `${day.tall}px` }" />
      <span v-if="day.isNamed" class="days__name" :class="{ 'days__name--end': n > 0 }"><bdi>{{ day.name }}</bdi></span>
    </span>
  </div>
</template>

<style scoped>
.days { position: relative; direction: ltr; }
.days__one { position: absolute; inset-block-end: 26px; display: flex; flex-direction: column-reverse; gap: 4px; }
.days__one i { border-radius: var(--corner-mark); }
.is-lit { background: linear-gradient(var(--teal-lit), var(--teal-deep)); }
.is-out { background: var(--coral-hue); }
.is-open { background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 6px); }
.days__name { position: absolute; inset-block-start: calc(100% + 6px); inset-inline-start: 0; font-size: var(--type-0); color: var(--text-3); white-space: nowrap; }
.days__name--end { inset-inline: auto 0; }
</style>
