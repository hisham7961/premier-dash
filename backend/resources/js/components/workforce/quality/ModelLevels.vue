<script setup>
/*
 * Which model is good enough for which kind of work, one rail a kind on one scale: from the mark on, where the rail is teal, an answer is good enough
 * for that work, and each model stands where its right answers put it. A ring says that nothing can be said by it yet: it was asked long ago, or
 * too little. A kind that is pressed is told in full beside, or on a phone under its own rail.
 */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { bestFirst, shareText } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The lines of `GET quality/models`. */
    kinds: { type: Array, required: true },
    /** The code of the kind that is told, or null. */
    chosen: { type: String, default: null },
    /** The codes of those that are never handed to a cheaper model. */
    guarded: { type: Array, default: () => [] },
});
defineEmits(['choose']);
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.models.${key}`, values);
const nameOf = (one) => asWritten(inLocale(one, 'name', locale.value));
/** The scale begins a step under the lowest that stands on it, so that what lies close together is told apart. */
const from = computed(() => Math.max(0, Math.floor(Math.min(...props.kinds.flatMap(({ floor, models }) => [floor, ...models.filter(({ share }) => share !== null).map(({ share }) => Number(share))])) / 10) * 10 - 10));
const at = (share) => `${((Number(share) - from.value) / (100 - from.value)) * 100}%`;
/** Asked, and nothing that was answered says how many were right. */
const wasAsked = (one) => one.share !== null || one.evaluated_on !== null;
/** A model nobody asked about any kind stands on no rail and is named once under them all. */
const isKnown = (id) => props.kinds.some(({ models }) => models.some((one) => one.id === id && wasAsked(one)));
const never = computed(() => [...new Map(props.kinds.flatMap(({ models }) => models).filter(({ id }) => !isKnown(id)).map((one) => [one.id, nameOf(one)])).values()]);
const hasAny = computed(() => props.kinds.some(({ models }) => models.some(({ state }) => state.code === 'good_enough')));
const rows = computed(() => props.kinds.map(({ kind, floor, models }) => ({
    code: kind.code, name: saidIn(kind, locale.value), floor: shareText(floor, locale.value), part: (floor - from.value) / (100 - from.value), isGuarded: props.guarded.includes(kind.code),
    fits: formatList(models.filter(({ state }) => state.code === 'good_enough').map(nameOf), locale.value),
    lanes: bestFirst(models.filter(({ id }) => isKnown(id))).map((one) => ({
        id: one.id, name: nameOf(one), state: one.state.code, said: one.share === null ? (wasAsked(one) ? t('strategy.parts.notKnown') : word('never')) : shareText(one.share, locale.value), at: one.share === null ? '0%' : at(one.share),
    })),
})));
const steps = computed(() => [from.value, (from.value + 100) / 2, 100]);
</script>

<template>
  <div class="levels" :class="{ 'is-empty': rows.every(({ lanes }) => lanes.length === 0) }">
    <p v-if="!hasAny" class="levels__none">{{ word('noneAnywhere') }}</p>
    <ul>
      <li v-for="row in rows" :key="row.code" :class="{ 'is-chosen': row.code === chosen }">
        <button type="button" :aria-pressed="row.code === chosen" @click="$emit('choose', row.code)">
          <span class="levels__kind">
            <span>{{ row.name }}<UiIcon v-if="row.isGuarded" name="locked" :size="14" :label="word('neverCheaper')" /></span>
            <b v-if="hasAny" :class="{ 'is-none': !row.fits }">{{ row.fits || word('noneFits') }}</b>
          </span>
          <span class="levels__rail" :style="{ '--floor': `${row.part * 100}%`, '--floor-part': row.part }">
            <span class="levels__floor"><small><span class="sr-only">{{ word('floor') }}</span>{{ ' ' }}{{ isolateFigures(row.floor) }}</small></span>
            <span v-for="lane in row.lanes" :key="lane.id" class="levels__lane" :class="`is-${lane.state}`" :style="{ '--at': lane.at }"><span><bdi>{{ lane.name }}</bdi>{{ ' ' }}<b>{{ isolateFigures(lane.said) }}</b></span><span aria-hidden="true"><i /></span></span>
          </span>
        </button>
        <slot v-if="row.code === chosen" name="told" />
      </li>
    </ul>
    <p class="levels__scale" aria-hidden="true"><span v-for="step in steps" :key="step">{{ isolateFigures(shareText(step, locale)) }}</span></p>
    <p class="levels__key">
      <span><i class="levels__zone" aria-hidden="true" />{{ word('zone') }}</span>
      <span v-if="guarded.length > 0"><UiIcon name="locked" :size="14" />{{ word('neverCheaper') }}</span>
      <span v-if="never.length > 0">{{ word('neverAsked', { names: formatList(never, locale) }) }}</span>
    </p>
  </div>
</template>

<style scoped>
div.levels { --kind: 160px; --names: 176px; display: flex; flex-direction: column; gap: var(--space-3); flex: 1 1 auto; min-inline-size: 0; }
div.levels.is-empty { --names: 0px; }
.is-empty .levels__rail { min-block-size: 56px; }
.levels ul { display: grid; grid-auto-rows: minmax(0, auto); flex: 1 1 auto; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.levels p { margin: 0; }
.levels__none { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
.levels button { display: grid; grid-template-columns: var(--kind) minmax(0, 1fr); align-items: center; gap: var(--space-4); inline-size: 100%; block-size: 100%; padding: var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.levels button:hover, .is-chosen button { background: var(--up); }
.levels__kind { display: grid; gap: var(--space-1); min-inline-size: 0; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.levels__kind > span { display: inline-flex; align-items: center; gap: var(--space-2); }
.levels__kind:not(:has(b)) { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.levels__kind b { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.levels__kind .is-none { color: var(--text-3); }
.levels__rail { position: relative; display: grid; grid-template-rows: 16px; grid-auto-rows: minmax(26px, 1fr); block-size: 100%; min-block-size: 64px; }
.levels__floor { position: relative; margin-inline-start: var(--names); }
.levels__floor small { position: absolute; inset-inline-start: var(--floor); font-size: var(--type-0); line-height: var(--leading-tight); color: var(--text-3); }
.levels__rail::before, .levels__rail::after { content: ''; position: absolute; inset-block: 16px 0; inset-inline: var(--names) 0; border-radius: var(--corner-small); background: var(--rest); }
.levels__rail::after { border-start-start-radius: 0; border-end-start-radius: 0; inset-inline-start: calc(var(--names) + (100% - var(--names)) * var(--floor-part)); border-inline-start: 2px solid var(--teal-hue); background: color-mix(in srgb, var(--teal-hue) 26%, transparent); }
.levels__lane { position: relative; z-index: 1; display: grid; grid-template-columns: var(--names) minmax(0, 1fr); align-items: center; font-size: var(--type-1); line-height: var(--leading-tight); }
.levels__lane > :first-child { display: flex; justify-content: space-between; gap: var(--space-2); padding-inline-end: var(--space-3); color: var(--text-2); overflow-wrap: anywhere; }
.levels__lane b { font-weight: var(--weight-figure); color: var(--text); white-space: nowrap; }
.levels__lane > :last-child { position: relative; block-size: 2px; }
.levels__lane > :last-child::before { content: ''; position: absolute; inset-block: 0; inset-inline: 0 calc(100% - var(--at)); background: var(--dyed); opacity: 0.55; }
.levels__lane i { position: absolute; inset-block-start: -7px; inset-inline-start: var(--at); inline-size: 16px; block-size: 16px; margin-inline-start: calc(-1 * var(--space-2)); border-radius: var(--corner-pill); background: var(--dyed); }
.levels .is-good_enough { --dyed: var(--teal-hue); }
.levels .is-not_good_enough { --dyed: var(--coral-hue); }
.levels .is-cannot_say { --dyed: var(--text-3); }
.levels .is-cannot_say i { border: 2px dashed var(--text-2); background: var(--rest); }
.levels .levels__scale { display: flex; justify-content: space-between; margin-inline-start: calc(var(--kind) + var(--names) + var(--space-4) + var(--space-3)); margin-inline-end: var(--space-3); font-size: var(--type-0); color: var(--text-3); }
.levels__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.levels__key > span { display: inline-flex; align-items: center; gap: var(--space-2); }
.levels__zone { inline-size: 18px; block-size: 12px; border-inline-start: 2px solid var(--teal-hue); background: color-mix(in srgb, var(--teal-hue) 26%, transparent); }
@media (max-width: 640px) {
    div.levels { --kind: 0px; --names: 148px; }
    div.levels.is-empty { --names: 0px; }
    .levels__none { font-size: var(--type-4); }
    .levels button { grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding-inline: 0; }
    .levels button:hover, .is-chosen button { background: none; }
    .levels__kind { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); }
    .levels .levels__scale { margin-inline: var(--names) 0; }
    .levels button { block-size: auto; }
    .levels__rail { grid-auto-rows: minmax(34px, auto); }
}
</style>
