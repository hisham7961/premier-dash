<script setup>
/* The public lists that are searched without a charge. They are of the installation, and the page says so. */
import { computed, ref } from 'vue';
import ActDialog from '../../legal/ActDialog.vue';
import ActForm from '../../legal/ActForm.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { shortAddress } from '../../../lib/strategy/know.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    lists: { type: Array, required: true },
    /** Searches of public bodies that can be taken over as they are. */
    known: { type: Array, required: true },
    mayManage: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const center = useStrategyApi();
const { busy, refusals, run, forget } = useAct();

/** An open search is asked at an address with a place for the words in it. Whose it is says more than that. */
const addressOf = ({ kind, address }) => (kind === 'open_search' ? shortAddress(address).split(/[/?]/)[0] : address);
const about = (list) => {
    const lines = [t(`strategy.fetch.lists.kinds.${list.kind}`), addressOf(list)];
    if (list.finds === 'official') lines.push(t('strategy.fetch.lists.found.official'));
    if (list.read_at) lines.push(t('strategy.fetch.lists.readAt', { date: formatDateTime(list.read_at, locale.value) }));
    if (list.reason) lines.push({ text: said(list.reason, locale.value), tone: 'danger' });

    return lines;
};
const rows = computed(() => props.lists.map((list) => ({ key: list.id, name: list.name, about: about(list), state: t(list.is_on ? 'strategy.fetch.lists.on' : 'strategy.fetch.lists.off'), tone: 'neutral', list })));
const offered = computed(() => props.known.map((list) => ({ key: list.address, name: list.name, about: about(list), list })));

const choice = (group, keys) => keys.map((value) => ({ value, label: t(`strategy.fetch.lists.${group}.${value}`) }));
const fields = computed(() => [
    { key: 'kind', type: 'choice', label: t('strategy.fetch.lists.kind'), required: true, options: choice('kinds', ['feed', 'site_map', 'page', 'open_search']) },
    { key: 'name', type: 'text', label: t('strategy.fetch.lists.name'), required: true },
    { key: 'address', type: 'text', label: t('strategy.fetch.lists.address'), hint: t('strategy.fetch.lists.addressHint'), required: true, wide: true },
    { key: 'finds', type: 'choice', label: t('strategy.fetch.lists.finds'), required: true, options: choice('found', ['pages', 'news', 'shops', 'official']) },
    { key: 'language', type: 'text', label: t('strategy.fetch.lists.language'), hint: t('strategy.fetch.lists.languageHint') },
    { key: 'country', type: 'text', label: t('strategy.fetch.lists.country'), hint: t('strategy.fetch.lists.countryHint') },
]);

const isAdding = ref(false);
const removing = ref(null);
const add = (body) => center.post('/sources/lists', body);
const act = async (request) => { const isDone = await run(request); if (isDone) emit('changed'); return isDone; };
const turn = (list) => act(() => center.put(`/sources/lists/${list.id}`, { is_on: !list.is_on }));
const remove = async () => { if (await act(() => center.delete(`/sources/lists/${removing.value.id}`))) removing.value = null; };
</script>

<template>
  <PageSection :title="t('strategy.fetch.lists.title')" :subtitle="t('strategy.fetch.lists.subtitle')">
    <template v-if="mayManage" #actions><UiButton size="sm" @click="isAdding = true">{{ t('strategy.fetch.lists.add') }}</UiButton></template>
    <RefusalNote v-if="removing === null" :reasons="refusals" />
    <RowList v-if="rows.length > 0" class="lists" :rows="rows">
      <template v-if="mayManage" #acts="{ row }">
        <UiButton size="sm" variant="ghost" @click="turn(row.list)">{{ t(row.list.is_on ? 'strategy.fetch.ways.turnOff' : 'strategy.fetch.ways.turnOn') }}</UiButton>
        <UiButton size="sm" variant="danger-quiet" @click="forget(); removing = row.list">{{ t('strategy.fetch.lists.remove') }}</UiButton>
      </template>
    </RowList>
    <NothingYet v-else :text="t('strategy.fetch.lists.none')" />

    <FoldedPart v-if="mayManage && offered.length > 0" :label="t('strategy.fetch.lists.known')">
      <RowList :rows="offered">
        <template #acts="{ row }"><UiButton size="sm" :loading="busy" @click="act(() => add(row.list))">{{ t('strategy.fetch.lists.take') }}</UiButton></template>
      </RowList>
    </FoldedPart>

    <ActForm v-if="isAdding" open :title="t('strategy.fetch.lists.add')" :body="t('strategy.fetch.lists.addNote')" :action="t('strategy.fetch.lists.add')" :fields="fields" :send="add" @close="isAdding = false" @done="isAdding = false; emit('changed')" />
    <ActDialog v-if="removing" open danger :title="t('strategy.fetch.lists.removeOne', { name: removing.name })" :body="t('strategy.fetch.lists.removeNote')" :action="t('strategy.fetch.lists.remove')" :busy="busy" :refusals="refusals" @close="removing = null" @done="remove" />
  </PageSection>
</template>

<style scoped>
.offered { display: grid; gap: var(--space-2); margin-block-start: var(--space-4); }
.offered h3 { margin: 0; font-size: var(--type-1); font-weight: 500; }
</style>
