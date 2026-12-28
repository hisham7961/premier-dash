<script setup>
/*
 * Where the companies answer to the law, whether approved rules are in force there, and what those
 * rules reach. A place opens the same page for it alone.
 *
 * A place without rules has no share: what somebody recorded there by hand is no measure of it.
 */
import { computed } from 'vue';
import CountedList from './CountedList.vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedRow from '../compliance/FoldedRow.vue';
import StatusChip from '../../StatusChip.vue';
import { useI18n } from '../../../i18n/index.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { REACHES, whatIsLeftOut } from '../../../lib/rulesReach.js';

const props = defineProps({
    places: { type: Array, default: () => [] },
    /** The places without approved rules, where the answer names no more than those. */
    uncovered: { type: Array, default: () => [] },
    coverage: { type: Object, default: null },
});

const { t, tn, locale } = useI18n();
const count = (value) => formatNumber(value ?? 0, { locale: locale.value });

const columns = computed(() => [
    { key: 'name', label: t('legal.tower.place'), primary: true, prose: true },
    { key: 'has_rules', label: t('legal.tower.rules') },
    { key: 'on_record', label: t('legal.tower.onRecord'), numeric: true },
    { key: 'in_breach', label: t('legal.tower.inBreach'), numeric: true },
    { key: 'overdue', label: t('legal.tower.overdue'), numeric: true },
    { key: 'met', label: t('legal.tower.shareMet'), numeric: true },
]);

const rows = computed(() => props.places.map((place) => ({
    ...place,
    ...place.duties,
    name: inLocale(place, 'name', locale.value),
    whose: place.companies.length > 0
        ? formatList(place.companies.map((company) => asWritten(inLocale(company, 'name', locale.value))), locale.value)
        : t('legal.tower.noCompanyThere'),
})));

const reaches = computed(() => (props.coverage === null ? [] : REACHES.filter((reach) => props.coverage[reach]).map((reach) => {
    const block = props.coverage[reach];
    const all = block.covered + block.uncovered + block.unknown;
    const unlisted = block.uncovered + block.unknown - block.missing.length;

    return {
        key: reach,
        name: `${t(`legal.tower.reachOf.${reach}`)}: ${all > 0 ? t('legal.tower.ofCount', { met: count(block.covered), of: count(all) }) : t('legal.tower.nothingToCount')}`,
        about: [...whatIsLeftOut(reach, block, { t, locale: locale.value }), unlisted > 0 && tn('legal.tower.more', unlisted)],
    };
})));
</script>

<template>
  <div class="scope">
    <div v-if="rows.length > 0" class="framed">
      <DataTable :columns="columns" :rows="rows">
        <template #cell-name="{ row }">
          <router-link :to="{ name: 'legal.overview', query: { jurisdiction_id: row.id } }" class="name">{{ row.name }}</router-link>
          <span class="under">{{ row.whose }}</span>
        </template>
        <template #cell-has_rules="{ value }"><StatusChip :tone="value ? 'positive' : 'warning'" :label="t(value ? 'legal.tower.hasRules' : 'legal.tower.hasNoRules')" /></template>
        <template v-for="key in ['on_record', 'in_breach', 'overdue']" :key="key" #[`cell-${key}`]="{ value }">
          <span :class="{ quiet: value === 0 }">{{ count(value) }}</span>
        </template>
        <template #cell-met="{ value }"><FigureValue :metric="value" kind="percent" /></template>
      </DataTable>
    </div>
    <p v-else-if="uncovered.length > 0" class="note">{{ formatList(uncovered.map((place) => inLocale(place, 'name', locale)), locale) }}</p>

    <p class="note">{{ t(uncovered.length > 0 ? 'legal.tower.uncoveredBody' : 'legal.tower.noUncovered') }}</p>

    <div v-if="reaches.length > 0" class="boxed">
      <FoldedRow>
        <template #what>{{ t('legal.tower.reach') }}</template>
        <CountedList :rows="reaches" :total="reaches.length" />
      </FoldedRow>
    </div>
  </div>
</template>

<style scoped>
.scope { display: grid; gap: var(--space-3); }
.name { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.name:hover { text-decoration: underline; }
.under { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.quiet { color: var(--text-muted); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.boxed { background: var(--surface); border-radius: var(--radius-lg); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
