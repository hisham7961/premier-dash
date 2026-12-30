<script setup>
/* What every office may be told: public law, concepts, observations and templates. It names no company, and a person reads it before it is common. */
import { computed } from 'vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { COMMON_KINDS, wordOf } from '../../../lib/workforce/memory.js';
import { asWritten, directionOf, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.common.${key}`, values);
const center = useWorkforceApi();
const list = useWorkforceList((ask, params) => ask('/public-knowledge', params), ['state', 'kind', 'q'], { among: { state: ['approved', 'proposed', 'refused', 'withdrawn', 'replaced'], kind: COMMON_KINDS } });
const { rows, meta, filters, set } = list;
const dialog = useDialog(() => list.resource.load());

const titleOf = (one) => inLocale(one, 'title', locale.value);
const day = (value) => formatDate(value, locale.value);
const states = computed(() => ['approved', ...(meta.value?.states ?? []).filter((one) => one !== 'approved')].map((value) => ({ value, label: word(`states.${value}`) })));
const state = computed(() => filters.value.state || 'approved');
const kinds = computed(() => [{ value: '', label: word('everyKind') }, ...COMMON_KINDS.map((value) => ({ value, label: wordOf(t, 'kind', value) }))]);
const isNarrowed = computed(() => filters.value.kind !== '' || filters.value.q !== '');

const propose = (one = null) => dialog.ask({
    title: word('formTitle'), body: [word('formBody'), one && word('replaces')].filter(Boolean).join(' '), action: word('send'), said: word('sent'), size: 'lg',
    held: one ? { kind: one.kind, title: one.title, title_ar: one.title_ar, text: one.text, text_ar: one.text_ar, source_name: one.source.name, source_url: one.source.url } : {},
    fields: [
        { key: 'kind', type: 'choice', label: word('kind'), options: kinds.value.slice(1), required: true },
        { key: 'title', type: 'both', label: word('titleField'), required: true },
        { key: 'text', type: 'bothLong', label: word('textField'), required: true },
        { key: 'source_name', type: 'text', label: word('sourceName'), required: true },
        { key: 'source_url', type: 'text', label: word('sourceUrl'), hint: word('sourceUrlHint') },
        { key: 'as_of', type: 'date', label: word('asOfField'), required: true },
        { key: 'valid_until', type: 'date', label: word('untilField') },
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
    <div v-if="states.length > 1" class="states"><SegmentedTabs :options="states" :model-value="state" :aria-label="word('state')" @update:model-value="set({ state: $event === 'approved' ? null : $event })" /></div>
    <FilterBar>
      <SearchField id="common-q" :model-value="filters.q" :label="word('find')" @update:model-value="set({ q: $event })" />
      <UiField :label="word('kind')" for-id="common-kind"><UiSelect id="common-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
    </FilterBar>
    <WorkforceRegion quiet :title="word('title')" :resource="list.resource" :rows="6" :is-empty="(answer) => answer.data.length === 0" :empty="word(isNarrowed ? 'noneSo' : state === 'approved' ? 'none' : state === 'proposed' ? 'noneWaiting' : 'noneSo')">
      <ul class="items">
        <li v-for="one in rows" :key="one.id" class="one">
          <div class="one__head"><h3 class="one__title"><bdi :dir="directionOf(titleOf(one), locale)">{{ isolateFigures(titleOf(one)) }}</bdi></h3><StateMark v-if="state !== 'approved'" of="knowledge" :state="one.state" /></div>
          <p class="one__text"><bdi>{{ inLocale(one, 'text', locale) }}</bdi></p>
          <p v-if="one.is_over" class="one__late">{{ isolateFigures(word('over', { day: day(one.valid_until) })) }}</p>
          <p v-if="one.replaces_id !== null && one.state === 'proposed'" class="one__about">{{ word('replaces') }}</p>
          <ul class="one__facts">
            <li>{{ wordOf(t, 'kind', one.kind) }}</li>
            <li>{{ isolateFigures(word('asOf', { day: day(one.as_of) })) }}</li>
            <li v-if="one.valid_until && !one.is_over">{{ isolateFigures(word('until', { day: day(one.valid_until) })) }}</li>
            <li><a v-if="one.source?.url" :href="one.source?.url" target="_blank" rel="noopener noreferrer">{{ word('from', { name: asWritten(one.source?.name) }) }}</a><template v-else>{{ word('from', { name: asWritten(one.source?.name) }) }}</template></li>
          </ul>
          <div v-if="one.may?.length > 0" class="one__acts">
            <UiButton v-for="name in one.may" :key="name" size="sm" :variant="name === 'approve' ? 'primary' : 'secondary'" :aria-label="`${word(name)}: ${titleOf(one)}`" @click="act(name, one)">{{ word(name) }}</UiButton>
          </div>
        </li>
      </ul>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[25, 50]" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
      <template #empty>
        <UiButton v-if="isNarrowed" size="sm" @click="set({ kind: null, q: null })">{{ word('showAll') }}</UiButton>
      </template>
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.states { max-width: 100%; overflow-x: auto; }
.items, .one__facts { list-style: none; margin: 0; padding: 0; }
.one { padding: var(--space-4) var(--table-inset, var(--space-4)); }
.one__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.one__title { margin: 0; flex: 1 1 200px; min-width: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.one__text { margin: var(--space-1) 0 0; max-width: 78ch; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.one__late { margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--warning-text); }
.one__about { margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.one__facts { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin-block-start: var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.one__facts a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
.one__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
</style>
