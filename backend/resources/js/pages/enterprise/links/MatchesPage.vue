<script setup>
/* The questions whether two are one, those with the most money first. Several of the same sort are answered in one go. */
import { computed, ref, watch } from 'vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MatchRow from '../../../components/enterprise/links/MatchRow.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatNumber } from '../../../lib/format.js';
import { goTogether } from '../../../lib/enterprise/things.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { listOver } from '../../../composables/centerList.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.links.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, { per_page: size, ...own }) => ask('/matches', { ...own, ...(size ? { size } : {}) }), ['kind', 'sureness', 'currency']);
const { rows, meta, filters, set } = list;

const kinds = computed(() => [
    { value: '', label: word('everyKind') },
    ...(meta.value?.kinds ?? []).filter(({ key, open }) => open > 0 || key === filters.value.kind).map(({ key, title, open }) => ({ value: key, label: `${sentenceOf(title, locale.value)} (${formatNumber(open, { locale: locale.value })})` })),
]);
const sureness = computed(() => [{ value: '', label: word('anySureness') }, ...(meta.value?.sureness ?? []).map(({ key, title }) => ({ value: key, label: sentenceOf(title, locale.value) }))]);
const currencies = computed(() => [{ value: '', label: word('anyCurrency') }, ...[...new Set([filters.value.currency, ...rows.value.map(({ worth }) => worth?.currency)].filter(Boolean))].sort().map((value) => ({ value, label: value }))]);
const pages = computed(() => (meta.value && meta.value.total > 25 ? { ...meta.value, per_page: 25 } : null));

const ticked = ref([]);
const chosen = computed(() => rows.value.filter(({ id }) => ticked.value.includes(id)));
watch(rows, () => { ticked.value = []; });
const tick = (id, on) => { ticked.value = on ? [...ticked.value, id] : ticked.value.filter((one) => one !== id); };

const dialog = useDialog(list.resource.load);
const answer = (yes) => dialog.ask({
    title: tn(`enterprise.links.${yes ? 'yesTo' : 'noTo'}`, chosen.value.length), action: word(yes ? 'yes' : 'no'), body: word(yes ? 'yesMeans' : 'noMeans'), said: word('answered'),
    fields: [{ key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true }],
    send: (body) => api.post('/matches/several', { ...body, yes, matches: chosen.value.map(({ id, lock_version }) => ({ id, lock_version })) }),
});
const looking = ref(false);
async function look() {
    looking.value = true;
    try {
        await api.post('/matches/look');
        useUiStore().toast(word('looking'), 'success');
    } catch {
        useUiStore().toast(word('lookFailed'), 'danger');
    } finally {
        looking.value = false;
    }
}
</script>

<template>
  <EnterprisePage :title="t('enterprise.links.pages.matches')" :subtitle="word('subtitle')">
    <template #actions><UiButton variant="secondary" :loading="looking" @click="look">{{ word('look') }}</UiButton></template>
    <FilterBar>
      <UiField :label="word('kind')" for-id="matches-kind"><UiSelect id="matches-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
      <UiField :label="word('sure')" for-id="matches-sure"><UiSelect id="matches-sure" :model-value="filters.sureness" :options="sureness" @update:model-value="set({ sureness: $event })" /></UiField>
      <UiField :label="word('currency')" for-id="matches-currency"><UiSelect id="matches-currency" :model-value="filters.currency" :options="currencies" @update:model-value="set({ currency: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource" :rows="6">
      <NothingYet v-if="rows.length === 0" :text="word(list.isNarrowed.value ? 'noneFits' : 'none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
      <template v-else>
        <div v-if="chosen.length > 0" class="several" role="status">
          <span>{{ isolateFigures(tn('enterprise.links.chosen', chosen.length)) }}</span>
          <UiButton size="sm" @click="answer(true)">{{ word('yes') }}</UiButton>
          <UiButton size="sm" variant="secondary" @click="answer(false)">{{ word('no') }}</UiButton>
          <UiButton size="sm" variant="ghost" @click="ticked = []">{{ word('chooseNone') }}</UiButton>
        </div>
        <ul class="matches">
          <MatchRow v-for="one in rows" :key="one.id" :match="one" :to="{ path: `/enterprise/matches/${one.id}`, query: $route.query.entity ? { entity: $route.query.entity } : {} }" :fits="goTogether(chosen, one)" :ticked="ticked.includes(one.id)" @update:ticked="tick(one.id, $event)" />
        </ul>
        <TablePager v-if="pages" :meta="pages" :per-page-options="[25, 50]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
        <p class="note">{{ word('order') }}</p>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.matches { list-style: none; margin: 0; padding: var(--space-1) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.several { position: sticky; top: 64px; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-bottom: var(--space-3); padding: var(--space-3) var(--space-4); background: var(--surface); border: 1px solid var(--brand-500); border-radius: var(--radius-lg); font-weight: 500; }
.several span { margin-inline-end: auto; }
.note { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
