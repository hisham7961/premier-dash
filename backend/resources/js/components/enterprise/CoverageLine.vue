<script setup>
/*
 * What this answer rests on, in one word that opens: whether everything is there, up to when, and what is not. Behind it
 * every source, what the answer does not know, whose it leaves out and how it was worked out.
 *
 * It is the state of the data of this centre, so it stands where the state of the data stands on every other page of
 * the product — in the command bar — and not as a bar of its own over the first figure.
 */
import { computed } from 'vue';
import DropMenu from '../ui/DropMenu.vue';
import SourcesCovered from './SourcesCovered.vue';
import StatusChip from '../StatusChip.vue';
import { isolateFigures } from '../figureText.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../lib/format.js';
import { CARRIES } from '../../lib/enterprise/tones.js';
import { daysOf, sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The whole answer, as the server sent it. */
    told: { type: Object, required: true },
});
const { t, tn, locale } = useI18n();

const STATES = { ready: 'positive', partial: 'warning', stale: 'warning', empty: 'neutral', withheld: 'neutral', unavailable: 'neutral' };
/** What has no colour of its own still has a shape: on a phone the mark alone stands in the bar. */
const SHAPES = { empty: 'info', unavailable: 'info', withheld: 'locked' };
const n = (count) => ({ n: formatNumber(count, { locale: locale.value }) });
/** One that never told anything is not something this rests on. */
const there = computed(() => props.told.coverage.filter(({ state }) => state !== 'unavailable').length);
const weak = computed(() => props.told.coverage.filter(({ state }) => CARRIES[state] !== 'good').length + props.told.asked.left_out.length + props.told.gaps.length);
/** What was asked, because a figure without its days and its tax is not a figure. */
const asked = computed(() => {
    const { days, against, against_is: kind, tax_basis: tax, currency } = props.told.asked;

    return [
        props.told.view.is_of_days ? daysOf(days, locale.value) : null,
        against ? t(`enterprise.ground.against.${kind}Days`, { days: daysOf(against, locale.value) }) : null,
        t(`enterprise.ground.tax.${tax}`),
        currency ? t('enterprise.ground.inCurrency', { currency }) : t('enterprise.ground.eachItsOwn'),
    ].filter(Boolean);
});
/**
 * In the bar the state is a word, and beside it only how many things there are to know, which is what decides whether
 * anybody opens it. What it rests on and how old it is are the first line behind it: a bar that grows with the length
 * of a sentence pushes the whole page sideways.
 */
const line = computed(() => (weak.value > 0 ? [tn('enterprise.ground.toKnow', weak.value, n(weak.value))] : []));
/** It is called what is written on it. */
const called = computed(() => [t(`enterprise.ground.state.${props.told.state}`), ...line.value].join(locale.value === 'ar' ? '، ' : ', '));
const rests = computed(() => [
    there.value > 0 ? tn('enterprise.ground.restsOn', there.value, n(there.value)) : null,
    props.told.as_of ? t('enterprise.ground.asOf', { at: formatDateTime(props.told.as_of, locale.value) }) : null,
].filter(Boolean));
</script>

<template>
  <DropMenu class="rests" :class="`rests--${told.state}`" :label="called">
    <template #opener>
      <StatusChip :tone="STATES[told.state] ?? 'neutral'" :icon="SHAPES[told.state] ?? null" :label="t(`enterprise.ground.state.${told.state}`)" />
      <span v-for="one in line" :key="one" class="figures rests__word">{{ isolateFigures(one) }}</span>
    </template>
    <div class="rests__all">
      <p class="rests__state"><StatusChip :tone="STATES[told.state] ?? 'neutral'" :icon="SHAPES[told.state] ?? null" :label="t(`enterprise.ground.state.${told.state}`)" /></p>
      <p v-if="rests.length > 0" class="rests__asked rests__asked--first"><span v-for="one in rests" :key="one" class="figures">{{ isolateFigures(one) }}</span></p>
      <p class="rests__asked"><span v-for="one in asked" :key="one" class="figures">{{ isolateFigures(one) }}</span></p>
      <SourcesCovered v-if="told.coverage.length > 0" :sources="told.coverage" :companies="told.asked.companies" />
      <template v-if="told.gaps.length > 0">
        <h3>{{ t('enterprise.ground.gaps') }}</h3>
        <ul><li v-for="gap in told.gaps" :key="gap.text">{{ isolateFigures(sentenceOf(gap, locale)) }}</li></ul>
      </template>
      <template v-if="told.asked.left_out.length > 0">
        <h3>{{ t('enterprise.ground.leftOut') }}</h3>
        <ul><li v-for="one in told.asked.left_out" :key="one.id"><bdi>{{ inLocale(one, 'name', locale) }}</bdi>: {{ isolateFigures(one.says?.[locale] ?? one.says?.en) }}</li></ul>
      </template>
      <template v-if="told.method">
        <h3>{{ t('enterprise.ground.method') }}</h3>
        <p>{{ isolateFigures(sentenceOf(told.method, locale)) }}</p>
      </template>
    </div>
  </DropMenu>
</template>

<style scoped>
.rests { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
/* The bar is one row and keeps its height and its width whatever the answer says. */
.rests :deep(.drop__opener) { gap: var(--space-2); min-height: 48px; max-inline-size: 22rem; background: var(--tile); }
.rests :deep(.drop__opener > *) { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rests :deep(.drop__opener:hover) { background: var(--up); }
.rests--partial :deep(.drop__opener), .rests--stale :deep(.drop__opener) { color: var(--watch); }
.rests__all { max-inline-size: 36rem; padding: var(--space-1) var(--space-4) var(--space-4); }
.rests__asked { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0; }
.rests__asked--first { color: var(--text); font-weight: 500; }
.rests h3 { margin: var(--space-3) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.rests ul { margin: 0; padding-inline-start: var(--space-4); }
.rests :deep(.sources) { padding: 0; }
.rests p { margin: 0; max-width: 68ch; }
/* In a narrow bar the state is the word alone; what stands with it is in the menu behind it. */
/* On a phone the mark says it in its colour and shape, as the state of the figures does on every page; its word is heard, and stands at the head of what opens. */
.rests__state { display: none; }
@media (max-width: 559px) {
    .rests :deep(.drop__opener) { inline-size: var(--frame-round); padding: 0; justify-content: center; }
    .rests :deep(.drop__opener .chip) { inline-size: 14px; padding: 0; overflow: hidden; border-radius: 0; background: none; }
    .rests__state { display: block; margin-block-end: var(--space-2); }
}
@media (max-width: 899px) { .rests :deep(.drop__opener) { min-height: 44px; } }
@media (max-width: 1359px) { .rests__word { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); } }
</style>
