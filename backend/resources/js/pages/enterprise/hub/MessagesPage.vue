<script setup>
/*
 * Do the providers still tell us by themselves, and does anything they tell get lost?
 *
 * Each source that can is a lane: how its address stands, and every message that came through it as a dot on its day, in
 * the hue of what became of it. Beside it what is in the way first, with the step that ends it. The list under it says of
 * each message what it is about, and what became of it only where that is not what became of most.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import DoorList from '../../../components/enterprise/hub/DoorList.vue';
import EnterThere from '../../../components/enterprise/hub/EnterThere.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MessageFilters from '../../../components/enterprise/hub/MessageFilters.vue';
import NextAtDoors from '../../../components/enterprise/hub/NextAtDoors.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StatusChip from '../../../components/StatusChip.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { MESSAGE_HUE, STATE, aboutOf, isNothingInTheWay, isUnsettled, say } from '../../../lib/enterprise/hub.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { asTyped, inOneLine } from '../../../lib/bilingual.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { listOver } from '../../../composables/centerList.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useDoors } from '../../../composables/useDoors.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.messages.${key}`, values);
const api = useEnterpriseApi();
const { scope } = useEnterpriseView();
const doors = useEnterpriseResource((ask) => ask('/hooks'));
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/messages', own), ['state', 'source']);
const { rows, meta, filters, set } = list;
const { dialog: atDoor, made, actsOf } = useDoors(() => doors.load());
const all = computed(() => doors.data.value?.data ?? []);
const refusedDays = computed(() => doors.data.value?.refused_days ?? 0);

const about = (row) => aboutOf({ about: row.dataset, about_key: row.key }, locale.value);
const dialog = useDialog(list.resource.load);
const again = (row) => dialog.ask({
    title: word('againTitle'), about: inOneLine([about(row) ?? row.kind, row.source.name], locale.value), action: word('again'), said: word('againDone'),
    fields: [{ key: 'why', type: 'long', label: t('enterprise.hub.why'), hint: t('enterprise.hub.whyHint'), required: true, wide: true }],
    send: (body) => api.post(`/messages/${row.id}/again`, body),
});

/** The drawing stays whole while the list under it is narrowed, and what the list no longer holds steps back. */
const before = shallowRef([]);
/** How many came in all, known once the list was read whole. */
const inAll = ref(null);
watch(rows, (now) => {
    if (!list.isNarrowed.value) { before.value = now; inAll.value = meta.value?.total ?? null; }
    else before.value = before.value.map((one) => now.find(({ id }) => id === one.id) ?? one);
}, { immediate: true });
watch(() => scope.value?.id, () => { before.value = []; inAll.value = null; });
const drawn = computed(() => (list.isNarrowed.value && rows.value.some(({ id }) => before.value.every((one) => one.id !== id)) ? rows.value : before.value.length > 0 ? before.value : rows.value));
const ORDER = ['set_aside', 'held_back', 'working', 'waiting', 'done', 'not_for_us', 'dropped'];
const dots = computed(() => drawn.value.map((one) => ({ id: one.id, at: one.received_at, lane: { key: one.source.id, name: one.source.name }, hue: MESSAGE_HUE[one.state.code] ?? 'graphite', weight: ORDER.length - ORDER.indexOf(one.state.code), isOpen: isUnsettled(one.state) })));
const key = computed(() => {
    const known = new Map(drawn.value.map(({ state }) => [state.code, state]));

    return [...known.values()].sort((one, other) => ORDER.indexOf(one.code) - ORDER.indexOf(other.code)).map((state) => ({ ...state, isOpen: isUnsettled(state), n: drawn.value.filter((row) => row.state.code === state.code).length }));
});
const aside = computed(() => drawn.value.filter(({ state }) => state.code === 'set_aside'));

const states = computed(() => [{ value: '', label: word('anyState') }, ...(meta.value?.states ?? []).map((one) => ({ value: one.code, label: say(one, locale.value) }))]);
const sources = computed(() => [{ value: '', label: t('enterprise.hub.everySource') }, ...[...new Map([...all.value.map(({ source }) => source), ...drawn.value.map(({ source }) => source)].map((one) => [one.id, one])).values()].map((one) => ({ value: String(one.id), label: one.name }))]);

const read = (row) => inOneLine(row.read.map((one) => `${say(one, locale.value)}: ${formatNumber(one.count, { locale: locale.value })}`), locale.value);
/** What most messages became, and what most brought, is said once over the table; a row that differs keeps its word. */
const COLUMNS = computed(() => [{ key: 'about', label: word('about') }, { key: 'state', label: word('state') }, { key: 'came', label: word('came') }, { key: 'source', label: t('enterprise.hub.source') }]);
const said = (row, column) => ({ state: () => say(row.state, locale.value), source: () => row.source.name })[column]?.() ?? null;
const grid = computed(() => sameForAll(COLUMNS.value, rows.value, { of: said, said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }) }));
const isQuiet = (row, column) => isUsual(said(row, column), grid.value.usual[column]);
const has = (column) => grid.value.columns.some((one) => one.key === column);
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));
const columns = computed(() => [
    { key: 'about', width: '34%', label: word('about'), primary: true },
    ...(has('state') ? [{ key: 'state', width: '14%', label: word('state'), nothing: (row) => isQuiet(row, 'state') }] : []),
    ...(rows.value.some((row) => row.read.length > 0) ? [{ key: 'came', width: '12%', label: word('came'), nothing: (row) => row.read.length === 0 }] : []),
    ...(has('source') ? [{ key: 'source', width: '18%', label: t('enterprise.hub.source'), nothing: (row) => isQuiet(row, 'source') }] : []),
    { key: 'at', width: '16%', label: word('received'), nowrap: true },
    ...(rows.value.some(({ may }) => may.length > 0) ? [{ key: 'act', width: '16%', label: '', align: 'end', nowrap: true, nothing: ({ may }) => may.length === 0 }] : []),
]);

const near = ref(null);
const point = ({ target }) => { const row = target.closest?.('tbody tr'); near.value = row ? rows.value[[...row.parentElement.querySelectorAll('tr')].indexOf(row)]?.id ?? null : null; };
const leave = () => { near.value = null; };
const pointedAt = { pointerover: point, focusin: point, pointerleave: leave, focusout: leave };
const opens = useOpenable();
const toCatalogue = computed(() => ({ path: '/enterprise/integrations/catalogue', query: { entity: scope.value?.id } }));
/** Both have answered, no source can tell and nothing ever came. */
const isNothing = computed(() => list.isFirst.value && doors.data.value !== null && all.value.length === 0);
const isCalm = computed(() => isNothingInTheWay(all.value, aside.value.length));

/** The addresses and what came are two answers. The page waits for both, and one that fails takes nothing from the other. */
const isAnswered = ({ data, state }) => data.value !== null && ['ready', 'loading'].includes(state.value);
const hasFailed = ({ state }) => ['error', 'forbidden', 'offline'].includes(state.value);
const isListKnown = computed(() => isAnswered(list.resource));
const hasStood = ref(false);
watch(() => scope.value?.id, () => { hasStood.value = false; });
const stillOut = computed(() => {
    const both = [doors, list.resource];
    if (hasStood.value) return null;

    return both.some(isAnswered) ? both.find((one) => !isAnswered(one) && !hasFailed(one)) ?? null : both.find((one) => !hasFailed(one)) ?? doors;
});
watch(stillOut, (now) => { if (now === null) hasStood.value = true; }, { immediate: true });
</script>

<template>
  <EnterprisePage :title="t('enterprise.hub.pages.messages')" :subtitle="word('subtitle')">
    <ResourceState v-if="stillOut" :resource="stillOut" :rows="8" page />
    <StateBlock v-else-if="isNothing" state="empty" shape="links" :title="word('doorsNone')" :body="word('doorsNoneWhy')"><UiButton v-if="opens(toCatalogue)" :to="opens(toCatalogue)" variant="secondary">{{ word('toCatalogue') }}</UiButton></StateBlock>
    <template v-else>
      <ResourceState :resource="doors" :rows="3">
        <template #coming="{ state, closed, again: retry }"><Tile :title="word('doors')" :wide="12"><StateBlock :state="state" :rows="3" v-bind="closed" @retry="retry" /></Tile></template>
        <Gripping form="step" beside-first :wide="8" :rows="[170, 60]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('doors')" :wide="12" :grips="grips">
              <div class="told">
                <p v-if="inAll" class="told__n"><FigureText :value="inAll" kind="count" /><span>{{ tn('enterprise.hub.messages.arrived', inAll) }}</span></p>
                <p v-else-if="isListKnown && !list.isNarrowed.value" class="told__none">{{ word('none') }}</p>
                <p v-if="all.length === 0" class="told__none">{{ word('doorsNone') }}</p>
                <ul v-if="key.length > 0" class="told__key">
                  <li v-for="one in key" :key="one.code"><button type="button" :aria-pressed="filters.state === one.code" @click="set({ state: filters.state === one.code ? '' : one.code })"><i :class="[`hue-${MESSAGE_HUE[one.code] ?? 'graphite'}`, { 'is-ring': one.isOpen }]" aria-hidden="true" />{{ say(one, locale) }}{{ ' ' }}<b class="num">{{ one.n }}</b></button></li>
                </ul>
              </div>
              <DoorList :doors="all" :days="refusedDays" :items="dots" :chosen="{ lane: filters.source }" :held="list.isNarrowed.value ? rows.map(({ id }) => id) : null" :near="near" :is-last-told="isCalm" :acts-of="actsOf" @choose="({ lane }) => set({ source: String(lane ?? '') })" />
              <p v-if="meta && meta.last_page > 1" class="quiet told__part">{{ isolateFigures(t('enterprise.hub.field.part', { n: drawn.length })) }}</p>
            </Tile>
          </template>
          <template #beside="{ grips }"><NextAtDoors :doors="all" :days="refusedDays" :aside="aside.length" :may-again="aside.some(({ may }) => may.includes('again'))" :acts-of="actsOf" :grips="grips" @aside="set({ state: 'set_aside' })" /></template>
        </Gripping>
      </ResourceState>
      <ResourceState v-if="drawn.length > 0 || list.isNarrowed.value || !isListKnown || hasFailed(doors)" :resource="list.resource" :rows="6">
        <template #coming="{ state, closed, again: retry }"><Tile :title="word('list')" :wide="12"><MessageFilters v-if="list.isNarrowed.value && !['loading', 'forbidden'].includes(state)" :filters="filters" :states="states" :sources="sources" @set="set" /><StateBlock :state="state" :rows="6" v-bind="closed" @retry="retry" /></Tile></template>
        <div v-on="pointedAt">
          <Register :label="word('list')" :noun="word('list')" :held="list.isNarrowed.value ? meta?.total ?? null : null" opening="line" :notes="forAll">
            <template #bar>
              <MessageFilters :filters="filters" :states="states" :sources="sources" @set="set" />
            </template>
            <!-- Without the addresses nothing above says that none came. -->
            <StateBlock v-if="rows.length === 0 && !list.isNarrowed.value" state="empty" :title="word('none')" :retryable="false" stays />
            <StateBlock v-else-if="rows.length === 0" state="empty" :title="t('enterprise.hub.noneFits')" stays><UiButton size="sm" @click="list.clear()">{{ t('enterprise.hub.showAll') }}</UiButton></StateBlock>
            <DataTable v-else :columns="columns" :rows="rows" framed>
              <template #cell-about="{ row }">
                <span class="name">{{ isolateFigures(about(row) ?? row.kind) }}</span>
                <span v-if="about(row)" class="quiet"><bdi class="code">{{ row.kind }}</bdi></span>
                <span v-if="row.is_withheld" class="quiet">{{ t('enterprise.hub.withheld') }}</span>
                <span v-if="row.why" class="quiet why">{{ isolateFigures(say(row.why, locale)) }}</span>
                <span v-if="row.next_at && row.tries > 0" class="quiet">{{ isolateFigures(t('enterprise.hub.trace.next', { at: formatDateTime(row.next_at, locale) })) }}</span>
              </template>
              <template #cell-state="{ row }"><span v-if="isQuiet(row, 'state')" class="sr-only">{{ say(row.state, locale) }}</span><StatusChip v-else :tone="STATE[row.state.code]" :label="say(row.state, locale)" /></template>
              <template #cell-came="{ row }">{{ isolateFigures(read(row)) }}</template>
              <template #cell-source="{ row }"><bdi :class="{ 'sr-only': isQuiet(row, 'source') }">{{ row.source.name }}</bdi></template>
              <template #cell-at="{ row }">{{ formatDateTime(row.received_at, locale) }}</template>
              <template #cell-act="{ row }"><UiButton v-if="row.may.includes('again')" size="sm" :aria-label="`${word('again')}: ${asTyped(about(row) ?? row.kind)}`" @click="again(row)">{{ word('again') }}</UiButton></template>
            </DataTable>
            <template v-if="meta && meta.last_page > 1" #foot><TablePager :meta="meta" :per-page-options="[]" @page="(page) => set({ page })" /></template>
          </Register>
        </div>
      </ResourceState>
    </template>
    <LegalDialog :dialog="dialog" />
    <LegalDialog :dialog="atDoor" />
    <EnterThere :made="made" @close="made = null" />
  </EnterprisePage>
</template>

<style scoped>
.name { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.quiet { display: block; color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); }
.code { font-family: var(--font-mono, monospace); }
.why { color: var(--text-2); }
.told { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-2) var(--space-5); margin-block-end: var(--space-4); }
.told p { margin: 0; }
.told__n { display: flex; align-items: baseline; gap: var(--space-2); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.told__n span:last-child { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.told__none { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.told__key { display: flex; flex-wrap: wrap; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.told__key button { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 32px; padding-inline: var(--space-2); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; cursor: pointer; }
.told__key button:hover, .told__key button[aria-pressed='true'] { background: var(--up); color: var(--text); }
.told__key i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--hue); }
.told__key i.is-ring { background: none; box-shadow: inset 0 0 0 2px var(--hue); }
.told .told__part, .told__part { margin: var(--space-3) 0 0; }
</style>
