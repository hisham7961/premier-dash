<script setup>
/* The sites that were read, narrowed in the address, and the way to close one nobody has read yet. */
import { computed, ref, useId } from 'vue';
import ActForm from '../../legal/ActForm.vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../../legal/RowList.vue';
import SearchField from '../../legal/SearchField.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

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

const isWrong = (one) => one.last_error && (one.last_success_at === null || one.last_error_at > one.last_success_at);
const all = computed(() => sites.data.value?.data ?? []);
const lineOf = (one) => (one.pages === 0 ? t('strategy.fetch.sites.notRead') : t('strategy.fetch.sites.readLast', { pages: tn('strategy.fetch.sites.pages', one.pages, { n: formatNumber(one.pages, { locale: locale.value }) }), date: one.last_success_at ? formatDate(one.last_success_at, locale.value) : t('strategy.fetch.neverYet') }));
/** What went wrong or was closed says so first; the others stand by name, each as wide as what was read of it. */
const wrong = computed(() => all.value.filter((one) => one.standing.code !== 'open' || isWrong(one)).map((one) => ({
    key: one.id, name: one.host, to: `/strategy/sources/sites/${one.id}`, state: one.standing.code === 'open' ? null : said(one.standing, locale.value), tone: one.standing.code === 'paused' ? 'warning' : 'neutral',
    about: [isWrong(one) ? { text: said(one.last_error, locale.value), tone: 'danger' } : null, one.because ? said(one.because, locale.value) : null, lineOf(one)],
})));
const fine = computed(() => all.value.filter((one) => one.standing.code === 'open' && !isWrong(one)).map((one) => ({
    key: one.id, host: one.host, to: `/strategy/sources/sites/${one.id}`, kind: [one.kind.code === 'unknown' ? null : said(one.kind, locale.value), one.publisher].filter(Boolean).join('. '), line: lineOf(one), share: one.pages / Math.max(1, ...all.value.map(({ pages }) => pages)),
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
      <div v-if="all.length > 0" class="parts">
        <RowList v-if="wrong.length > 0" :rows="wrong" />
        <ul v-if="fine.length > 0" class="sites"><li v-for="one in fine" :key="one.key"><OpenableLink :to="one.to"><b><bdi>{{ one.host }}</bdi></b></OpenableLink><i aria-hidden="true"><em :style="{ inlineSize: `${one.share * 100}%` }" /></i><span>{{ isolateFigures(one.line) }}</span><span v-if="one.kind">{{ one.kind }}</span></li></ul>
      </div>
      <NothingYet v-else :text="t(isNarrowed ? 'strategy.fetch.sites.noneSo' : 'strategy.fetch.sites.none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.fetch.sites.showAll') }}</UiButton></NothingYet>
      <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
    </ResourceState>
    <ActForm v-if="isClosing" open danger :title="t('strategy.fetch.sites.close')" :body="t('strategy.fetch.sites.closeNote')" :action="t('strategy.fetch.sites.closeAct')" :fields="fields" :send="close" @close="isClosing = false" @done="closed" />
  </PageSection>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
.parts { display: grid; gap: var(--space-5); min-width: 0; }
.sites { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.sites li { display: grid; align-content: start; gap: var(--space-1); min-width: 0; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-3); }
.sites a { color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.sites a:hover { text-decoration: underline; }
.sites b { font-size: var(--type-2); font-weight: var(--weight-name); }
.sites i { display: block; block-size: 8px; border-radius: var(--corner-mark); background: var(--ring-rest); }
.sites em { display: block; min-inline-size: 8px; block-size: 100%; border-radius: var(--corner-mark); background: var(--sky-hue); }
</style>
