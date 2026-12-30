<script setup>
/*
 * What happened, where, when, and is any of it unattended?
 *
 * Each event is a dot on the lane of its source and the day it happened on, in the hue of how grave it is and open as long
 * as nothing came of it. Beside it whether what comes in is worked off, on lime where a person has to help, and who heard.
 * A cell of the drawing narrows the list; a row carries a word for how grave it is and what came of it only where it
 * differs from the rest, and what an event says stands under its name.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import DayField from '../../../components/enterprise/hub/DayField.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HubHealth from '../../../components/enterprise/hub/HubHealth.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StatusChip from '../../../components/StatusChip.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WhoHeard from '../../../components/enterprise/hub/WhoHeard.vue';
import { HUE, SEVERITY, STATE, aboutOf, factOf, isUnsettled, say, worstOf } from '../../../lib/enterprise/hub.js';
import { formatDateTime } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { listOver } from '../../../composables/centerList.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { enterprise } from '../../../api/enterprise.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlayAgain } from '../../../composables/usePlayAgain.js';
import { useResource } from '../../../composables/useResource.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.${key}`, values);
const { scope } = useEnterpriseView();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/events', own), ['type', 'severity', 'source', 'turn', 'from', 'to']);
const { rows, meta, filters, set } = list;
/** How all of it stands, for whoever runs the center. A line beside the list and never in its way. */
const everywhere = useResource((signal) => enterprise.get({ kind: 'center' }, '/hub-health', {}, signal), { immediate: useAuthStore().can('enterprise.administer') });

const choices = (all, every) => computed(() => [{ value: '', label: word(every) }, ...(meta.value?.[all] ?? []).map((one) => ({ value: String(one.code ?? one.id), label: one.name ?? say(one, locale.value) }))]);
const [types, severities, sources, turns] = [choices('types', 'everyType'), choices('severities', 'anySeverity'), choices('sources', 'everySource'), choices('turns', 'anyTurn')];
const mayAgain = computed(() => meta.value?.may.includes('again') ?? false);

const ticked = ref([]);
watch(rows, () => { ticked.value = []; });
const chosen = computed(() => rows.value.filter(({ id }) => ticked.value.includes(id)));
const tick = (id, on) => { ticked.value = on ? [...ticked.value, id] : ticked.value.filter((one) => one !== id); };
const { dialog, play } = usePlayAgain(list.resource.load);

const to = (row) => ({ path: `/enterprise/events/${row.id}`, query: { entity: scope.value?.id } });

/*
 * How grave an event is and what came of it are the readings a reader is here for, and on a quiet page they are the same
 * word on every row. What every row agrees on is said once over the table; a row that differs keeps its word and its hue.
 */
const said = (row, key) => {
    if (key === 'severity') return say(row.severity, locale.value);
    if (key === 'turn') { const worst = worstOf(row.turns); return worst ? say(worst.state, locale.value) : word('nobody'); }

    return null;
};
const COLUMNS = computed(() => [
    { key: 'what', label: word('type') }, { key: 'says', label: word('facts') }, { key: 'severity', label: word('severity') },
    { key: 'source', label: word('source') }, { key: 'turn', label: word('turn') }, { key: 'when', label: word('when') },
]);
const grid = computed(() => sameForAll(COLUMNS.value, rows.value, {
    of: (row, key) => said(row, key),
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const isQuiet = (row, key) => isUsual(said(row, key), grid.value.usual[key]);
const has = (key) => grid.value.columns.some((one) => one.key === key);
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));
/** What an event comes to stands as a figure of its own; the rest of what it says is a line under its name, in the server's order. What has words of its own says them without its label. */
const amountOf = (row) => row.facts.find(({ kind }) => kind === 'amount') ?? null;
const underName = (row) => inOneLine([aboutOf(row, locale.value), ...row.facts.filter((fact) => fact !== amountOf(row)).slice(0, 2).map((fact) => (fact.words ? factOf(fact, locale.value) : `${say(fact.name, locale.value)}: ${factOf(fact, locale.value)}`))], locale.value);
/** Of the six choices, the three asked every day stand in the bar; how many of the others narrow the list is said on the button. */
const asideSet = computed(() => ['source', 'from', 'to'].filter((key) => filters.value[key]).length);
const columns = computed(() => [
    ...(mayAgain.value ? [{ key: 'pick', label: '', pick: true, width: '44px' }] : []),
    { key: 'what', width: '34%', label: word('type'), primary: true },
    ...(rows.value.some(amountOf) ? [{ key: 'amount', width: '15%', label: say(rows.value.find(amountOf).facts.find(({ kind }) => kind === 'amount').name, locale.value), numeric: true, figure: true, nothing: (row) => amountOf(row) === null }] : []),
    { key: 'source', width: '19%', label: word('source'), nothing: (row) => row.source === null },
    ...(has('severity') ? [{ key: 'severity', width: '11%', label: word('severity'), nothing: (row) => isQuiet(row, 'severity') }] : []),
    ...(has('turn') ? [{ key: 'turn', width: '11%', label: word('turn'), nothing: (row) => isQuiet(row, 'turn') }] : []),
    { key: 'when', width: '16%', label: word('when'), nowrap: true },
]);

/** The drawing stays whole while the list under it is narrowed: what was read before that is held, and what the list no longer holds steps back. */
const before = shallowRef([]);
watch(rows, (now) => {
    if (!list.isNarrowed.value) before.value = now;
    else before.value = before.value.map((one) => now.find(({ id }) => id === one.id) ?? one);
}, { immediate: true });
watch(() => scope.value?.id, () => { before.value = []; });
const drawn = computed(() => (list.isNarrowed.value && rows.value.some(({ id }) => before.value.every((one) => one.id !== id)) ? rows.value : before.value.length > 0 ? before.value : rows.value));
const dots = computed(() => drawn.value.map((one) => ({ id: one.id, at: one.occurred_at, lane: one.source === null ? { key: '', name: word('field.noSource') } : { key: one.source.id, name: one.source.name }, hue: HUE[one.severity.code], weight: Object.keys(HUE).indexOf(one.severity.code), isOpen: one.turns.some(({ state }) => isUnsettled(state)) })));
/** Those there are in the drawing, each with how many the list holds now. */
const isOf = (one) => ({ severity }) => severity.code === one.code;
const key = computed(() => (meta.value?.severities ?? []).filter((one) => drawn.value.some(isOf(one))).map((one) => ({ ...one, n: rows.value.filter(isOf(one)).length })).reverse());
const narrow = ({ lane, ...rest }) => set({ ...rest, ...(lane === undefined ? {} : { source: String(lane) }) });
/** What wants a hand is read before the drawing, and stands over a list with nothing in it yet. */
const isTold = computed(() => meta.value !== null && !['fine', 'nothing_yet'].includes(meta.value.health.state));
/** The table under it tells which of its rows is pointed at, or reached with the keys, by its place. */
const near = ref(null);
const point = ({ target }) => { const row = target.closest?.('tbody tr'); near.value = row ? rows.value[[...row.parentElement.querySelectorAll('tr')].indexOf(row)]?.id ?? null : null; };
const leave = () => { near.value = null; };
const pointedAt = { pointerover: point, focusin: point, pointerleave: leave, focusout: leave };
const there = (path) => ({ path, query: { entity: scope.value?.id } });
</script>

<template>
  <EnterprisePage :title="word('pages.events')" :subtitle="word('subtitle')">
    <ResourceState :resource="list.resource" :rows="8" page>
      <template v-if="list.isFirst.value">
        <HubHealth v-if="isTold" class="alone" :health="meta.health" :everywhere="everywhere.data.value?.data ?? null" :may-again="mayAgain" :messages="there('/enterprise/messages')" @show="set({ turn: $event })" />
        <StateBlock state="empty" :title="meta?.health.state === 'nothing_yet' ? word('health.nothing_yet') : word('none')" :body="meta?.health.state === 'nothing_yet' ? word('none') : null"><UiButton :to="there('/enterprise/events/follows')" variant="secondary">{{ word('follows') }}</UiButton></StateBlock>
      </template>
      <template v-else>
        <HubHealth v-if="drawn.length === 0 && meta" class="alone" :health="meta.health" :everywhere="everywhere.data.value?.data ?? null" :may-again="mayAgain" :messages="there('/enterprise/messages')" @show="set({ turn: $event })" />
        <Gripping v-else form="step" stacked :beside-first="isTold" :wide="8" :rows="[170, 120]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('field.title')" :wide="12" :grips="grips">
              <div class="told">
                <p class="told__n"><FigureText :value="meta?.total ?? rows.length" kind="count" /></p>
                <ul v-if="key.length > 0" class="told__key">
                  <li v-for="one in key" :key="one.code"><button type="button" :aria-pressed="filters.severity === one.code" @click="set({ severity: filters.severity === one.code ? '' : one.code })"><i :class="`hue-${HUE[one.code]}`" aria-hidden="true" />{{ say(one, locale) }}{{ ' ' }}<b class="num">{{ one.n }}</b></button></li>
                  <li v-if="dots.some(({ isOpen }) => isOpen)" class="told__open"><i aria-hidden="true" />{{ word('field.open') }}</li>
                </ul>
              </div>
              <DayField :items="dots" :chosen="{ lane: filters.source, from: filters.from, to: filters.to }" :held="list.isNarrowed.value ? rows.map(({ id }) => id) : null" :near="near" :label="word('field.title')" :say="(n) => isolateFigures(tn('enterprise.hub.field.events', n))" @choose="narrow" />
              <p v-if="meta && meta.last_page > 1" class="quiet told__part">{{ isolateFigures(word('field.part', { n: drawn.length })) }}</p>
            </Tile>
          </template>
          <template v-if="meta" #beside="{ grips }"><HubHealth :health="meta.health" :everywhere="everywhere.data.value?.data ?? null" :may-again="mayAgain" :messages="there('/enterprise/messages')" :grips="grips" @show="set({ turn: $event })" /></template>
          <WhoHeard v-if="meta" :events="rows.length > 0 ? rows : drawn" :hearers="meta.hearers" :to="there('/enterprise/events/follows')" />
        </Gripping>
        <div v-on="pointedAt">
          <Register :label="word('pages.events')" :noun="word('pages.events')" :held="meta?.total ?? null" opening="line" :notes="forAll">
            <template #bar>
              <FilterBar :hidden="asideSet">
                <UiField :label="word('type')" for-id="events-type"><UiSelect id="events-type" :model-value="filters.type" :options="types" @update:model-value="set({ type: $event })" /></UiField>
                <UiField :label="word('severity')" for-id="events-severity"><UiSelect id="events-severity" :model-value="filters.severity" :options="severities" @update:model-value="set({ severity: $event })" /></UiField>
                <UiField :label="word('turn')" for-id="events-turn"><UiSelect id="events-turn" :model-value="filters.turn" :options="turns" @update:model-value="set({ turn: $event })" /></UiField>
                <template #more>
                  <UiField :label="word('source')" for-id="events-source"><UiSelect id="events-source" :model-value="filters.source" :options="sources" @update:model-value="set({ source: $event })" /></UiField>
                  <UiField :label="word('from')" for-id="events-from"><UiInput id="events-from" type="date" :model-value="filters.from" :max="filters.to || null" @change="set({ from: $event.target.value })" /></UiField>
                  <UiField :label="word('to')" for-id="events-to"><UiInput id="events-to" type="date" :model-value="filters.to" :min="filters.from || null" @change="set({ to: $event.target.value })" /></UiField>
                </template>
              </FilterBar>
            </template>
            <StateBlock v-if="rows.length === 0" state="empty" :title="word('noneFits')" stays><UiButton size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></StateBlock>
            <template v-else>
              <div v-if="chosen.length > 0" class="several" role="status">
                <span>{{ isolateFigures(tn('enterprise.hub.chosen', chosen.length)) }}</span>
                <UiButton size="sm" variant="primary" :loading="dialog.opening.value === 'again'" @click="play(chosen, meta.hearers)">{{ word('again') }}</UiButton>
                <UiButton size="sm" variant="ghost" @click="ticked = []">{{ word('chooseNone') }}</UiButton>
              </div>
              <DataTable :columns="columns" :rows="rows" :row-to="to" framed>
                <template #cell-pick="{ row }"><input type="checkbox" class="pick" :checked="ticked.includes(row.id)" :aria-label="word('pick', { what: `${say(row.type, locale)} ${row.about_key ?? ''}`.trim() })" @click.stop @change="tick(row.id, $event.target.checked)" /></template>
                <template #cell-what="{ row }"><i class="grave" :class="`hue-${HUE[row.severity.code]}`" aria-hidden="true" /><router-link class="name" :to="to(row)" @click.stop>{{ say(row.type, locale) }}</router-link><span v-if="underName(row)" class="quiet">{{ isolateFigures(underName(row)) }}</span><span v-if="row.is_withheld" class="quiet">{{ word('withheld') }}</span></template>
                <template #cell-amount="{ row }"><FigureText v-if="amountOf(row)" :value="amountOf(row).value" :currency="amountOf(row).currency" :decimals="amountOf(row).decimals" :kind="amountOf(row).currency ? 'money' : 'decimal'" /></template>
                <!--
                    Where a row says no more than the line over the table, it is not printed again. It is still read out, so
                    that whoever hears the page hears every event with its severity and what came of it.
                -->
                <template #cell-severity="{ row }"><span v-if="isQuiet(row, 'severity')" class="sr-only">{{ say(row.severity, locale) }}</span><StatusChip v-else :tone="SEVERITY[row.severity.code]" :label="say(row.severity, locale)" /></template>
                <template #cell-source="{ row }"><bdi>{{ row.source?.name }}</bdi></template>
                <template #cell-turn="{ row }">
                  <span v-if="isQuiet(row, 'turn')" class="sr-only">{{ said(row, 'turn') }}</span>
                  <StatusChip v-else-if="worstOf(row.turns)" :tone="STATE[worstOf(row.turns).state.code]" :label="say(worstOf(row.turns).state, locale)" />
                  <span v-else class="quiet">{{ word('nobody') }}</span>
                </template>
                <template #cell-when="{ row }">{{ formatDateTime(row.occurred_at, locale) }}</template>
              </DataTable>
            </template>
            <template v-if="meta && meta.last_page > 1" #foot><TablePager :meta="meta" :per-page-options="[]" @page="(page) => set({ page })" /></template>
          </Register>
        </div>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { font-weight: var(--weight-name); color: var(--text); }
.quiet { display: block; font-weight: var(--weight-text); color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); }
.told { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-2) var(--space-5); margin-block-end: var(--space-4); }
.told__n { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.told__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.told__key button, .told__open { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 32px; padding-inline: var(--space-3); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; }
.told__key button { cursor: pointer; }
.told__key button:hover, .told__key button[aria-pressed='true'] { background: var(--up); color: var(--text); }
.told__key i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--hue); }
.told__open i { background: none; box-shadow: inset 0 0 0 2px var(--text-2); }
.told__part { margin: var(--space-3) 0 0; }
.alone { margin-block-end: var(--space-2); }
/* On a phone how grave it is stands behind the row, so its dot goes with the name. */
.grave { display: none; }
@media (max-width: 720px) { .grave { display: inline-block; inline-size: 9px; block-size: 9px; margin-inline-end: var(--space-2); border-radius: var(--corner-pill); background: var(--hue); } }
.pick { inline-size: 18px; block-size: 18px; accent-color: var(--signal-ink); }
.several { position: sticky; inset-block-start: 64px; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-end: var(--space-2); padding: var(--space-2) var(--space-5); border-radius: var(--corner-pill); background: var(--up); font-weight: var(--weight-name); }
.several span { margin-inline-end: auto; }
</style>
