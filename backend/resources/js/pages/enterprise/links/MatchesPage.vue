<script setup>
/*
 * The questions whether two are one, those with the most money first. Several of the same sort are answered in one go.
 *
 * How sure the machine is said the same word in the same colour on question after question, which told a reader nothing
 * and coloured the whole register. It is said once above them, and a question carries the word only where it is not the
 * usual one. How many questions wait is the first thing on the page, and the line about their order stands with the
 * register it is about rather than under it.
 */
import { computed, ref, watch } from 'vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import MatchRow from '../../../components/enterprise/links/MatchRow.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StateBlock from '../../../components/StateBlock.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatNumber } from '../../../lib/format.js';
import { goTogether } from '../../../lib/enterprise/things.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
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

/*
 * The same reckoning the registers of the centre make over a column, made here over the questions of one screen: how
 * sure the machine is, when it is the same on nearly every question, belongs over the register and not on each of them.
 */
const grid = computed(() => sameForAll(
    [{ key: 'name', label: word('kind') }, { key: 'sure', label: word('sure') }, { key: 'worth', label: word('worth') }],
    rows.value.map((one) => ({ ...one, sure: sentenceOf(one.sureness.title, locale.value) })),
    { of: (row, key) => (key === 'sure' ? row.sure : null), said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }) },
));
const everySame = computed(() => !grid.value.columns.some(({ key }) => key === 'sure'));
const isQuiet = (one) => everySame.value || isUsual(sentenceOf(one.sureness.title, locale.value), grid.value.usual.sure);
const notes = computed(() => [...grid.value.forAll, word('order')]);
/** How many questions wait: the page is opened to work through them, so it says how many there are before it lists any. */
const waiting = computed(() => meta.value?.total ?? rows.value.length);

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
    <ResourceState :resource="list.resource" :rows="6">
      <LeadArea v-if="rows.length > 0" :label="word('waitingFact')" :metric="{ state: 'ok', value: waiting }" kind="count">
        <template #change><p class="reads">{{ word('waitingSay') }}</p></template>
      </LeadArea>
      <FilterBar>
        <UiField :label="word('kind')" for-id="matches-kind"><UiSelect id="matches-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
        <UiField :label="word('sure')" for-id="matches-sure"><UiSelect id="matches-sure" :model-value="filters.sureness" :options="sureness" @update:model-value="set({ sureness: $event })" /></UiField>
        <UiField :label="word('currency')" for-id="matches-currency"><UiSelect id="matches-currency" :model-value="filters.currency" :options="currencies" @update:model-value="set({ currency: $event })" /></UiField>
      </FilterBar>
      <StateBlock v-if="rows.length === 0" state="empty" depth="line" :title="word(list.isNarrowed.value ? 'noneFits' : 'none')" :body="word(list.isNarrowed.value ? 'noneFits' : 'none')">
        <UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton>
      </StateBlock>
      <Sheet v-else :title="t('enterprise.links.pages.matches')" :notes="notes">
        <SheetPart flush>
          <div v-if="chosen.length > 0" class="several" role="status">
            <span>{{ isolateFigures(tn('enterprise.links.chosen', chosen.length)) }}</span>
            <UiButton size="sm" @click="answer(true)">{{ word('yes') }}</UiButton>
            <UiButton size="sm" variant="secondary" @click="answer(false)">{{ word('no') }}</UiButton>
            <UiButton size="sm" variant="ghost" @click="ticked = []">{{ word('chooseNone') }}</UiButton>
          </div>
          <ul class="matches">
            <MatchRow v-for="one in rows" :key="one.id" :match="one" :to="{ path: `/enterprise/matches/${one.id}`, query: $route.query.entity ? { entity: $route.query.entity } : {} }" :fits="goTogether(chosen, one)" :sure-is-usual="isQuiet(one)" :ticked="ticked.includes(one.id)" @update:ticked="tick(one.id, $event)" />
          </ul>
          <TablePager v-if="pages" :meta="pages" :per-page-options="[25, 50]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
        </SheetPart>
      </Sheet>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.reads { margin: 0; max-inline-size: 60ch; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.matches { list-style: none; margin: 0; padding: 0; }
.several { position: sticky; top: 64px; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-bottom: var(--space-3); padding: var(--space-3) var(--space-4); background: var(--surface); border: 1px solid var(--brand-500); border-radius: var(--radius-lg); font-weight: 500; }
.several span { margin-inline-end: auto; }
</style>
