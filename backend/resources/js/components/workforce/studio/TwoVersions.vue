<script setup>
/*
 * Two versions beside each other, with only what is different: every difference is one line across both, as it was at the start and as it
 * is written now. What came has nothing beside it, what was taken away stands struck out on its own side. A first version has nothing
 * beside it, so it is told by itself.
 */
import { computed } from 'vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `changes` of `GET versions/{v}/compare`. */
    changes: { type: Array, required: true },
    /** Beside nothing: a first version, where everything came. */
    isFirst: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.parts.changes.${key}`, values);
const own = (one) => inLocale(one, 'name', locale.value);

/** A value is a word of the server, a figure, or words of somebody. Nothing said is said so. */
function says(value) {
    if (value === null || value === undefined || value === '') return word('unsaid');
    if (Array.isArray(value)) return value.length === 0 ? word('unsaid') : value.map(says).join(locale.value === 'ar' ? '، ' : ', ');
    if (typeof value === 'object') return own(value) ?? String(value.key ?? '');

    return typeof value === 'number' ? formatNumber(value, { locale: locale.value }) : String(value);
}
const partsOf = (one) => one.parts ?? ('to' in one ? [{ part: null, from: one.from, to: one.to }] : []);
const steps = computed(() => [...new Set(props.changes.map(({ step }) => step))].map((step) => ({ step, changes: props.changes.filter((one) => one.step === step) })));
</script>

<template>
  <div class="two" :class="{ 'two--first': isFirst }">
    <section v-for="{ step, changes: these } in steps" :key="step" class="two__step">
      <h3>{{ word(`steps.${step}`) }}</h3>
      <div v-for="one in these" :key="one.what.key" class="change">
        <p class="change__what">{{ own(one.what) }} <span v-if="one.material && !isFirst" class="change__material">{{ word('material') }}</span></p>
        <p v-if="one.kept_from_you" class="change__kept">{{ word('kept') }}</p>
        <div v-for="part in partsOf(one)" :key="part.part?.key ?? 'whole'" class="change__sides">
          <p v-if="!isFirst" class="was"><span class="sr-only">{{ word('from') }}{{ ' ' }}</span><small v-if="part.part">{{ own(part.part) }}</small><bdi>{{ isolateFigures(says(part.from)) }}</bdi></p>
          <p class="is"><span v-if="!isFirst" class="sr-only">{{ word('to') }}{{ ' ' }}</span><small v-if="part.part">{{ own(part.part) }}</small><bdi>{{ isolateFigures(says(part.to)) }}</bdi></p>
        </div>
        <div v-if="one.added || one.taken_away" class="change__sides">
          <ul v-if="!isFirst" class="was" :class="{ 'is-nothing': !one.taken_away?.length }"><li v-for="(said, n) in one.taken_away ?? []" :key="n"><span class="sr-only">{{ word('takenAway') }}: </span><s><bdi>{{ says(said) }}</bdi></s></li></ul>
          <ul class="is" :class="{ 'is-nothing': !one.added?.length }"><li v-for="(said, n) in one.added ?? []" :key="n"><span v-if="!isFirst" class="sr-only">{{ word('added') }}: </span><bdi>{{ says(said) }}</bdi></li></ul>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.two { container-type: inline-size; display: grid; gap: var(--space-6); line-height: var(--leading-body); }
.two :is(h3, p, ul) { margin: 0; padding: 0; list-style: none; }
.two__step { display: grid; gap: var(--space-3); min-width: 0; break-inside: avoid; }
.two h3 { font-weight: var(--weight-name); font-size: var(--type-3); }
.change { display: grid; gap: var(--space-2); min-width: 0; }
.change__what { font-size: var(--type-1); color: var(--text-2); }
.change__material { margin-inline-start: var(--space-2); padding: var(--space-1) var(--space-2); border-radius: var(--corner-inner); background: var(--amber); color: var(--amber-on); font-size: var(--type-0); }
.change__kept { color: var(--text-2); }
.change__sides { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-1); }
.change__sides > * { padding: var(--space-3) var(--space-4) !important; min-width: 0; overflow-wrap: anywhere; white-space: pre-line; font-size: var(--type-2); }
.was { border-radius: var(--corner-inner) var(--corner-mark) var(--corner-mark) var(--corner-inner); background: var(--up); color: var(--text-2); }
.is { border-radius: var(--corner-mark) var(--corner-inner) var(--corner-inner) var(--corner-mark); background: color-mix(in srgb, var(--sky) 26%, var(--tile)); }
html[dir='rtl'] .was { border-radius: var(--corner-mark) var(--corner-inner) var(--corner-inner) var(--corner-mark); }
html[dir='rtl'] .is { border-radius: var(--corner-inner) var(--corner-mark) var(--corner-mark) var(--corner-inner); }
.is-nothing { background: repeating-linear-gradient(135deg, var(--hatch) 0 2px, transparent 2px 8px); opacity: 0.5; }
.change small { display: block; font-size: var(--type-0); color: var(--text-3); }
.change ul { display: grid; align-content: start; gap: var(--space-1); }
/* Beside nothing there is one side, and it needs no colour to be told from another. */
.two--first { display: block; columns: 2 320px; column-gap: var(--space-7); }
.two--first .two__step { margin-block-end: var(--space-6); }
.two--first .change__sides { grid-template-columns: minmax(0, 1fr); }
.two--first .change__sides > * { padding: 0 !important; background: none; }
.two--first ul.is { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.two--first ul.is li { padding: var(--space-1) var(--space-3); border-radius: var(--corner-inner); background: var(--up); }
@container (max-width: 520px) { .two:not(.two--first) .change__sides { grid-template-columns: minmax(0, 1fr); } }
</style>
