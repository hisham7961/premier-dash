<script setup>
/*
 * Papers of products along their days: a line each, so that the row is the drawing and the way to its file.
 *
 * Today is one stem through all of them. What ended stands before it in coral, as long as it has been missing; what still holds
 * runs from today to its last day in amber. Time runs from left to right in both languages.
 *
 * `items`: { key, name, under, days, on, to }; without `to` the name leads nowhere. `ahead` is how many days the measure reaches at the
 * least. The slot `act` holds what can be done about one of them from here.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { daysText } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    items: { type: Array, required: true },
    label: { type: String, required: true },
    ahead: { type: Number, default: 90 },
});
const near = defineModel('near', { type: String, default: null });
const { t, tn, locale } = useI18n();

/** Room is left on both sides, so that a paper that ended yesterday is still a mark. */
const first = computed(() => Math.min(-6, ...props.items.map(({ days }) => days)));
const last = computed(() => Math.max(props.ahead, ...props.items.map(({ days }) => days)));
const at = (day) => ((day - first.value) / (last.value - first.value)) * 100;
const today = computed(() => at(0));
const step = computed(() => [30, 90, 180, 365].find((days) => last.value / days <= 4) ?? 730);
const measure = computed(() => Array.from({ length: Math.floor(last.value / step.value) }, (_, i) => (i + 1) * step.value));
const rows = computed(() => props.items.map((one) => ({
    ...one, hue: one.days < 0 ? 'coral' : 'amber', far: isolateFigures(daysText(one.days, { t, tn })),
    from: Math.min(at(one.days), today.value), long: Math.abs(at(one.days) - today.value),
})));
</script>

<template>
  <div class="ends" :class="{ 'ends--acts': $slots.act }">
    <p class="ends__measure" aria-hidden="true">
      <span class="ends__days" dir="ltr">
        <b :style="{ insetInlineStart: `${today}%` }"><bdi>{{ t('legal.shared.today') }}</bdi></b>
        <i v-for="day in measure" :key="day" class="num" :style="{ insetInlineStart: `${at(day)}%` }">{{ formatNumber(day, { locale }) }}</i>
      </span>
    </p>
    <ol :aria-label="label">
      <li
        v-for="row in rows" :key="row.key" :class="[`hue-${row.hue}`, { 'is-quiet': near !== null && near !== row.key }]"
        @pointerenter="near = row.key" @pointerleave="near = null" @focusin="near = row.key" @focusout="near = null"
      >
        <p class="ends__name">
          <OpenableName :to="row.to" class="ends__to"><bdi>{{ row.name }}</bdi></OpenableName>
          <span v-if="row.under" class="ends__under">{{ row.under }}</span>
        </p>
        <span class="ends__lane" dir="ltr" aria-hidden="true">
          <i class="ends__bar" :style="{ insetInlineStart: `${row.from}%`, inlineSize: `max(var(--space-3), ${row.long}%)` }" />
          <i class="ends__today" :style="{ insetInlineStart: `${today}%` }" />
        </span>
        <p class="ends__on"><b>{{ row.far }}</b><span class="ends__under">{{ formatDate(row.on, locale) }}</span></p>
        <div v-if="$slots.act" class="ends__act"><slot name="act" :row="row" /></div>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.ends { container-type: inline-size; }
.ends ol { margin: 0; padding: 0; list-style: none; }
.ends li, .ends__measure { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-4); margin: 0; align-items: center; }
.ends li { padding-block: var(--space-2); transition: opacity var(--time-quick); }
.ends li.is-quiet { opacity: 0.5; }
.ends p { margin: 0; }
.ends__name, .ends__on { display: grid; line-height: var(--leading-body); }
.ends__to { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.ends__to:hover { text-decoration: underline; text-underline-offset: 3px; }
.ends__under { font-size: var(--type-0); color: var(--text-2); }
.ends__on { grid-area: 1 / 2; justify-items: end; font-size: var(--type-1); white-space: nowrap; }
.ends__on b { font-weight: var(--weight-name); color: var(--hue-ink); }
.ends__lane { position: relative; grid-area: 2 / 1 / auto / -1; block-size: var(--space-5); }
.ends__lane::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: 50%; border-block-start: 1px solid var(--edge); }
.ends__bar { position: absolute; inset-block: calc(50% - var(--space-2)); border-radius: var(--corner-pill); background: var(--hue); }
.ends__today { position: absolute; inset-block: 0; inline-size: 2px; margin-inline-start: -1px; background: var(--text); }
.ends--acts :is(li, .ends__measure) { grid-template-columns: minmax(0, 1fr) 9rem; }
.ends--acts .ends__days { grid-column: 1; }
.ends--acts .ends__lane { grid-area: 2 / 1 / auto / 2; }
.ends__act { grid-area: 2 / 2; justify-self: end; }
.ends__measure { font-size: var(--type-0); color: var(--text-3); }
.ends__days { position: relative; grid-column: 1 / -1; block-size: var(--space-5); }
.ends__days > * { position: absolute; transform: translateX(-50%); font-style: normal; white-space: nowrap; }
.ends__days > i:last-child { transform: translateX(-100%); }
.ends__days b { font-weight: var(--weight-name); color: var(--text); }
@container (min-width: 560px) {
    .ends li, .ends__measure { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) 7.5rem; }
    .ends__on { grid-area: 1 / 3; }
    .ends__today { inset-block: calc(var(--space-2) * -1); }
    .ends__lane { grid-area: 1 / 2; block-size: 100%; min-block-size: var(--space-6); }
    .ends__days { grid-column: 2; }
    .ends--acts :is(li, .ends__measure) { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) 7.5rem 9rem; }
    .ends--acts .ends__days { grid-column: 2; }
    .ends--acts .ends__lane { grid-area: 1 / 2; }
    .ends__act { grid-area: 1 / 4; }
}
</style>
