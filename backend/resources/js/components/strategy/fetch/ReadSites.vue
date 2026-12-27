<script setup>
/* The sites that were read, narrowed in the address, and the way to close one nobody has read yet. */
import { computed, ref, useId } from 'vue';
import ActForm from '../../legal/ActForm.vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingYet from '../../legal/NothingYet.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../../legal/RowList.vue';
import SearchField from '../../legal/SearchField.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useI18n } from '../../../i18n/index.js';

const emit = defineEmits(['changed']);
const { t, tn, locale } = useI18n();
const center = useStrategyApi();
const ids = useId();

const { asked, filters, set, clear } = useAddressFilters(['search', 'standing', 'kind', 'trouble', 'page']);
const sites = useStrategyResource((ask) => ask('/sources/sites', asked.value), { also: () => asked.value });
const narrow = (changes) => set({ ...changes, page: null });

const meta = computed(() => sites.data.value?.meta ?? null);
const choices = (all) => all.map((one) => ({ value: one.code, label: said(one, locale.value) }));
const any = computed(() => ({ value: '', label: t('strategy.fetch.sites.any') }));
const standings = computed(() => [any.value, ...['open', 'paused', 'excluded'].map((value) => ({ value, label: t(`strategy.fetch.sites.standings.${value}`) }))]);
const kinds = computed(() => [any.value, ...choices(meta.value?.kinds ?? [])]);
const troubles = computed(() => [any.value, { value: '1', label: t('strategy.fetch.sites.troubled') }]);
const isNarrowed = computed(() => Object.keys(asked.value).some((name) => name !== 'page'));

const TONES = { open: 'positive', paused: 'warning', excluded: 'neutral' };
const rows = computed(() => (sites.data.value?.data ?? []).map((one) => ({
    key: one.id, name: one.host, to: `/strategy/sources/sites/${one.id}`, state: said(one.standing, locale.value), tone: TONES[one.standing.code],
    about: [
        [one.kind.code === 'unknown' ? null : said(one.kind, locale.value), one.publisher].filter(Boolean).join(', ') || null,
        one.pages === 0 ? t('strategy.fetch.sites.notRead') : t('strategy.fetch.sites.readLast', { pages: tn('strategy.fetch.sites.pages', one.pages, { n: formatNumber(one.pages, { locale: locale.value }) }), date: one.last_success_at ? formatDateTime(one.last_success_at, locale.value) : t('strategy.fetch.neverYet') }),
        one.last_error && (one.last_success_at === null || one.last_error_at > one.last_success_at) ? { text: said(one.last_error, locale.value), tone: 'danger' } : null,
    ],
})));

const isClosing = ref(false);
const fields = computed(() => [
    { key: 'host', type: 'text', label: t('strategy.fetch.sites.host'), hint: t('strategy.fetch.sites.hostHint'), required: true },
    { key: 'because', type: 'choice', label: t('strategy.fetch.site.because'), required: true, options: choices(meta.value?.reasons ?? []) },
    { key: 'with_subdomains', type: 'yes_no', label: t('strategy.fetch.site.fields.with_subdomains'), required: true, start: 'yes' },
]);
const close = (body) => center.post('/sources/sites', { ...body, standing: 'excluded' });

function closed(answer) {
    isClosing.value = false;
    emit('changed');
    narrow({ search: answer.data.host });
}
</script>

<template>
  <PageSection :title="t('strategy.fetch.sites.title')" :subtitle="t('strategy.fetch.sites.subtitle')">
    <template #actions><UiButton size="sm" :disabled="meta === null" @click="isClosing = true">{{ t('strategy.fetch.sites.close') }}</UiButton></template>
    <FilterBar class="filters">
      <SearchField :id="`${ids}-search`" :label="t('strategy.fetch.sites.search')" :model-value="filters.search" @update:model-value="narrow({ search: $event })" />
      <UiField :label="t('strategy.fetch.sites.standing')" :for-id="`${ids}-standing`"><UiSelect :id="`${ids}-standing`" :options="standings" :model-value="filters.standing" @update:model-value="narrow({ standing: $event })" /></UiField>
      <UiField :label="t('strategy.fetch.sites.kind')" :for-id="`${ids}-kind`"><UiSelect :id="`${ids}-kind`" :options="kinds" :model-value="filters.kind" @update:model-value="narrow({ kind: $event })" /></UiField>
      <UiField :label="t('strategy.fetch.sites.trouble')" :for-id="`${ids}-trouble`"><UiSelect :id="`${ids}-trouble`" :options="troubles" :model-value="filters.trouble" @update:model-value="narrow({ trouble: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="sites">
      <RowList v-if="rows.length > 0" :rows="rows" />
      <NothingYet v-else :text="t(isNarrowed ? 'strategy.fetch.sites.noneSo' : 'strategy.fetch.sites.none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.fetch.sites.showAll') }}</UiButton></NothingYet>
      <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
    </ResourceState>
    <ActForm v-if="isClosing" open danger :title="t('strategy.fetch.sites.close')" :body="t('strategy.fetch.sites.closeNote')" :action="t('strategy.fetch.sites.closeAct')" :fields="fields" :send="close" @close="isClosing = false" @done="closed" />
  </PageSection>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
</style>
