<script setup>
/*
 * Two employees of one role, or two versions of one, over the work both did: a line for each under the name of every measure, on one scale of a hundred.
 * What cannot be compared says why, and nobody is called the better one.
 */
import { computed } from 'vue';
import SaidLines from '../../strategy/SaidLines.vue';
import { countsOf, measured } from '../../../lib/workforce/quality.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    beside: { type: Object, required: true },
    /** What stands at either line. */
    names: { type: Array, required: true },
});

const { t, locale } = useI18n();
const line = (one, name, key) => {
    const said = one ? measured(one, t, locale.value) : null;

    return { key, name, said: said === null ? t('strategy.parts.notKnown') : isolateFigures(said), counts: one?.share ? isolateFigures(countsOf(one, t, locale.value)) : null, width: said === null ? null : `${one.share ?? (one.numerator / one.denominator) * 100}%` };
};
const rows = computed(() => props.beside.this.map((one) => ({ key: one.key, name: inLocale(one, 'name', locale.value), lines: [line(one, props.names[0], 'this'), line(props.beside.other.find(({ key }) => key === one.key), props.names[1], 'other')] })).filter(({ lines }) => lines.some(({ width }) => width !== null)));
</script>

<template>
  <SaidLines v-if="!beside.comparable" :title="t('workforce.quality.beside.not')" :said="saidIn(beside.why, locale)" />
  <div v-else class="beside">
    <p v-if="rows.length > 0" class="beside__who"><span v-for="(name, at) in names" :key="at"><i :class="{ 'is-other': at === 1 }" aria-hidden="true" /><bdi>{{ name }}</bdi></span></p>
    <ul v-if="rows.length > 0">
      <li v-for="row in rows" :key="row.key">
        <p class="beside__name">{{ row.name }}</p>
        <p v-for="one in row.lines" :key="one.key" class="beside__line">
          <span class="sr-only">{{ one.name }}</span>{{ ' ' }}<span class="beside__bar" aria-hidden="true"><i v-if="one.width" :class="{ 'is-other': one.key === 'other' }" :style="{ inlineSize: one.width }" /></span>
          <span class="beside__said"><strong class="figures">{{ one.said }}</strong>{{ ' ' }}<small v-if="one.counts">{{ one.counts }}</small></span>
        </p>
      </li>
    </ul>
    <p v-else class="beside__none">{{ t('workforce.quality.beside.nothing') }}</p>
  </div>
</template>

<style scoped>
.beside { display: grid; gap: var(--space-4); }
.beside p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.beside ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
.beside li { display: grid; gap: var(--space-1); align-content: start; }
.beside__who { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); font-weight: var(--weight-name); }
.beside__who span { display: inline-flex; align-items: center; gap: var(--space-2); }
.beside__who i { inline-size: 24px; block-size: 10px; border-radius: var(--corner-pill); background: var(--teal-fill); }
.beside .beside__name { font-size: var(--type-2); font-weight: var(--weight-name); }
.beside .beside__line { display: grid; grid-template-columns: minmax(0, 1fr) minmax(8rem, auto); align-items: center; gap: var(--space-3); }
.beside__bar { block-size: 10px; border-radius: var(--corner-pill); background: var(--rest); }
.beside__bar i { display: block; block-size: 100%; border-radius: inherit; background: var(--teal-fill); }
.beside i.is-other { background: var(--orchid-fill); }
.beside__said { text-align: end; }
.beside__said strong { font-weight: var(--weight-figure); }
.beside__said small { font-size: var(--type-1); color: var(--text-2); }
.beside__none { color: var(--text-2); }
</style>
