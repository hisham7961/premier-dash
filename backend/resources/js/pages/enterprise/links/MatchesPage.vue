<script setup>
/*
 * The questions whether two are one. What waits is drawn first, a pair of circles for each on the lane of its kind and as large
 * as the money on it, with the one in hand on lime beside it, where it is answered. Under it the list for whoever works through
 * them: a record with two candidates stands together, and several of the same sort are ticked and answered in one go.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import InHand from '../../../components/enterprise/links/InHand.vue';
import MatchRow from '../../../components/enterprise/links/MatchRow.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Register from '../../../components/layout/Register.vue';
import QuestionLanes from '../../../components/enterprise/links/QuestionLanes.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { goTogether, sidesOf } from '../../../lib/enterprise/things.js';
import { standing } from '../../../lib/standing.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useThingActs } from '../../../composables/useThingActs.js';
import { useUiStore } from '../../../stores/ui.js';
import { listOver } from '../../../composables/centerList.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.links.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, { per_page: size, ...own }) => ask('/matches', { ...own, ...(size ? { size } : {}) }), ['kind', 'sureness', 'currency']);
const { rows, meta, filters, set, rowsAreOut } = list;
/** While a narrowing does not answer, the page stands and the rows alone are missing. */
const page = computed(() => (rowsAreOut.value ? standing : list.resource));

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
const isFirst = computed(() => rows.value.length === 0 && !list.isNarrowed.value && !rowsAreOut.value);
/** The drawing stays whole while the list is narrowed: what the list no longer holds steps back. */
const before = shallowRef([]);
watch(rows, (now) => { if (!list.isNarrowed.value) before.value = now; }, { immediate: true });
const drawn = computed(() => (before.value.length === 0 || rows.value.some(({ id }) => before.value.every((one) => one.id !== id)) ? rows.value : before.value));
const waiting = computed(() => (meta.value?.kinds ?? []).reduce((sum, { open }) => sum + open, 0) || (meta.value?.total ?? rows.value.length));

/** The question in hand: the one the reader took, else the first of the list that this reader may answer. */
const taken = ref(null);
const inHand = computed(() => rows.value.find(({ id }) => id === taken.value) ?? drawn.value.find(({ id }) => id === taken.value) ?? rows.value.find((one) => one.may_decide) ?? rows.value[0] ?? null);
const route = useRoute();
const at = (one) => ({ path: `/enterprise/matches/${one.id}`, query: route.query.entity ? { entity: route.query.entity } : {} });
const one = useThingActs(() => { taken.value = null; return list.resource.load(); });

const ticked = ref([]);
const chosen = computed(() => rows.value.filter(({ id }) => ticked.value.includes(id)));
watch(rows, () => { ticked.value = []; });
const tick = (id, on) => { ticked.value = on ? [...ticked.value, id] : ticked.value.filter((one) => one !== id); };

const dialog = useDialog(list.resource.load);
const answer = (yes) => dialog.ask({
    title: tn(`enterprise.links.${yes ? 'yesTo' : 'noTo'}`, chosen.value.length), about: formatList(chosen.value.map((one) => sidesOf(one, t, locale.value).sides[0].name), locale.value), action: word(yes ? 'yes' : 'no'), body: word(yes ? 'yesMeans' : 'noMeans'), said: word('answered'),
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
    <template #actions><UiButton size="sm" :loading="looking" @click="look">{{ word('look') }}</UiButton></template>
    <ResourceState :resource="page" :rows="6" page>
      <StateBlock v-if="isFirst" state="empty" shape="links" :title="word('none')" :body="word('noneMeans')" />
      <template v-else>
        <Gripping v-if="inHand && !rowsAreOut" form="step" beside-first :wide="8" :rows="[320]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('waitingFact')" :wide="12" :grips="grips">
              <p class="count"><FigureText :value="waiting" kind="count" /><span>{{ word('waitingSay') }}</span></p>
              <QuestionLanes :questions="drawn" :kinds="meta.kinds ?? []" :kind="filters.kind" :in-hand="inHand.id" :held="rows.map(({ id }) => id)" @kind="set({ kind: $event })" @take="taken = $event" />
              <p class="key">{{ word('lanes.key') }}</p>
            </Tile>
          </template>
          <template #beside="{ grips }"><InHand :match="inHand" :to="at(inHand)" :is-first="taken === null" :is-waiting="chosen.length > 0" :grips="grips" @yes="one.yes(inHand)" @no="one.no(inHand)" /></template>
        </Gripping>

        <Register :label="t('enterprise.links.pages.matches')" :noun="word('all')" :held="list.isNarrowed.value && !rowsAreOut ? meta.total : null" opening="line" :notes="notes">
          <template #bar>
            <FilterBar>
              <UiField :label="word('kind')" for-id="matches-kind"><UiSelect id="matches-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
              <UiField :label="word('sure')" for-id="matches-sure"><UiSelect id="matches-sure" :model-value="filters.sureness" :options="sureness" @update:model-value="set({ sureness: $event })" /></UiField>
              <UiField :label="word('currency')" for-id="matches-currency"><UiSelect id="matches-currency" :model-value="filters.currency" :options="currencies" @update:model-value="set({ currency: $event })" /></UiField>
            </FilterBar>
          </template>
          <ResourceState v-if="rowsAreOut" :resource="list.resource" :rows="6" />
          <StateBlock v-else-if="rows.length === 0" state="empty" :title="word('noneFits')" stays><UiButton size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></StateBlock>
          <template v-else>
            <div v-if="chosen.length > 0" class="several on-signal" role="status">
              <span>{{ isolateFigures(tn('enterprise.links.chosen', chosen.length)) }}</span>
              <UiButton size="sm" variant="primary" @click="answer(true)">{{ word('yes') }}</UiButton>
              <UiButton size="sm" variant="secondary" @click="answer(false)">{{ word('no') }}</UiButton>
              <UiButton size="sm" variant="ghost" @click="ticked = []">{{ word('chooseNone') }}</UiButton>
            </div>
            <ul class="matches">
              <MatchRow v-for="(row, i) in rows" :key="row.id" :match="row" :to="at(row)" :again="i > 0 && rows[i - 1].thing === row.thing" :fits="goTogether(chosen, row)" :sure-is-usual="isQuiet(row)" :ticked="ticked.includes(row.id)" @update:ticked="tick(row.id, $event)" />
            </ul>
          </template>
          <template v-if="pages" #foot><TablePager :meta="pages" :per-page-options="[25, 50]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" /></template>
        </Register>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
    <LegalDialog :dialog="one.dialog" />
  </EnterprisePage>
</template>

<style scoped>
.count { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); margin: 0 0 var(--space-4); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.count span:last-child { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.key { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.matches { margin: 0; padding: 0; list-style: none; }
.several { position: sticky; inset-block-start: 64px; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-end: var(--space-3); padding: var(--space-3) var(--space-5); border-radius: var(--corner-pill); font-weight: var(--weight-name); }
.several span { margin-inline-end: auto; }
@media (max-width: 640px) { .several { border-radius: var(--corner-inner); } }
</style>
