<script setup>
/* What was written to the reader, by them and about the work of the office. The list stands beside the one that is open, and each has an address of its own. */
import { computed, shallowRef } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MessageRow from '../../../components/workforce/talk/MessageRow.vue';
import ListAndReading from '../../../components/layout/ListAndReading.vue';
import MessageReading from '../../../components/workforce/talk/MessageReading.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWriting } from '../../../composables/useTalk.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.messages.${key}`, values);
/** What a page of a piece of work, a meeting or an employee narrows the list to in its link. */
const ABOUT = ['order', 'project', 'meeting', 'employee'];
const BOXES = ['inbox', 'unread', 'mentions', 'sent', 'all'];
const KINDS = ['request', 'answer', 'evidence', 'clarification', 'review', 'escalation', 'handover', 'note'];
const list = useWorkforceList(async (ask, { box, page, per_page: size, ...own }) => {
    const { data, meta } = await ask('/messages', { box: box || 'inbox', ...own, ...(page ? { page } : {}), ...(size ? { per_page: size } : {}) });

    return { data, meta: { ...meta, last_page: meta.pages, per_page: Number(size ?? 25) } };
}, ['box', 'kind', ...ABOUT], { among: { box: BOXES, kind: KINDS } });
const { filters, rows, meta, set } = list;
const box = computed(() => filters.value.box || 'inbox');
const boxes = computed(() => BOXES.map((value) => ({
    value, label: value === 'unread' && meta.value?.unread > 0 ? isolateFigures(word('unreadCount', { n: formatNumber(meta.value.unread, { locale: locale.value }) })) : word(`box.${value}`),
})));
const kinds = computed(() => [{ value: '', label: word('anyKind') }, ...KINDS.map((value) => ({ value, label: t(`workforce.talk.kinds.${value}`) }))]);
const narrowed = computed(() => ABOUT.find((name) => filters.value[name] !== '') ?? null);
const isNarrowed = computed(() => narrowed.value !== null || filters.value.kind !== '');
/* The open one has an address of its own, `/workforce/messages/8`, and the list stands beside it there as well. */
const route = useRoute();
const router = useRouter();
const opens = useOpenable();
const word2 = (key) => t(`workforce.talk.message.${key}`);
const open = computed(() => (route.params.message ? Number(route.params.message) : null));
/** What is not read yet or asks for a decision comes first; one that is opened by its address and is in no box of this page stands over them, told from the message that is read beside it. */
const read = shallowRef(null);
const presses = (one) => one.in_your_inbox?.read_at === null;
const shown = computed(() => {
    const all = [...rows.value].sort((one, other) => presses(other) - presses(one) || (other.kind === 'escalation') - (one.kind === 'escalation'));

    return open.value === null || all.some(({ id }) => id === open.value) ? all : [read.value?.id === open.value ? read.value : { id: open.value, isElsewhere: true, words: null }, ...all];
});
const choose = (id) => { const to = opens(id === null ? '/workforce/messages' : `/workforce/messages/${id}`); if (to) router.push({ path: to, query: route.query }); };
const dialog = useDialog(() => list.resource.load());
const write = useWriting();
</script>

<template>
  <WorkforcePage :title="t('workforce.talk.pages.messages')" :subtitle="open === null ? word('subtitle') : null">
    <template v-if="meta?.may?.includes('write')" #actions><UiButton variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(write({ may: meta.may }))">{{ t('workforce.talk.write.open') }}</UiButton></template>
    <ResourceState :resource="list.resource" :rows="6">
      <template v-if="list.isFirst.value && open === null">
        <SegmentedTabs class="boxes" :model-value="box" :options="boxes" :aria-label="word('boxes')" @update:model-value="set({ box: $event === 'inbox' ? '' : $event })" />
        <NothingYet shape="reading" :text="word('none.inbox')" :means="word('inHouse')" />
      </template>
      <ListAndReading v-else :items="shown" :chosen="open" :label="word(`box.${box}`)" :name-of="(one) => one.words ?? word2('wordsGone')" @update:chosen="choose">
        <template #bar>
        <div class="bar">
          <SegmentedTabs :model-value="box" :options="boxes" :aria-label="word('boxes')" @update:model-value="set({ box: $event === 'inbox' ? '' : $event })" />
              <FilterBar>
          <UiField :label="word('kind')" for-id="messages-kind"><UiSelect id="messages-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
        </FilterBar>
          <p v-if="narrowed" class="narrowed"><span>{{ word(`only.${narrowed}`) }}</span><UiButton size="sm" variant="ghost" @click="set({ [narrowed]: '' })">{{ word('showAll') }}</UiButton></p>
        </div>
        </template>
        <template #item="{ item }"><MessageRow :message="item" listed /></template>
        <template #reading="{ item }"><MessageReading :key="item.id" :id="item.id" :is-opened="open === item.id" @read="list.resource.again()" @known="read = $event" /></template>
        <template #nothing><NothingYet class="none" :text="word(isNarrowed ? 'noneFits' : `none.${box}`)" /></template>
        <template v-if="meta && meta.total > 25" #foot><TablePager :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" /></template>
      </ListAndReading>
    </ResourceState>
    <p v-if="!list.isFirst.value || open !== null" class="narrowed">{{ word('inHouse') }}</p>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.boxes { margin-block-end: var(--space-2); }
.bar { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); }
.none { background: none; }
.narrowed { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
