<script setup>
/* What was written to the reader, by them and about the work of the office. Every message is about something, and that opens from its line. */
import { computed } from 'vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MessageRow from '../../../components/workforce/talk/MessageRow.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWriting } from '../../../composables/useTalk.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.messages.${key}`, values);
/** What a page of a piece of work, a meeting or an employee narrows the list to in its link. */
const ABOUT = ['order', 'project', 'meeting', 'employee'];
const list = useWorkforceList(async (ask, { box, page, per_page: size, ...own }) => {
    const { data, meta } = await ask('/messages', { box: box || 'inbox', ...own, ...(page ? { page } : {}), ...(size ? { per_page: size } : {}) });

    return { data, meta: { ...meta, last_page: meta.pages, per_page: Number(size ?? 25) } };
}, ['box', 'kind', ...ABOUT]);
const { filters, rows, meta, set } = list;
const box = computed(() => filters.value.box || 'inbox');
const boxes = computed(() => ['inbox', 'unread', 'mentions', 'sent', 'all'].map((value) => ({
    value, label: value === 'unread' && meta.value?.unread > 0 ? isolateFigures(word('unreadCount', { n: formatNumber(meta.value.unread, { locale: locale.value }) })) : word(`box.${value}`),
})));
const KINDS = ['request', 'answer', 'evidence', 'clarification', 'review', 'escalation', 'handover', 'note'];
const kinds = computed(() => [{ value: '', label: word('anyKind') }, ...KINDS.map((value) => ({ value, label: t(`workforce.talk.kinds.${value}`) }))]);
const narrowed = computed(() => ABOUT.find((name) => filters.value[name] !== '') ?? null);
const isNarrowed = computed(() => narrowed.value !== null || filters.value.kind !== '');
const dialog = useDialog(() => list.resource.load());
const write = useWriting();
</script>

<template>
  <WorkforcePage :title="t('workforce.talk.pages.messages')" :subtitle="word('subtitle')">
    <template v-if="meta?.may?.includes('write')" #actions><UiButton variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(write({ may: meta.may }))">{{ t('workforce.talk.write.open') }}</UiButton></template>
    <SegmentedTabs :model-value="box" :options="boxes" :aria-label="word('boxes')" @update:model-value="set({ box: $event === 'inbox' ? '' : $event })" />
    <FilterBar>
      <UiField :label="word('kind')" for-id="messages-kind"><UiSelect id="messages-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
    </FilterBar>
    <p v-if="narrowed" class="narrowed"><span>{{ word(`only.${narrowed}`) }}</span><UiButton size="sm" variant="ghost" @click="set({ [narrowed]: '' })">{{ word('showAll') }}</UiButton></p>
    <WorkforceRegion quiet :title="word(`box.${box}`)" :resource="list.resource" :rows="6" :is-empty="(answer) => answer.data.length === 0" :empty="word(isNarrowed ? 'noneFits' : `none.${box}`)">
      <ul class="messages"><MessageRow v-for="one in rows" :key="one.id" :message="one" /></ul>
      <TablePager v-if="meta && meta.total > 25" :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
    </WorkforceRegion>
    <p class="narrowed">{{ word('inHouse') }}</p>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.messages { margin: 0; padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.narrowed { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 640px) { .messages { padding-inline: var(--space-4); } }
</style>
