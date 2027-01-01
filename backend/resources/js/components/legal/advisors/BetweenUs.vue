<script setup>
/*
 * What went between the business and its adviser along the days of the engagement: over its band what the adviser asked for, under it what the
 * adviser was asked, each from the day it was asked. What was answered steps back; what is open is whole until today and hatched to the day
 * it is needed by, and coral once that day is behind. Time runs from left to right in both languages.
 *
 * A mark says itself under the drawing when it is pointed at or reached by key, and a press leads to its row (`#request-5`, `#review-7`).
 */
import { computed, ref } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { dayOn, formatDate, formatMonthOfYear } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { recordName } from '../../../lib/advice.js';
import { glide } from '../../../lib/motion.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `from`, `until`, `state`, `requests` and `reviews` of an engagement. */
    engagement: { type: Object, required: true },
    today: { type: String, required: true },
    /** Read by the adviser: both sides are named from where they stand. */
    own: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const near = ref(null);

const dayOf = (value) => Math.round(Date.parse(`${dayOn(value)}T00:00:00Z`) / 86_400_000);
const now = computed(() => dayOf(props.today));
const over = computed(() => ['ended', 'revoked'].includes(props.engagement.state));
const last = computed(() => (props.engagement.ended_at ? dayOf(props.engagement.ended_at) : dayOf(props.engagement.until)));

const told = (one, kind) => {
    const due = kind === 'request' ? one.needed_on : one.wanted_by;
    const isOpen = one.state === 'open';
    const end = one.answered_at ?? one.closed_at;
    const from = dayOf(one.asked_at);
    const isLate = isOpen && due && dayOf(due) < now.value;

    return {
        key: `${kind}-${one.id}`,
        name: kind === 'request' ? one.title : recordName(one.subject, { t, locale: locale.value }),
        from,
        till: isOpen ? Math.max(now.value, due ? dayOf(due) : 0) : end ? dayOf(end) : from,
        look: !isOpen ? 'done' : isLate ? 'late' : 'open',
        says: inOneLine([
            t('legal.adviser.between.asked', { date: formatDate(one.asked_at, locale.value) }),
            isOpen && due && t(kind === 'request' ? 'legal.adviser.neededOn' : 'legal.adviser.wantedBy', { date: formatDate(due, locale.value) }),
            !isOpen && one.answered_at && t('legal.adviser.between.answered', { date: formatDate(one.answered_at, locale.value) }),
        ], locale.value),
    };
};
const sides = computed(() => [
    { key: 'request', hue: 'amber', name: t(props.own ? 'legal.portal.requests.title' : 'legal.adviser.requests'), all: props.engagement.requests },
    { key: 'review', hue: 'sky', name: t(props.own ? 'legal.portal.tabs.reviews' : 'legal.adviser.reviews'), all: props.engagement.reviews },
].map((side) => ({ ...side, items: side.all.filter(({ state }) => ['open', 'answered', 'closed'].includes(state)).map((one) => told(one, side.key)).sort((a, b) => a.from - b.from) })).filter(({ items }) => items.length > 0));

const all = computed(() => sides.value.flatMap(({ items }) => items));
const first = computed(() => Math.min(dayOf(props.engagement.from), ...all.value.map(({ from }) => from)));
const end = computed(() => Math.max(last.value, now.value, ...all.value.map(({ till }) => till)) + 2);
const at = (day) => ((day - first.value) / (end.value - first.value)) * 100;
const stem = computed(() => (now.value >= first.value && now.value <= end.value ? at(now.value) : null));

/** As few rows as they need: each goes into the first whose last mark ended before it begins. */
const NARROW = 5;
const lanes = computed(() => sides.value.map((side) => {
    const free = [];

    return {
        ...side,
        marks: side.items.map((one) => {
            const x = at(one.from);
            const long = Math.max(NARROW, at(one.till) - x);
            let row = free.findIndex((ends) => ends <= x);
            if (row === -1) row = free.length;
            free[row] = x + long + 1;
            const split = one.look === 'open' && stem.value !== null ? Math.min(1, Math.max(0, (stem.value - x) / long)) : 1;

            return { ...one, row, x: Math.min(x, 100 - long), long, split };
        }),
        rows: free.length,
    };
}));

/** In a narrow piece the name of a side stands after the stem of today where that is near the edge it would begin at, and never under it. */
const clear = computed(() => {
    if (stem.value === null) return 0;
    const before = locale.value === 'ar' ? 100 - stem.value : stem.value;

    return before < 50 ? before : 0;
});

const months = computed(() => {
    const list = [];
    const day = new Date(first.value * 86_400_000);
    day.setUTCDate(1);
    while (day.setUTCMonth(day.getUTCMonth() + 1) / 86_400_000 < end.value) list.push(day.toISOString().slice(0, 10));
    const step = Math.ceil(list.length / 6);

    return list.filter((_, n) => n % step === 0).map((on) => ({ on, x: at(dayOf(on)), name: formatMonthOfYear(on, locale.value) })).filter(({ x }) => (stem.value === null || Math.abs(x - stem.value) > 9) && x < 95);
});
const band = computed(() => {
    const [from, to] = [at(dayOf(props.engagement.from)), at(last.value)];
    if (over.value) return [{ key: 'over', look: 'empty', x: from, to }];
    if (props.engagement.state === 'not_begun') return [{ key: 'ahead', look: 'open', x: from, to }];

    return [{ key: 'gone', look: 'full', x: from, to: stem.value }, { key: 'left', look: 'full', x: stem.value, to }];
});
const chosen = computed(() => all.value.find(({ key }) => key === near.value) ?? null);
const has = (look) => all.value.some((one) => one.look === look);
const toRow = (key) => {
    const row = document.getElementById(key);
    row?.scrollIntoView({ block: 'center', behavior: glide() });
};
</script>

<template>
  <div class="between" :style="{ '--clear': `${clear}%` }">
    <p class="between__months" dir="ltr" aria-hidden="true">
      <b v-if="stem !== null" :style="{ insetInlineStart: `${stem}%` }"><bdi>{{ t('legal.shared.today') }}</bdi></b>
      <i v-for="month in months" :key="month.on" :style="{ insetInlineStart: `${month.x}%` }"><bdi>{{ month.name }}</bdi></i>
    </p>
    <div class="between__field">
      <i v-if="stem !== null" class="between__stem" dir="ltr" aria-hidden="true"><i :style="{ insetInlineStart: `${stem}%` }" /></i>
      <template v-for="(side, n) in lanes" :key="side.key">
        <div v-if="n === 1 || (lanes.length === 1 && side.key === 'review')" class="between__band" dir="ltr" aria-hidden="true">
          <Stretch v-for="part in band" :key="part.key" :look="part.look" hue="orchid" :round="6" :class="`is-${part.key}`" :style="{ insetInlineStart: `${part.x}%`, inlineSize: `${part.to - part.x}%` }" />
        </div>
        <section class="between__side" :class="`hue-${side.hue}`">
          <h3>{{ side.name }}</h3>
          <div class="between__marks" dir="ltr" :style="{ '--rows': side.rows }">
            <button
              v-for="one in side.marks" :key="one.key" type="button" class="between__mark" :class="[`is-${one.look}`, { 'is-quiet': near !== null && near !== one.key }]"
              :style="{ insetInlineStart: `${one.x}%`, inlineSize: `${one.long}%`, '--row': one.row }" :aria-label="inOneLine([one.name, one.says], locale)"
              @pointerenter="near = one.key" @pointerleave="near = null" @focus="near = one.key" @blur="near = null" @click="toRow(one.key)"
            >
              <Stretch v-if="one.split > 0" :hue="one.look === 'late' ? 'coral' : side.hue" :round="7" :style="{ inlineSize: `${one.split * 100}%` }" />
              <Stretch v-if="one.split < 1" look="open" :hue="side.hue" :round="7" :style="{ inlineSize: `${(1 - one.split) * 100}%` }" />
            </button>
          </div>
        </section>
        <div v-if="lanes.length === 1 && side.key === 'request'" class="between__band" dir="ltr" aria-hidden="true">
          <Stretch v-for="part in band" :key="part.key" :look="part.look" hue="orchid" :round="6" :class="`is-${part.key}`" :style="{ insetInlineStart: `${part.x}%`, inlineSize: `${part.to - part.x}%` }" />
        </div>
      </template>
      <div v-if="lanes.length === 0" class="between__band" dir="ltr" aria-hidden="true">
        <Stretch v-for="part in band" :key="part.key" :look="part.look" hue="orchid" :round="6" :class="`is-${part.key}`" :style="{ insetInlineStart: `${part.x}%`, inlineSize: `${part.to - part.x}%` }" />
      </div>
    </div>
    <p v-if="chosen" class="between__said" aria-hidden="true"><b dir="auto">{{ chosen.name }}</b> {{ isolateFigures(chosen.says) }}</p>
    <ul v-else-if="all.length > 0" class="between__key" aria-hidden="true">
      <li v-if="has('open')"><Stretch hue="graphite" :round="5" /><Stretch look="open" hue="graphite" :round="5" />{{ t('legal.adviser.between.open') }}</li>
      <li v-if="has('late')"><Stretch hue="coral" :round="5" />{{ t('legal.adviser.between.late') }}</li>
      <li v-if="has('done')"><Stretch hue="graphite" :round="5" class="is-done" />{{ t('legal.adviser.between.done') }}</li>
    </ul>
  </div>
</template>

<style scoped>
.between { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.between p, .between h3 { margin: 0; }
.between__months { position: relative; block-size: var(--space-5); font-size: var(--type-0); color: var(--text-3); }
.between__months > * { position: absolute; transform: translateX(-50%); font-style: normal; white-space: nowrap; }
.between__months b { font-weight: var(--weight-name); color: var(--text); }
.between__field { position: relative; display: grid; gap: var(--space-3); }
.between__stem { position: absolute; inset: 0; pointer-events: none; }
.between__stem i { position: absolute; inset-block: 0; inline-size: 2px; margin-inline-start: -1px; background: var(--text); }
.between__side { display: grid; gap: var(--space-2); }
.between__side h3 { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--hue-ink); }
@container (max-width: 480px) { .between__side h3 { position: relative; inset-inline-start: calc(var(--clear) + min(var(--space-2), var(--clear))); max-inline-size: calc(100% - var(--clear) - var(--space-2)); } }
.between__band + .between__side { grid-template-rows: auto auto; }
.between__band { position: relative; block-size: var(--space-3); }
.between__band .stretch { position: absolute; block-size: 100%; }
.between__marks { --step: calc(var(--space-5) + var(--space-1)); position: relative; block-size: calc(var(--rows) * var(--step)); }
.between__mark { position: absolute; inset-block-start: calc(var(--row) * var(--step)); display: flex; block-size: var(--step); padding: var(--space-1) 0; border: 0; border-radius: var(--corner-pill); background: none; cursor: pointer; transition: opacity var(--time-quick); }
.between__mark .stretch { block-size: 100%; }
.is-gone, .is-done > .stretch, .stretch.is-done { opacity: 0.4; }
.between__mark.is-quiet { opacity: 0.35; }
.between__said, .between__key { min-block-size: var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.between__said b { margin-inline-end: var(--space-2); font-weight: var(--weight-name); color: var(--text); }
.between__key { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-0); }
.between__key li { display: inline-flex; align-items: center; gap: var(--space-2); }
.between__key .stretch { inline-size: var(--space-5); block-size: var(--space-3); }
.between__key .stretch + .stretch { margin-inline-start: calc(var(--space-2) * -1); }
</style>
