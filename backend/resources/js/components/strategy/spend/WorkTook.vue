<script setup>
/*
 * What each kind of research took this month: its pages as full balls, its searches as rings, each standing for as many as the line under
 * them says, and beside them what it cost. What took most of the money stands first.
 *
 *     <WorkTook :works="now.by_module" />
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ works: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const MOST = 60;
const count = (value) => formatNumber(value, { locale: locale.value });
/** What took most of the money first, and of what took none, what read most. */
const byUse = (one, other) => (other.cost?.value ?? 0) - (one.cost?.value ?? 0) || other.pages - one.pages || other.searches - one.searches;
/** How many one ball stands for, so that the longest row still holds in its place. */
const each = computed(() => Math.max(1, Math.ceil(Math.max(...props.works.map(({ pages, searches }) => pages + searches)) / MOST)));
const balls = (value) => (value === 0 ? 0 : Math.max(1, Math.round(value / each.value)));
const rows = computed(() => props.works.toSorted(byUse).map((one) => ({
    key: one.module.key, name: inLocale(one.module, 'name', locale.value), cost: one.cost, isPaid: Number(one.cost?.value) > 0, full: balls(one.pages), rings: balls(one.searches),
    says: [
        one.pages > 0 ? tn('strategy.spend.room.pages', one.pages) : null, one.searches > 0 ? `${t('strategy.spend.work.searches')}: ${count(one.searches)}` : null,
        one.calls > 0 ? `${t('strategy.spend.work.calls')}: ${count(one.calls)}` : null, one.tokens > 0 ? `${t('strategy.spend.work.tokens')}: ${count(one.tokens)}` : null,
    ].filter(Boolean).join(' · '),
})));
</script>

<template>
  <div class="works">
    <ul>
      <li v-for="one in rows" :key="one.key">
        <div><h3>{{ one.name }}</h3><p>{{ isolateFigures(one.says) }}</p></div>
        <span class="works__balls" aria-hidden="true"><i v-for="n in one.full" :key="`p${n}`" /><i v-for="n in one.rings" :key="`s${n}`" class="is-ring" /></span>
        <b :class="{ 'is-free': !one.isPaid }"><FigureText v-if="one.isPaid" :metric="one.cost" /><template v-else>{{ t('strategy.spend.sources.free') }}</template></b>
      </li>
    </ul>
    <p class="works__key"><span><i aria-hidden="true" />{{ t('strategy.spend.units.pages') }}</span><span><i class="is-ring" aria-hidden="true" />{{ t('strategy.spend.work.searches') }}</span><span v-if="each > 1">{{ isolateFigures(t('strategy.spend.work.each', { n: count(each) })) }}</span></p>
  </div>
</template>

<style scoped>
.works { min-width: 0; }
.works ul { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.works li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-5); }
.works h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.works li p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.works b { font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-tight); text-align: end; }
.works b.is-free { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.works__balls { grid-column: 1 / -1; grid-row: 2; display: flex; flex-wrap: wrap; gap: var(--space-1); }
.works i { display: block; flex: none; inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: var(--sky-hue); }
.works i.is-ring { background: none; box-shadow: inset 0 0 0 3px var(--sky-hue); }
.works__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-4) 0 0; font-size: var(--type-1); color: var(--text-2); }
.works__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.works__key i { inline-size: 12px; block-size: 12px; }
@media (min-width: 900px) {
    .works li { grid-template-columns: 16rem minmax(0, 1fr) 9rem; }
    .works__balls { grid-column: auto; grid-row: auto; }
}
</style>
