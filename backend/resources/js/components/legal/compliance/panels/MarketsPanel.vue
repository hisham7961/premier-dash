<script setup>
/*
 * What each market asks of whoever sells in it. A market whose law nobody knows here stands first, hatched, and says why; markets that
 * share the reason stand under it together. Where something is asked, each kind of source has its own bar of what is met.
 *
 * A market nobody has approved a rule for is named and says so. Left out, it would read as a place where nothing is owed.
 */
import { computed } from 'vue';
import Stretch from '../../../marks/Stretch.vue';
import NoteLine from '../../../ui/NoteLine.vue';
import Tile from '../../../layout/Tile.vue';
import { isolateFigures } from '../../../figureText.js';
import { useI18n } from '../../../../i18n/index.js';
import { said, standingOf, wordFor } from '../../../../lib/compliance.js';
import { formatNumber } from '../../../../lib/format.js';

const props = defineProps({
    module: { type: Object, required: true },
    /** The closed list of what a requirement can be, in the order it is told in. */
    statuses: { type: Array, required: true },
});

const { t, locale } = useI18n();
const count = (n) => formatNumber(n, { locale: locale.value });

/** What is not known of a market's law, whatever a contract there asks for. */
function unknown(line) {
    if (line.state === 'covered' && line.by_source.some((group) => group.source_class === 'statute')) return null;

    const why = [t(`legal.compliance.markets.${line.state === 'covered' ? 'notListed' : line.state}`)];
    if (line.drafts > 0) why.push(t('legal.compliance.markets.drafts', { n: count(line.drafts) }));

    return why.join(' ');
}
const HUES = { not_met: 'coral', needs_review: 'amber', blocked: 'amber' };
const bar = (group) => [
    { key: 'met', n: group.met, look: 'full', hue: 'teal' },
    ...group.counts.filter(({ value }) => value !== 'not_applicable').map(({ value, n }) => ({ key: value, n, look: value === 'unknown' ? 'unknown' : 'full', hue: HUES[value] ?? 'graphite' })),
].filter(({ n }) => n > 0);

const rows = computed(() => props.module.coverage.map((line, index) => ({
    id: index,
    name: said(line.jurisdiction, locale.value, 'name'),
    asked: line.by_source.map((group) => { const standing = { ...group, ...standingOf(group.by_status, props.statuses) }; return { ...standing, bar: bar(standing) }; }),
    unknown: unknown(line),
})));
/** Markets nothing is asked in, under the one reason they share. */
const dark = computed(() => {
    const by = new Map();
    for (const row of rows.value.filter((one) => one.unknown && one.asked.length === 0)) by.set(row.unknown, [...(by.get(row.unknown) ?? []), row.name]);

    return [...by].map(([why, names]) => ({ why, names }));
});
const lit = computed(() => rows.value.filter((row) => row.asked.length > 0 || !row.unknown));
</script>

<template>
  <Tile :title="t('legal.compliance.markets.title')" :wide="12">
    <div class="markets">
      <section v-for="group in dark" :key="group.why" class="dark">
        <i class="hatched" aria-hidden="true" />
        <p class="dark__names"><bdi v-for="name in group.names" :key="name">{{ name }}</bdi></p>
        <p class="quiet">{{ isolateFigures(group.why) }}</p>
      </section>
      <section v-for="row in lit" :key="row.id" class="lit">
        <h3><bdi>{{ row.name }}</bdi></h3>
        <div v-for="group in row.asked" :key="group.source_class" class="asks">
          <span class="asks__who">{{ said(group, locale) }}</span>
          <span class="asks__bar" aria-hidden="true"><Stretch v-for="part in group.bar" :key="part.key" :look="part.look" :hue="part.hue" :round="4" :style="{ flexGrow: part.n }" /></span>
          <span class="quiet">
            <b v-if="group.owed > 0">{{ isolateFigures(t('legal.compliance.requirement.metOf', { met: count(group.met), of: count(group.owed) })) }}</b>
            <span v-for="one in group.counts" :key="one.value">{{ isolateFigures(t('legal.compliance.countOf', { what: wordFor(statuses, one.value, locale), n: count(one.n) })) }}</span>
          </span>
        </div>
        <p v-if="row.unknown" class="quiet">{{ isolateFigures(row.unknown) }}</p>
      </section>
    </div>
    <NoteLine :notes="[t('legal.compliance.markets.about')]" />
  </Tile>
</template>

<style scoped>
.markets { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 21rem), 1fr)); gap: var(--space-5) var(--space-6); margin-block-end: var(--space-4); }
.quiet { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.quiet b { font-weight: var(--weight-name); color: var(--text); }
.dark { position: relative; display: grid; align-content: start; gap: var(--space-1); padding-inline-start: var(--space-6); }
.dark i { position: absolute; inset-block: 0; inset-inline-start: 0; inline-size: var(--space-3); border-radius: var(--corner-mark); }
.dark__names { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
.lit { display: grid; align-content: start; gap: var(--space-2); min-inline-size: 0; }
.lit h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
.asks { display: grid; gap: var(--space-1); }
.asks__who { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
.asks__bar { display: flex; gap: var(--space-1); block-size: var(--space-3); }
.asks__bar > * { flex: 1 1 0; block-size: 100%; min-inline-size: var(--space-2); }
</style>
