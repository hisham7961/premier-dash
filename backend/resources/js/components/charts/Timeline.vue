<script setup>
/*
 * When things begin and end, a row for each: full as far as it is done, hatched for what is still to come. Something
 * with one day only is a corner. Today is a line through all of them. Time runs from left to right in both languages.
 *
 *     <Timeline :items="[{ key: 1, name: 'Open the branch', start: '2026-10-01', end: '2027-02-15', done: 0.4 }]" today="2026-12-27" />
 */
import { computed, ref } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { isolateFigures } from '../figureText.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { percent, thinned } from './scale.js';
import { useWidth } from './width.js';
import { formatDate } from '../../lib/format.js';
import { daysIn } from '../../lib/intl.js';

const DAY = 86400000;
const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, start, end?, done?, state?, note?, to? }]`. `done` from 0 to 1, `state`: `late`. Dates as `YYYY-MM-DD`. */
    items: { type: Array, required: true },
    from: { type: String, default: null },
    until: { type: String, default: null },
    today: { type: String, default: null },
    height: { type: Number, default: 220 },
});
const say = useSay(props);
const { t, tn, locale } = say;
const { opens } = useOpening();
const host = ref(null);
const width = useWidth(host, 640);
const at = (date) => { const time = date ? Date.parse(`${String(date).slice(0, 10)}T00:00:00Z`) : Number.NaN; return Number.isFinite(time) ? time : null; };
const stretch = computed(() => {
    const all = [...props.items.flatMap(({ start, end }) => [at(start), at(end)]), at(props.today)].filter((time) => time !== null);
    if (all.length === 0) return null;
    // The end of a day is its end, so that something of one day has a width.
    const [first, last] = [at(props.from) ?? Math.min(...all), (at(props.until) ?? Math.max(...all)) + DAY];
    const room = props.from || props.until ? 0 : (last - first) * 0.02;

    return { first: first - room, last: last + room, long: Math.max(DAY, last - first + room * 2) };
});
const share = (time) => Math.min(1, Math.max(0, (time - stretch.value.first) / stretch.value.long));
const lines = computed(() => props.items.map((item) => {
    const [start, end] = [at(item.start) ?? at(item.end), at(item.end)];
    if (start === null || !stretch.value) return { item, begins: null };
    const isOne = end === null || end === start;
    const begins = share(start);
    const long = isOne ? 0 : Math.max(0.004, share(end + DAY) - begins);

    return { item, begins, long, isOne, done: item.done === null || item.done === undefined ? null : Math.min(1, Math.max(0, item.done)), dates: isOne ? formatDate(item.start ?? item.end, locale.value) : `${formatDate(item.start, locale.value)} – ${formatDate(item.end, locale.value)}` };
}));
const unknown = computed(() => lines.value.filter(({ begins }) => begins === null).map(({ item }) => item.name));
const now = computed(() => { const time = at(props.today); return time === null || !stretch.value || time < stretch.value.first || time > stretch.value.last ? null : share(time); });
/** Months while there are few, then quarters, then years; weeks where the whole is short. */
const ticks = computed(() => {
    if (!stretch.value) return [];
    const { first, last, long } = stretch.value;
    const days = long / DAY;
    const out = [];
    if (days <= 45) {
        for (let time = Math.ceil(first / DAY) * DAY; time <= last; time += DAY * (days > 21 ? 7 : days > 9 ? 3 : 1)) out.push({ time, text: formatter({ day: 'numeric', month: 'short' }).format(time) });
    } else {
        const step = days < 430 ? 1 : days < 1200 ? 3 : 12;
        const date = new Date(first);
        for (let month = Math.ceil((date.getUTCFullYear() * 12 + date.getUTCMonth()) / step) * step; Date.UTC(0, month) && Date.UTC(Math.floor(month / 12), month % 12) <= last; month += step) {
            const time = Date.UTC(Math.floor(month / 12), month % 12);
            if (time >= first) out.push({ time, text: formatter(step === 12 ? { year: 'numeric' } : { month: 'short', ...(month % 12 === 0 ? { year: 'numeric' } : {}) }).format(time) });
        }
    }

    return out.map((tick) => ({ ...tick, at: share(tick.time) }));
});
const formatter = (options) => daysIn(locale.value === 'ar' ? 'ar-u-nu-latn' : 'en', { timeZone: 'UTC', ...options });
const written = computed(() => thinned(ticks.value.map(({ text }) => text), width.value));
const said = computed(() => [...(unknown.value.length > 0 ? [tn('chart.kit.unknown', unknown.value.length, { n: unknown.value.length, names: say.names(unknown.value) })] : []), ...props.notes]);
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.begins'), t('chart.kit.ends'), t('chart.kit.share')], rows: props.items.map((item) => ({ key: item.key, cells: [item.name, item.start ? formatDate(item.start, locale.value) : say.unknown(), item.end ? formatDate(item.end, locale.value) : say.unknown(), item.done === null || item.done === undefined ? say.unknown() : say.share(item.done, 0)] })) });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :notes="said" :table="table" :height="height" :state="state === 'ready' && (items.length === 0 || !stretch) ? 'empty' : state">
    <div ref="host" class="time">
      <p class="time__scale" dir="ltr" aria-hidden="true"><template v-for="(tick, index) in ticks" :key="tick.time"><span v-if="written.has(index)" :style="{ '--x': tick.at }">{{ tick.text }}</span></template></p>
      <ul>
        <li v-for="line in lines" :key="line.item.key" :class="{ 'is-late': line.item.state === 'late' }">
          <p><component :is="opens(line.item.to) ? 'router-link' : 'span'" class="time__name" :to="opens(line.item.to) ?? undefined"><bdi>{{ line.item.name }}</bdi></component><span class="time__dates">{{ isolateFigures(line.dates ?? say.unknown()) }}</span></p>
          <div v-if="line.begins !== null" dir="ltr" aria-hidden="true">
            <i v-if="line.isOne" class="time__one" :class="{ 'is-done': line.done === 1 }" :style="{ insetInlineStart: percent(line.begins) }" />
            <span v-else class="time__bar" :style="{ insetInlineStart: percent(line.begins), inlineSize: percent(line.long) }"><i v-if="line.done > 0" class="mk is-along" :style="{ inlineSize: percent(line.done) }" /></span>
          </div>
        </li>
      </ul>
      <p class="time__rules" dir="ltr" aria-hidden="true"><i v-for="tick in ticks" :key="tick.time" :style="{ insetInlineStart: percent(tick.at) }" /><b v-if="now !== null" :style="{ insetInlineStart: percent(now) }"><span :class="{ 'is-back': now > 0.8 }">{{ t('chart.kit.today') }}</span></b></p>
    </div>
  </ChartFrame>
</template>

<style scoped>
.time { position: relative; padding-block-end: 22px; }
.time p { margin: 0; }
.time__scale { position: relative; block-size: 24px; container-type: inline-size; color: var(--text-3); font-size: var(--type-0); }
.time__scale span { position: absolute; inset-inline-start: 0; white-space: nowrap; transform: translateX(clamp(0px, calc(var(--x) * 100cqw), calc(100cqw - 100%))); }
.time ul { position: relative; z-index: 1; display: grid; gap: var(--space-3); margin: 0; padding: var(--space-2) 0 0; list-style: none; }
.time li p { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-3); margin-block-end: var(--space-1); }
.time__name, .time__dates { padding-inline: var(--space-1); margin-inline: -4px; border-radius: var(--corner-mark); background: var(--behind); }
.time__name { min-inline-size: 0; color: var(--text); overflow-wrap: anywhere; }
a.time__name { text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.time__dates { color: var(--text-3); font-size: var(--type-0); }
.time li div { position: relative; block-size: 28px; }
.time__bar { position: absolute; inset-block: 0; min-inline-size: 8px; border-radius: var(--corner-small); background: repeating-linear-gradient(135deg, var(--b) 0 2.6px, transparent 2.6px 7px), var(--behind); box-shadow: inset 0 0 0 1.5px color-mix(in srgb, var(--b) 60%, transparent); overflow: hidden; }
.time__bar i { display: block; block-size: 100%; border-radius: var(--corner-small) var(--corner-mark) var(--corner-mark) var(--corner-small); }
.is-late { --a: var(--coral-lit); --b: var(--coral-hue); --c: var(--coral-deep); }
.time__one { position: absolute; inset-block-start: 5px; inline-size: 18px; block-size: 18px; margin-inline-start: -9px; border-radius: 50%; background: var(--behind); box-shadow: 0 0 0 3px var(--behind), inset 0 0 0 4px var(--b); }
.time__one.is-done { background: var(--b); }
.is-late .time__one { border-radius: var(--corner-mark); rotate: 45deg; background: var(--b); }
.time .time__rules { position: absolute; inset: 24px 0 0; }
.time__rules i { position: absolute; inset-block: 0 22px; border-inline-start: 1.5px dotted var(--rest); }
.time__rules b { position: absolute; inset-block: 0 0; border-inline-start: 2px solid var(--now); font-weight: var(--weight-name); }
.time__rules b span { position: absolute; inset-block-end: 0; inset-inline-start: -1px; white-space: nowrap; padding: 1px 10px; border-radius: var(--corner-small); background: var(--now); font-size: var(--type-0); line-height: var(--leading-head); color: var(--on-now); }
.time__rules b span.is-back { inset-inline: auto -1px; }
</style>
