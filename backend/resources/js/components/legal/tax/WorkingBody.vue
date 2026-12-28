<script setup>
/*
 * One tax worked out, now or as it was kept: line by line as a return is read, then the amounts that
 * were converted and the versions of the rules it rests on.
 */
import { computed } from 'vue';
import ExplainNotes from '../../ExplainNotes.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import StatementTable from '../../StatementTable.vue';
import { figure, isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { conversionsOf, placesRounded, statementColumns, statementRows } from '../../../lib/taxWorking.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    working: { type: Object, required: true },
    company: { type: String, required: true },
    /** The packs behind it, each with the rules that were read. */
    rules: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`legal.taxWork.working.${key}`, params);
const count = (n) => formatNumber(n, { locale: locale.value });

const rows = computed(() => statementRows(props.working, props.company, ({ count: n, kind_not_said: unknown }) => [
    tn('legal.taxWork.working.records', n, { n: count(n) }),
    unknown > 0 && tn('legal.tax.linesOfNoKind', unknown, { n: count(unknown) }),
].filter(Boolean).join(' ')));
const conversions = computed(() => conversionsOf(props.working, {
    t, locale: locale.value,
    amount: (value, currency, places) => figure(formatDecimal(value, { decimals: Math.max(decimalsOf(value, 0), places), locale: locale.value }), currency),
}));
const packs = computed(() => props.rules.map((pack) => ({
    key: pack.version_id,
    name: word('rule', { pack: asWritten(inLocale(pack, 'title', locale.value)), version: asWritten(pack.version) }),
    about: pack.rules.map((rule) => asWritten(inLocale(rule, 'title', locale.value))),
})));
</script>

<template>
  <PageSection :title="word('lines')" framed>
    <StatementTable :columns="statementColumns(working, t)" :rows="rows" :caption="word('lines')" />
    <details v-if="conversions.length > 0" class="converted">
      <summary>{{ word('conversions') }}</summary>
      <section v-for="line in conversions" :key="line.key">
        <h3>{{ isolateFigures(line.name) }}</h3>
        <p v-for="(said, at) in line.said" :key="at">{{ isolateFigures(said) }}</p>
      </section>
    </details>
  </PageSection>

  <PageSection v-if="packs.length > 0" :title="word('rules')"><RowList :rows="packs" /></PageSection>

  <ExplainNotes :notes="placesRounded(working).map((places) => word('rounded', { n: count(places) }))" />
</template>

<style scoped>
.converted { padding: var(--space-3) var(--space-4); border-block-start: 1px solid var(--border); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.converted summary { font-size: var(--type-1); font-weight: 500; color: var(--text); cursor: pointer; }
.converted section { margin-block-start: var(--space-3); }
.converted h3 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.converted p { margin: var(--space-1) 0 0; }
</style>
