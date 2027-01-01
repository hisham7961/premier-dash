<script setup>
/*
 * What every office may be told: public law, concepts, observations and templates, on the shelf of their kind, and the chosen one read beside it. It names no
 * company, and a person reads it before it is common: what waits for that lies on its shelf as an outline, and the first of them this reader may answer is open.
 */
import { computed, nextTick, ref, watch } from 'vue';
import AlertBanner from '../../../components/AlertBanner.vue';
import CommonRead from '../../../components/workforce/memory/CommonRead.vue';
import CommonShelf from '../../../components/workforce/memory/CommonShelf.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { COMMON_KINDS, wordOf } from '../../../lib/workforce/memory.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { glide } from '../../../lib/motion.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.common.${key}`, values);
const center = useWorkforceApi();
const list = useWorkforceList((ask, params) => ask('/public-knowledge', params), ['state', 'kind', 'q'], { among: { state: ['approved', 'proposed', 'refused', 'withdrawn', 'replaced'], kind: COMMON_KINDS } });
const { rows, meta, filters, set } = list;
const dialog = useDialog(() => { list.resource.load(); if (asksWaiting.value) waits.load(); });

const titleOf = (one) => inLocale(one, 'title', locale.value);
const states = computed(() => ['approved', ...(meta.value?.states ?? []).filter((one) => one !== 'approved')].map((value) => ({ value, label: word(`states.${value}`) })));
const state = computed(() => filters.value.state || 'approved');
const kinds = computed(() => [{ value: '', label: word('everyKind') }, ...COMMON_KINDS.map((value) => ({ value, label: wordOf(t, 'kind', value) }))]);
const isNarrowed = computed(() => filters.value.kind !== '' || filters.value.q !== '');
/** The list did not come: what it is searched and narrowed by stays, for another question may be answered. */
const hasFailed = computed(() => list.resource.blocked.value);

/* What waits is asked for beside what is in use, by whoever may see it, and lies on the same shelves. */
const asksWaiting = computed(() => state.value === 'approved' && (meta.value?.states ?? []).includes('proposed'));
const waits = useWorkforceResource((ask) => ask('/public-knowledge', { state: 'proposed', ...(filters.value.kind && { kind: filters.value.kind }), ...(filters.value.q && { q: filters.value.q }) }), { also: () => [asksWaiting.value, filters.value.kind, filters.value.q], ready: () => asksWaiting.value });
/** That it did not come is said: nobody is to think that nothing waits. */
const waitsFailed = computed(() => asksWaiting.value && waits.blocked.value);
const waiting = computed(() => (asksWaiting.value ? waits.data.value : null));
const items = computed(() => [...(waiting.value?.data ?? []), ...rows.value.filter((one) => !(waiting.value?.data ?? []).some(({ id }) => id === one.id))]);
const counts = computed(() => [
    ...((meta.value?.total ?? 0) > 0 ? [{ key: state.value, n: meta.value.total, name: word(`states.${state.value}`), isOpen: state.value === 'proposed' }] : []),
    ...((waiting.value?.meta.total ?? 0) > 0 ? [{ key: 'proposed', n: waiting.value.meta.total, name: word('states.proposed'), isOpen: true }] : []),
]);

const picked = ref(null);
/** The one that was pressed; until then what waits for this reader, then what is over, then the first. */
const read = computed(() => items.value.find(({ id }) => id === picked.value) ?? items.value.find(({ may }) => may?.includes('approve')) ?? items.value.find((one) => one.is_over) ?? items.value[0] ?? null);
const reading = ref(null);
/** In a small window it stands over the shelves, and comes into sight. */
watch(picked, async () => { await nextTick(); const at = reading.value?.$el?.getBoundingClientRect?.(); if (at && at.top < 0) reading.value.$el.scrollIntoView({ block: 'start', behavior: glide() }); });
const isComing = computed(() => asksWaiting.value && waits.isLoading.value && waits.data.value === null && rows.value.length === 0);
const nothing = computed(() => word(isNarrowed.value ? 'noneSo' : state.value === 'approved' ? 'none' : state.value === 'proposed' ? 'noneWaiting' : `noneOf.${state.value}`));

const propose = (one = null) => dialog.ask({
    title: word('formTitle'), body: [word('formBody'), one && word('replaces')].filter(Boolean).join(' '), action: word('send'), said: word('sent'), size: 'lg',
    held: one ? { kind: one.kind, title: one.title, title_ar: one.title_ar, text: one.text, text_ar: one.text_ar, source_name: one.source.name, source_url: one.source.url } : {},
    fields: [
        { key: 'kind', type: 'choice', label: word('kind'), options: kinds.value.slice(1), required: true },
        { key: 'title', type: 'both', label: word('titleField'), required: true },
        { key: 'text', type: 'bothLong', label: word('textField'), required: true },
        { key: 'source_name', type: 'text', label: word('sourceName'), required: true },
        { key: 'as_of', type: 'date', label: word('asOfField'), required: true },
        { key: 'valid_until', type: 'date', label: word('untilField') },
        { key: 'source_url', type: 'text', label: word('sourceUrl'), hint: word('sourceUrlHint'), wide: true },
    ],
    send: ({ title, text, ...rest }) => center.post('/public-knowledge', { ...rest, title_en: title, text_en: text, ...(one ? { replaces_id: one.id } : {}) }),
});

const SENDS = {
    approve: ['approved', (one) => center.post(`/public-knowledge/${one.id}/decision`, { agrees: true })],
    refuse: ['refused', (one) => center.post(`/public-knowledge/${one.id}/decision`, { agrees: false })],
    withdraw: ['withdrawn', (one) => center.post(`/public-knowledge/${one.id}/withdraw`)],
};
function act(name, one) {
    if (name === 'correct') return propose(one);
    const [said, send] = SENDS[name];

    return dialog.ask({ title: word(`${name}Title`, { title: asWritten(titleOf(one)) }), body: word(`${name}Body`), action: word(name), said: word(said), danger: name !== 'approve', fields: [], send: () => send(one) });
}
</script>

<template>
  <WorkforcePage :title="t('workforce.memory.pages.publicKnowledge')" :subtitle="word('subtitle')">
    <template v-if="(meta?.may ?? []).includes('propose')" #actions><UiButton variant="primary" @click="propose()">{{ word('propose') }}</UiButton></template>
    <div class="which">
      <SegmentedTabs v-if="states.length > 1" :options="states" :model-value="state" :aria-label="word('state')" @update:model-value="set({ state: $event === 'approved' ? null : $event })" />
      <FilterBar v-if="items.length > 0 || isNarrowed || hasFailed">
        <SearchField id="common-q" :model-value="filters.q" :label="word('find')" @update:model-value="set({ q: $event })" />
        <UiField :label="word('kind')" for-id="common-kind"><UiSelect id="common-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
      </FilterBar>
    </div>
    <AlertBanner v-if="waitsFailed" :body="word('waitsNotKnown')"><template #actions><UiButton size="sm" @click="waits.load()">{{ t('app.retry') }}</UiButton></template></AlertBanner>
    <ResourceState :resource="list.resource">
      <template #coming="{ state: at, closed, again }"><PageComing :state="at" :told="closed" form="step" :wide="8" :rows="[220, 220]" @retry="again" /></template>
      <PageComing v-if="isComing" state="loading" form="step" :wide="8" :rows="[220, 220]" />
      <NothingYet v-else-if="items.length === 0" :text="nothing"><UiButton v-if="isNarrowed" @click="set({ kind: null, q: null })">{{ word('showAll') }}</UiButton></NothingYet>
      <Gripping v-else form="step" :wide="8" :rows="[220, 220]" beside-first>
        <template #beside="{ grips }"><CommonRead :key="read.id" ref="reading" :one="read" :grips="grips" @act="act($event, read)" /></template>
        <template #lead="{ grips }"><CommonShelf :model-value="read.id" :items="items" :counts="counts" :kind="filters.kind" :says="(meta?.total ?? 0) === 0 ? nothing : null" :grips="grips" @update:model-value="picked = $event" /></template>
      </Gripping>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[25, 50]" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.which { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.which > :first-child:not(:last-child) { max-inline-size: 100%; overflow-x: auto; }
</style>
