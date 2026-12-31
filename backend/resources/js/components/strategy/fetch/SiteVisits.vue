<script setup>
/*
 * Whether a site is read, as a word, and how its last visits went, one column each from the oldest to the newest: tall and full where it was read,
 * in the hue of what fails where it was not, low and open where nothing was asked. Equal visits are gathered under it, how often and when last.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    site: { type: Object, required: true },
    /** Why it stands as it does and since when, in a line. */
    about: { type: String, default: '' },
    grips: { type: Object, default: () => ({}) },
});
const { t, tn, locale } = useI18n();
const at = (value) => formatDateTime(value, locale.value);
const why = (visit) => said(visit.reason, locale.value) ?? (visit.status ? t('strategy.fetch.visits.status', { status: String(visit.status) }) : null);
const lookOf = ({ state }) => (['read', 'unchanged'].includes(state.code) ? 'read' : state.code === 'failed' ? 'failed' : 'open');
const visits = computed(() => [...props.site.visits].sort((one, other) => one.at.localeCompare(other.at) || one.id - other.id));
const columns = computed(() => visits.value.map((visit) => ({ id: visit.id, look: lookOf(visit), says: inOneLine([at(visit.at), said(visit.state, locale.value), why(visit)].filter(Boolean), locale.value) })));
/** The same result for the same reason is one line; the one that came last stands first. */
const kinds = computed(() => {
    const all = new Map();
    for (const visit of visits.value) {
        const key = [visit.state.code, visit.reason?.code, visit.status, visit.what].join('|');
        all.set(key, { key, look: lookOf(visit), state: said(visit.state, locale.value), why: why(visit), what: visit.what, last: visit.at, n: (all.get(key)?.n ?? 0) + 1 });
    }

    return [...all.values()].reverse();
});
/** Named only where not every visit asked for a page. */
const isMixed = computed(() => props.site.visits.some(({ what }) => what !== 'page'));
</script>

<template>
  <Tile rank="lead" class="visits" :title="t('strategy.fetch.site.reading')" :wide="12" :grips="grips">
    <p class="visits__leads">{{ said(site.standing, locale) }}</p>
    <p v-if="about">{{ isolateFigures(about) }}</p>
    <p>{{ isolateFigures(site.last_success_at ? t('strategy.fetch.site.lastRead', { at: at(site.last_success_at) }) : t('strategy.fetch.site.neverRead')) }}</p>
    <p v-if="site.last_error_at">{{ isolateFigures(t('strategy.fetch.site.lastFailed', { at: at(site.last_error_at), why: said(site.last_error, locale) ?? '' })) }}</p>
    <p v-if="site.rests_until">{{ isolateFigures(t('strategy.fetch.site.restsUntil', { at: at(site.rests_until) })) }}</p>
    <!-- Before the first visit the places of those to come stand open. -->
    <figure v-if="columns.length === 0"><figcaption>{{ t('strategy.fetch.visits.none') }}</figcaption><div class="visits__strip visits__strip--none" aria-hidden="true"><i v-for="n in 12" :key="n" /></div></figure>
    <figure v-else>
      <figcaption>{{ t('strategy.fetch.visits.title') }} <small>{{ tn('strategy.fetch.visits.counted', columns.length) }} {{ t('strategy.fetch.visits.subtitle') }}</small></figcaption>
      <ol class="visits__strip"><li v-for="one in columns" :key="one.id" :class="`is-${one.look}`" :title="one.says"><span class="sr-only">{{ one.says }}</span></li></ol>
      <ul class="visits__kinds">
        <li v-for="one in kinds" :key="one.key" :class="`is-${one.look}`">
          <b>{{ formatNumber(one.n, { locale }) }}</b>
          <span><strong>{{ one.state }}</strong><small>{{ isolateFigures(inOneLine([isMixed ? t(`strategy.fetch.visits.kinds.${one.what}`) : null, one.why].filter(Boolean), locale)) }}</small></span>
          <small>{{ at(one.last) }}</small>
        </li>
      </ul>
    </figure>
  </Tile>
</template>

<style scoped>
.visits p { margin: 0; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text-2); }
.visits .visits__leads { margin-block-end: var(--space-2); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); color: var(--text); }
.visits figure { margin: auto 0 0; padding-block-start: var(--space-4); }
.visits figcaption { font-size: var(--type-2); font-weight: var(--weight-name); }
.visits small { font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-3); }
.visits ol, .visits ul { margin: 0; padding: 0; list-style: none; }
.is-read { --mark: var(--teal); }
.is-failed { --mark: var(--coral); }
.is-open { --mark: var(--text-3); }
/* Time runs from left to right in both languages. */
.visits__strip { display: flex; align-items: flex-end; gap: var(--space-1); height: 72px; margin-block: var(--space-2) var(--space-3); direction: ltr; }
.visits__strip li { flex: 1; max-width: 48px; height: 100%; border-radius: var(--corner-mark); background: var(--mark); }
.visits__strip .is-failed { height: 62%; }
.visits__strip .is-open { height: 26%; border: 2px solid var(--mark); background: none; }
.visits__strip--none i { flex: 1; height: 100%; border: 1px dashed var(--text-3); border-radius: var(--corner-mark); }
.visits__kinds li { display: grid; grid-template-columns: 2.5rem minmax(0, 1fr) auto; align-items: baseline; gap: 0 var(--space-3); padding-block: var(--space-2); border-block-start: 1px solid var(--line); }
.visits__kinds b { font-size: var(--type-4); font-weight: var(--weight-figure); color: var(--mark); font-variant-numeric: tabular-nums; }
.visits__kinds .is-open b { color: var(--text-2); }
.visits__kinds li > span { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
.visits__kinds strong { font-size: var(--type-2); font-weight: var(--weight-name); }
@media (max-width: 640px) { .visits__kinds li { grid-template-columns: 2rem minmax(0, 1fr); } .visits__kinds li > small { grid-column: 2; } }
</style>
