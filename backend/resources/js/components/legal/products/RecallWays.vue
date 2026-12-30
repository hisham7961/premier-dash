<script setup>
/*
 * Recalls beside each other on the one way all of them go: opened, investigated, acted on, closed. A line for each is its row, its
 * drawing and the way to its page: how far it came is as long as its bar, and what it has still to go is hatched. One that turned out
 * not to be needed left the way, and says so.
 *
 * The register is sorted by how far a case came or by the day it was opened; the names over the two columns do it.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import UiIcon from '../../UiIcon.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate } from '../../../lib/format.js';
import { daysBetween } from '../../../lib/legalDuty.js';
import { daysText, RECALL_WAY } from '../../../lib/legalProducts.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    label: { type: String, required: true },
    sort: { type: String, default: null },
    direction: { type: String, default: null },
});
const emit = defineEmits(['sort']);
/** The case that is looked at here or elsewhere on the page. */
const near = defineModel('near', { type: Number, default: null });
const { t, tn, locale } = useI18n();

const named = (state) => t(`legal.products.recalls.state.${state}`);
const lines = computed(() => props.rows.map((row) => {
    const at = RECALL_WAY.indexOf(row.state);
    const opened = today(new Date(row.opened_at));

    return {
        ...row, at, said: named(row.state), hue: { closed: 'teal', not_needed: 'graphite' }[row.state] ?? 'coral',
        kindSaid: t(`legal.products.recalls.kind.${row.kind}`),
        since: isolateFigures(daysText(-daysBetween(opened, today()), { t, tn })), on: formatDate(row.opened_at, locale.value),
    };
}));

const by = (key) => emit('sort', { sort: key, direction: props.sort === key && props.direction === 'desc' ? 'asc' : 'desc' });
const turned = (key) => (props.sort === key ? { 'aria-pressed': true } : { 'aria-pressed': false });
</script>

<template>
  <div class="ways">
    <div class="ways__head">
      <p class="ways__stations" aria-hidden="true"><span v-for="state in RECALL_WAY" :key="state">{{ named(state) }}</span></p>
      <p class="ways__sorts" role="group" :aria-label="t('legal.products.recalls.order')">
        <button v-for="[key, words] in [['state', t('legal.products.recalls.byStep')], ['opened_at', t('legal.products.recalls.opened')]]" :key="key" type="button" v-bind="turned(key)" @click="by(key)">
          {{ words }}<UiIcon v-if="sort === key" :name="direction === 'asc' ? 'sortUp' : 'sortDown'" :size="14" />
        </button>
      </p>
    </div>
    <ol :aria-label="label">
      <li
        v-for="row in lines" :key="row.id" :class="[`hue-${row.hue}`, { 'is-quiet': near !== null && near !== row.id }]"
        @pointerenter="near = row.id" @pointerleave="near = null" @focusin="near = row.id" @focusout="near = null"
      >
        <div class="ways__name">
          <OpenableName :to="`/legal/products/recalls/${row.id}`" class="ways__to"><bdi>{{ row.title }}</bdi></OpenableName>
          <span class="ways__what"><bdi>{{ row.product }}</bdi></span>
          <span class="ways__under"><bdi>{{ row.reference }}</bdi> <span>{{ row.kindSaid }}</span></span>
        </div>
        <span class="ways__way" :class="{ 'is-off': row.at < 0 }" aria-hidden="true">
          <i v-if="row.at !== 0" class="ways__gone" :style="{ inlineSize: `${(Math.max(row.at, 0) / (RECALL_WAY.length - 1)) * 100}%` }" />
          <i v-for="(state, n) in RECALL_WAY" :key="state" class="ways__post" :class="{ 'is-here': n === row.at, 'is-behind': n < row.at }" :style="{ insetInlineStart: `${(n / (RECALL_WAY.length - 1)) * 100}%` }" />
        </span>
        <p class="ways__state">{{ row.said }}</p>
        <p class="ways__on"><b>{{ row.since }}</b> <span class="ways__under">{{ row.on }}</span></p>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.ways { --post: var(--space-5); container-type: inline-size; }
.ways p { margin: 0; }
.ways ol { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.ways li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-3) var(--space-4); align-items: center; transition: opacity var(--time-quick); }
.ways li.is-quiet { opacity: 0.5; }
.ways__head { display: grid; gap: var(--space-2); margin-block-end: var(--space-4); }
.ways__stations { display: none; font-size: var(--type-0); color: var(--text-2); }
.ways__sorts { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
.ways__sorts button { display: inline-flex; align-items: center; gap: var(--space-1); min-block-size: var(--space-6); padding: 0; border: 0; background: none; color: var(--text-2); font: inherit; font-size: var(--type-0); cursor: pointer; }
.ways__sorts button:hover { color: var(--text); text-decoration: underline; text-underline-offset: 3px; }
.ways__sorts [aria-pressed='true'] { color: var(--text); font-weight: var(--weight-name); }
.ways__name { display: grid; grid-column: 1 / -1; line-height: var(--leading-body); overflow-wrap: anywhere; }
.ways__to { justify-self: start; font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.ways__to:hover { text-decoration: underline; text-underline-offset: 3px; }
.ways__what { font-size: var(--type-1); color: var(--text); }
.ways__under { font-size: var(--type-0); color: var(--text-2); }
.ways__under > :first-child:not(:only-child) { margin-inline-end: var(--space-1); }
.ways__way { position: relative; grid-column: 1 / -1; block-size: var(--post); margin-inline: calc(var(--post) / 2); }
.ways__way::before { content: ''; position: absolute; inset-inline: 0; inset-block: calc(50% - var(--space-1)); border-radius: var(--corner-pill); background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 7px); box-shadow: inset 0 0 0 1px var(--rest-lit); }
.ways__gone { position: absolute; inset-inline-start: 0; inset-block: calc(50% - var(--space-1)); border-radius: var(--corner-pill); background: var(--hue); }
.ways__post { position: absolute; inset-block-start: 50%; inline-size: var(--space-4); block-size: var(--space-4); transform: translate(-50%, -50%); border: 2px solid var(--rest-lit); border-radius: var(--corner-pill); background: var(--fill-b); }
[dir='rtl'] .ways__post { transform: translate(50%, -50%); }
.ways__post.is-behind { border-color: var(--hue); background: var(--hue); }
.ways__post.is-here { inline-size: var(--post); block-size: var(--post); border: 5px solid var(--hue); background: var(--text); }
.ways__state { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--hue-ink); }
.ways__on { display: grid; justify-items: end; font-size: var(--type-1); line-height: var(--leading-body); white-space: nowrap; }
.ways__on b { font-weight: var(--weight-name); }
@container (min-width: 620px) {
    .ways li, .ways__head { grid-template-columns: minmax(0, 17rem) minmax(0, 1fr) 6.5rem; gap: 0 var(--space-5); }
    .ways__head { align-items: end; }
    .ways__sorts { grid-area: 1 / 1; }
    .ways__stations { display: grid; grid-area: 1 / 2; grid-template-columns: repeat(4, minmax(0, 1fr)); margin-inline: calc(-1 * (100% - var(--post)) / 6 + var(--post) / 2) !important; text-align: center; }
    .ways__name, .ways__way { grid-column: auto; }
    .ways__state { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .ways__way.is-off { display: none; }
    .is-off + .ways__state { position: static; inline-size: auto; block-size: auto; clip-path: none; grid-area: 1 / 2; color: var(--text-2); }
    .ways__on { grid-area: 1 / 3; }
}
</style>
