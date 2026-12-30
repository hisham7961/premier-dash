<script setup>
/*
 * The work of a plan on its months: when each begins and is due, and its milestones. What has been worked on is solid up
 * to today, and what still lies ahead is hatched. The days run from left to right in both languages. The list beneath says the
 * same in words with all that belongs to it, so a screen reader is not given this twice and a phone does without it.
 */
import { computed } from 'vue';
import { formatBucket, formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { WORK_TONES } from '../../../lib/strategy/plans.js';

const props = defineProps({
    lines: { type: Array, required: true },
    /** The day of the company, drawn as a line. */
    today: { type: String, required: true },
});

const { t, locale } = useI18n();
const DAY = 86_400_000;
const at = (day) => Date.parse(`${day}T00:00:00Z`);
const dated = computed(() => props.lines.filter((one) => one.starts_on && one.due_on));

/** From the first of the first month to the end of the last. */
const span = computed(() => {
    const [first, last] = [new Date(Math.min(...dated.value.map((one) => at(one.starts_on)))), new Date(Math.max(...dated.value.map((one) => at(one.due_on))))];

    return { from: Date.UTC(first.getUTCFullYear(), first.getUTCMonth(), 1), to: Date.UTC(last.getUTCFullYear(), last.getUTCMonth() + 1, 1) };
});
const place = (time) => ((time - span.value.from) / (span.value.to - span.value.from)) * 100;

const months = computed(() => {
    const all = [];
    const start = new Date(span.value.from);
    for (let index = 0; ; index += 1) {
        const time = Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + index, 1);
        if (time >= span.value.to) break;
        all.push(time);
    }
    const every = Math.ceil(all.length / 8);

    return all.map((time, index) => ({ time, from: place(time), label: index % every === 0 ? formatBucket(new Date(time).toISOString().slice(0, 10), 'month', locale.value) : null }));
});
const now = computed(() => { const where = place(at(props.today)); return where >= 0 && where <= 100 ? where : null; });
const bars = computed(() => dated.value.map((one) => {
    const [from, to] = [place(at(one.starts_on)), place(at(one.due_on) + DAY)];
    const state = one.step.state.value;
    const gone = state === 'done' ? to : ['not_begun', 'dropped'].includes(state) ? from : Math.min(to, Math.max(from, place(at(props.today))));

    return {
        key: one.key, name: one.name, tone: one.is_late ? 'danger' : WORK_TONES[one.step.state.value], from, wide: Math.max(to - from, 1), gone: Math.max(gone - from, 0),
        stones: one.milestones.map((stone) => ({ key: stone.key, from: place(at(stone.on)), done: stone.step?.state.value === 'done', says: `${stone.name}, ${formatDate(stone.on, locale.value)}` })),
    };
}));
</script>

<template>
  <div v-if="bars.length > 1" class="bars" aria-hidden="true">
    <div class="bars__row bars__months">
      <span class="bars__name" />
      <div class="bars__track" dir="ltr"><span v-for="month in months" :key="month.time" :style="{ insetInlineStart: `${month.from}%` }"><bdi>{{ month.label }}</bdi></span></div>
    </div>
    <div v-for="bar in bars" :key="bar.key" class="bars__row">
      <span class="bars__name"><bdi>{{ bar.name }}</bdi></span>
      <div class="bars__track" dir="ltr">
        <i v-for="month in months" :key="month.time" class="bars__line" :style="{ insetInlineStart: `${month.from}%` }" />
        <span class="bars__bar" :style="{ insetInlineStart: `${bar.from}%`, inlineSize: `${bar.wide}%` }" />
        <span v-if="bar.gone > 0" class="bars__bar bars__gone" :class="`bars__gone--${bar.tone}`" :style="{ insetInlineStart: `${bar.from}%`, inlineSize: `${bar.gone}%` }" />
        <span v-for="stone in bar.stones" :key="stone.key" class="bars__stone" :class="{ 'bars__stone--done': stone.done }" :title="stone.says" :style="{ insetInlineStart: `${stone.from}%` }" />
        <i v-if="now !== null" class="bars__now" :style="{ insetInlineStart: `${now}%` }" />
      </div>
    </div>
    <p class="bars__how">{{ t('strategy.plans.work.barsNote') }}</p>
  </div>
</template>

<style scoped>
.bars { padding: var(--space-4) var(--space-4); background: var(--tile); border-radius: var(--corner-tile); }
.bars__row { display: grid; grid-template-columns: 12rem minmax(0, 1fr); gap: var(--space-3); align-items: center; min-height: 38px; }
.bars__name { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text); overflow: hidden; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow-wrap: anywhere; }
.bars__track { position: relative; align-self: stretch; }
.bars__months .bars__track span { position: absolute; inset-block-start: 8px; font-size: var(--type-0); white-space: nowrap; color: var(--text-3); }
.bars__line, .bars__now { position: absolute; inset-block: 0; border-inline-start: 1px solid var(--line); }
.bars__now { border-inline-start: 2px dashed var(--text-3); }
.bars__bar { position: absolute; inset-block: 10px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 6px); }
.bars__gone { background: var(--text-3); }
.bars__gone--warning { background: var(--watch); }
.bars__gone--danger { background: var(--critical); }
.bars__stone { position: absolute; inset-block-start: calc(50% - 6px); inline-size: 12px; block-size: 12px; margin-inline-start: calc(-1 * var(--space-2)); rotate: 45deg; background: var(--tile); border: 2px solid var(--text); }
.bars__stone--done { background: var(--text); }
.bars__how { margin: var(--space-2) 0 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
@media (max-width: 760px) { .bars { display: none; } }
</style>
