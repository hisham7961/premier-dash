<script setup>
/* What was written about several companies: choices of them, comparisons, scenarios and what they do together. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import GroupHead from '../../../components/strategy/group/GroupHead.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import RowList from '../../../components/legal/RowList.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { KINDS, toneOf } from '../../../lib/strategy/group.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useGroupForms } from '../../../composables/useGroupForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const word = (key, values) => t(`strategy.group.records.${key}`, values);
const list = useStrategyList((ask, params) => ask('/records', params), ['kind', 'set_aside'], { opens: { set_aside: 1 } });
const scope = computed(() => list.resource.data.value?.scope ?? null);
const forms = useGroupForms(() => scope.value, (answer) => router.push(`/strategy/portfolio/records/${answer.data.id}`));
/** A choice of companies takes the right to write alone; what holds figures takes the right to them as well. */
const kinds = computed(() => (auth.can('strategy.prepare') && scope.value?.companies.length > 1 ? KINDS.filter((one) => one === 'selection' || auth.can('strategy.view_finance')) : []));
const rows = computed(() => list.rows.value.map((one) => ({
    key: one.id, name: one.name, to: `/strategy/portfolio/records/${one.id}`, state: sentenceOf(one.state_said, locale.value), tone: toneOf(one.state),
    about: [
        t(`strategy.group.kinds.${one.kind}`), formatList(one.companies.map((of) => asWritten(inLocale(of, 'name', locale.value))), locale.value),
        word('changed', { day: formatDate(one.changed_at, locale.value) }),
    ],
})));
const ofKind = computed(() => [{ value: '', label: word('everyKind') }, ...KINDS.map((value) => ({ value, label: t(`strategy.group.kinds.${value}`) }))]);
const aside = computed(() => [{ value: '', label: word('inUse') }, { value: '1', label: word('withAside') }]);
</script>

<template>
  <StrategyPage :title="t('strategy.group.pages.portfolioRecords')" :subtitle="word('subtitle')">
    <GroupHead :scope="scope" />
    <div v-if="kinds.length > 0" class="begin"><UiButton v-for="kind in kinds" :key="kind" size="sm" :loading="forms.dialog.opening.value === kind" @click="forms.begin(kind)">{{ t(`strategy.group.write.new.${kind}`) }}</UiButton></div>
    <CenterRegion :title="word('title')" :resource="list.resource">
      <FilterBar class="filters">
        <UiField :label="word('kind')" for-id="records-kind"><UiSelect id="records-kind" :options="ofKind" :model-value="list.filters.value.kind" @update:model-value="list.set({ kind: $event })" /></UiField>
        <UiField :label="word('which')" for-id="records-aside"><UiSelect id="records-aside" :options="aside" :model-value="list.filters.value.set_aside" @update:model-value="list.set({ set_aside: $event })" /></UiField>
      </FilterBar>
      <RowList v-if="rows.length > 0" :rows="rows" />
      <NothingHere v-else :list="list" :none="word('none')" :none-so="word('noneFound')" :opens-with="word('inUse')" />
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </CenterRegion>
    <p class="note">{{ word('whoSees') }}</p>
    <LegalDialog :dialog="forms.dialog" />
  </StrategyPage>
</template>

<style scoped>
.begin { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.filters { max-width: 48rem; margin-block-end: var(--space-3); }
.note { margin: 0; max-width: 75ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
