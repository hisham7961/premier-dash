<script setup>
/*
 * What each market asks of whoever sells in it, one market a line and one kind of source at a time.
 *
 * A market nobody has approved a rule for is a line that says so. Left out, it would read as a
 * place where nothing is owed.
 */
import { computed } from 'vue';
import DataTable from '../../../DataTable.vue';
import PageSection from '../../../PageSection.vue';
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

const columns = computed(() => [
    { key: 'market', label: t('legal.compliance.markets.market'), primary: true },
    { key: 'asks', label: t('legal.compliance.markets.asks') },
]);

/** What is not known of a market's law, whatever a contract there asks for. */
function unknown(line) {
    if (line.state === 'covered' && line.by_source.some((group) => group.source_class === 'statute')) return null;

    const why = [t(`legal.compliance.markets.${line.state === 'covered' ? 'notListed' : line.state}`)];
    if (line.drafts > 0) why.push(t('legal.compliance.markets.drafts', { n: count(line.drafts) }));

    return why.join(' ');
}

const rows = computed(() => props.module.coverage.map((line, index) => ({
    id: index,
    name: said(line.jurisdiction, locale.value, 'name'),
    asked: line.by_source.map((group) => ({ ...group, ...standingOf(group.by_status, props.statuses) })),
    unknown: unknown(line),
})));
</script>

<template>
  <PageSection :title="t('legal.compliance.markets.title')" :subtitle="t('legal.compliance.markets.about')" framed>
    <DataTable :columns="columns" :rows="rows">
      <template #cell-market="{ row }"><bdi class="market">{{ row.name }}</bdi></template>
      <template #cell-asks="{ row }">
        <p v-for="group in row.asked" :key="group.source_class" class="asks">
          <span class="asks__who">{{ said(group, locale) }}</span>
          <span v-if="group.owed > 0">{{ isolateFigures(t('legal.compliance.requirement.metOf', { met: count(group.met), of: count(group.owed) })) }}</span>
          <span v-for="one in group.counts" :key="one.value" class="asks__count">{{ isolateFigures(t('legal.compliance.countOf', { what: wordFor(statuses, one.value, locale), n: count(one.n) })) }}</span>
        </p>
        <p v-if="row.unknown" class="asks asks--unknown">{{ isolateFigures(row.unknown) }}</p>
      </template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.market { font-weight: 500; color: var(--text); }
.asks { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-read); }
.asks__who { flex: 0 0 auto; font-weight: 500; }
.asks__count, .asks--unknown { color: var(--text-muted); }
</style>
