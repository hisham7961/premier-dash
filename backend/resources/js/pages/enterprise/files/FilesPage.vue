<script setup>
/*
 * Statements and tables brought by hand: how far each source is brought, on days they share, with the file that waits for
 * somebody beside it, and then the files. The tables that are understood and the empty ones to fill in are looked up once in
 * a while and stand behind a line each.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import FilesReach from '../../../components/enterprise/files/FilesReach.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedLines from '../../../components/layout/FoldedLines.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import KnownShapes from '../../../components/enterprise/files/KnownShapes.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NextFile from '../../../components/enterprise/files/NextFile.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StatusChip from '../../../components/StatusChip.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiIcon from '../../../components/UiIcon.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { enterprise } from '../../../api/enterprise.js';
import { LOOKS, TONES } from '../../../lib/enterprise/files.js';
import { formatDate, formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { calledBy } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { standing } from '../../../lib/standing.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useDownload } from '../../../composables/useDownload.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.${key}`, more);
const named = (one) => (one ? inLanguage(locale.value, one.name, one.name_ar) : null);
const router = useRouter();
const center = useEnterpriseApi();
const { scope } = useEnterpriseView();

const older = ref([]);
const next = ref(null);
/** The source the list is narrowed to. The drawing stays whole. */
const only = ref('');
const files = useEnterpriseResource(async (ask) => { const answer = await ask('/files', only.value === '' ? {} : { source: only.value }); older.value = []; next.value = answer.data.next; return answer; }, { also: () => only.value });
/** What is known of the sources stands while a narrowing does not answer: the files alone are missing then. */
const held = shallowRef(null);
watch(() => scope.value?.id, () => { held.value = null; });
watch(files.data, (answer) => { if (answer) held.value = answer.data; });
const rowsAreOut = computed(() => files.data.value === null && held.value !== null && !['forbidden', 'off'].includes(files.state.value));
const now = computed(() => files.data.value?.data ?? (rowsAreOut.value ? { ...held.value, files: [] } : null));
const rows = computed(() => [...(now.value?.files ?? []), ...older.value]);
const isLoadingMore = ref(false);
/** Every file that was read of this company, as it stands now: a narrowed list takes none of them off the drawing. */
const known = shallowRef([]);
watch(() => scope.value?.id, () => { known.value = []; only.value = ''; });
/** Older files are still unread: what is drawn and counted is not every file. */
const isPart = ref(false);
watch([next, rows], () => { if (only.value === '' && !rowsAreOut.value) isPart.value = next.value !== null; });
watch(rows, (list) => { known.value = [...new Map([...known.value, ...list].map((one) => [one.id, one])).values()].sort((one, other) => other.id - one.id); }, { immediate: true });

async function more() {
    const whose = scope.value.id;
    isLoadingMore.value = true;
    try {
        const { data } = await enterprise.get(scope.value, '/files', { before: next.value, ...(only.value === '' ? {} : { source: only.value }) });
        // Another company was chosen in the meantime.
        if (scope.value?.id === whose) { older.value = [...older.value, ...data.files]; next.value = data.next; }
    } finally {
        isLoadingMore.value = false;
    }
}

useWhileUnderWay(() => older.value.length === 0 && rows.value.some(({ state }) => ['looking', 'taking', 'undoing'].includes(state.key)), () => files.load());

const open = (id) => ({ path: `/enterprise/integrations/files/${id}`, query: { entity: scope.value?.id } });
const dialog = useDialog();
const options = (list) => list.map((one) => ({ value: one.key ?? String(one.id), label: named(one) }));
const LETTERS = ['utf_8', 'windows_1256', 'iso_8859_6', 'windows_1252'];
const zones = () => Intl.supportedValuesOf('timeZone').map((zone) => ({ value: zone, label: zone }));

const nameOne = () => dialog.ask({
    title: word('source.open'), action: word('source.act'), said: word('source.done'), body: now.value.sources.length === 0 ? word('bring.first') : null,
    held: { zone: 'Asia/Kuwait' },
    fields: [
        { key: 'name', type: 'text', required: true, label: word('source.name'), hint: word('source.nameHint') },
        { key: 'kind', type: 'choice', required: true, label: word('source.kind'), options: options(now.value.source_kinds) },
        { key: 'currency', type: 'text', label: word('source.currency'), hint: word('source.currencyHint') },
        { key: 'zone', type: 'choice', required: true, label: word('source.zone'), options: zones() },
    ],
    send: (body) => center.post('/files/sources', body),
    after: () => files.load(),
}, 'source');

const bring = (source = null) => dialog.ask({
    title: word('bring.title'), action: word('bring.look'), said: null,
    body: word('bring.accepts', { size: formatNumber(Math.floor(now.value.most_bytes / 1048576), { locale: locale.value }), rows: formatNumber(now.value.most_rows, { locale: locale.value }) }),
    held: { source: source ?? (now.value.sources.length === 1 ? String(now.value.sources[0].id) : '') },
    fields: [
        { key: 'source', type: 'choice', required: true, label: word('bring.source'), options: options(now.value.sources) },
        { key: 'file', type: 'file', required: true, label: word('bring.file'), accept: now.value.accepts.join(',') },
        // Both are recognised by themselves, and are said only where that went wrong.
        { key: 'kind', type: 'choice', rest: true, label: word('bring.kind'), placeholder: word('bring.kindSelf'), options: options(now.value.kinds) },
        { key: 'letters', rest: true, type: 'choice', label: word('bring.letters'), placeholder: word('bring.lettersSelf'), options: LETTERS.map((value) => ({ value, label: word(`bring.letterKinds.${value}`) })) },
    ],
    send: (body) => {
        const form = new FormData();
        Object.entries(body).forEach(([key, value]) => { if (value !== null && value !== '') form.append(key, value); });

        return center.post('/files', form);
    },
    after: (answer) => router.push(open(answer.data.id)),
}, 'bring');

const { fetching, download } = useDownload();
const fetchTemplate = (kind) => download(() => center.raw(`/files/kinds/${kind}/template`, { language: locale.value }), `${kind}.csv`, kind);

const STATES = ['looked', 'stopped', 'looking', 'taking', 'undoing', 'taken', 'undone', 'let_go'];
const key = computed(() => [...new Map(known.value.map(({ state }) => [state.key, state])).values()].sort((one, other) => STATES.indexOf(one.key) - STATES.indexOf(other.key))
    .map((state) => ({ ...state, look: LOOKS[state.key] ?? 'waits', n: known.value.filter((one) => one.state.key === state.key).length })));
const brought = computed(() => now.value.sources.filter((one) => one.has_files).length);
const daysOf = ({ from, to }) => (from === null ? null : from === to ? formatDate(from, locale.value) : formatDateRange(from, to, locale.value));
const n = (value) => formatNumber(value, { locale: locale.value });
const inFile = ({ fresh, refused }) => [fresh > 0 ? tn('enterprise.files.history.fresh', fresh, { n: n(fresh) }) : null, refused > 0 ? tn('enterprise.files.history.refused', refused, { n: n(refused) }) : null].filter(Boolean);
/** That a file was taken in is what files are for: it is said once under the list, and a row says what else became of it. */
const isIn = (row) => row.state.key === 'taken';
const columns = computed(() => [
    { key: 'name', width: '40%', label: word('history.name'), primary: true },
    { key: 'days', label: word('history.days'), nowrap: true, nothing: (row) => row.from === null },
    { key: 'lines', label: word('history.rows'), nothing: (row) => inFile(row.rows).length === 0 },
    { key: 'state', label: word('history.state'), nothing: isIn },
    { key: 'at', label: word('history.when'), nowrap: true },
]);
const notes = computed(() => (rows.value.some(isIn) ? [t('enterprise.ground.usualRow', { label: word('history.state'), value: named(rows.value.find(isIn).state) })] : []));
const sources = computed(() => [{ value: '', label: word('reach.every') }, ...options(now.value.sources)]);

const near = ref(null);
const point = ({ target }) => { const row = target.closest?.('tbody tr'); near.value = row ? rows.value[[...row.parentElement.querySelectorAll('tr')].indexOf(row)]?.id ?? null : null; };
const leave = () => { near.value = null; };
const pointedAt = { pointerover: point, focusin: point, pointerleave: leave, focusout: leave };
const isFirst = computed(() => now.value?.sources.length === 0 && known.value.length === 0);
</script>

<template>
  <EnterprisePage :title="word('pages.files')" :subtitle="word('subtitle')">
    <template #actions>
      <template v-if="now !== null && !isFirst">
        <UiButton size="sm" variant="ghost" :loading="dialog.opening.value === 'source'" @click="nameOne">{{ word('source.open') }}</UiButton>
        <UiButton v-if="now.sources.length > 0" size="sm" @click="bring()">{{ word('bring.title') }}</UiButton>
      </template>
    </template>

    <ResourceState :resource="rowsAreOut ? standing : files" :rows="6" page>
      <StateBlock v-if="isFirst" state="empty" leads shape="days" :title="word('history.none')" :body="word('bring.first')"><UiButton variant="primary" :loading="dialog.opening.value === 'source'" @click="nameOne">{{ word('source.open') }}</UiButton></StateBlock>
      <template v-else>
        <Gripping v-if="now.sources.length > 0" form="step" stacked beside-first :wide="8" :rows="[200, 120]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('sources.title')" :wide="12" :grips="grips">
              <div class="told">
                <p class="told__n"><FigureText :value="brought" kind="count" /><span>{{ isolateFigures(tn('enterprise.files.reach.of', now.sources.length, { n: n(now.sources.length) })) }}</span></p>
                <ul v-if="key.length > 0" class="told__key">
                  <li v-for="one in key" :key="one.key"><i :class="`is-${one.look}`" aria-hidden="true" />{{ named(one) }}{{ ' ' }}<b class="num">{{ n(one.n) }}</b></li>
                  <li v-if="known.some(({ from }) => from === null)"><i class="is-stroke" aria-hidden="true" />{{ word('reach.noDays') }}</li>
                </ul>
              </div>
              <p v-if="isPart" class="told__part">{{ isolateFigures(word('reach.part', { n: n(known.length) })) }}</p>
              <FilesReach :sources="now.sources" :files="known" :chosen="only" :near="near" :at="open" @bring="bring" @choose="only = $event" />
            </Tile>
          </template>
          <template #beside="{ grips }"><NextFile :sources="now.sources" :files="known" :at="open" :grips="grips" @bring="bring" /></template>
          <NextFile after :sources="now.sources" :files="known" :at="open" @bring="bring" />
        </Gripping>

        <div v-if="known.length > 0" v-on="pointedAt">
          <Register :label="word('history.title')" :noun="word('history.title')" :held="next === null && !rowsAreOut ? rows.length : null" opening="line" :notes="notes">
            <template v-if="now.sources.length > 1" #bar><FilterBar><UiField :label="word('history.about')" for-id="files-source"><UiSelect id="files-source" v-model="only" :options="sources" /></UiField></FilterBar></template>
            <ResourceState v-if="rowsAreOut" :resource="files" :rows="6" />
            <StateBlock v-else-if="rows.length === 0" state="empty" :title="word('source.none')" stays><UiButton size="sm" @click="only = ''">{{ t('enterprise.hub.showAll') }}</UiButton></StateBlock>
            <DataTable v-else :columns="columns" :rows="rows" :row-to="(row) => open(row.id)" framed>
              <template #cell-name="{ row }">
                <router-link class="name" :to="open(row.id)" @click.stop><bdi>{{ row.name }}</bdi></router-link>
                <span class="under"><template v-if="row.kind">{{ named(row.kind) }}</template><bdi v-if="row.source">{{ row.source.name }}</bdi></span>
              </template>
              <template #cell-days="{ row }">{{ daysOf(row) }}</template>
              <template #cell-lines="{ row }"><span v-for="said in inFile(row.rows)" :key="said" class="said">{{ isolateFigures(said) }}</span></template>
              <template #cell-state="{ row }"><span v-if="isIn(row)" class="sr-only">{{ named(row.state) }}</span><StatusChip v-else :tone="TONES[row.state.key] ?? 'neutral'" :label="named(row.state)" /></template>
              <template #cell-at="{ row }">{{ formatDateTime(row.looked?.at, locale) }}</template>
            </DataTable>
            <template v-if="next !== null && !rowsAreOut" #foot><UiButton size="sm" :loading="isLoadingMore" @click="more">{{ word('history.more') }}</UiButton></template>
          </Register>
        </div>
        <StateBlock v-else state="empty" :title="word('history.none')" stays />
      </template>

      <!-- Also before anything was brought: a table to fill in is how a first file is made. -->
      <FoldedLines class="tables" :title="word('tables')" :level="2">
        <KnownShapes />
        <FoldedPart :label="word('templates.title')" :says="word('templates.note')">
          <ul class="empties"><li v-for="one in now.kinds" :key="one.key"><button type="button" :disabled="fetching !== null" :aria-label="calledBy(word('templates.get'), named(one))" @click="fetchTemplate(one.key)"><UiIcon name="collections" :size="16" />{{ named(one) }}</button></li></ul>
        </FoldedPart>
      </FoldedLines>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.told { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-2) var(--space-5); margin-block-end: var(--space-4); }
.told p { margin: 0; }
.told__n { display: flex; align-items: baseline; gap: var(--space-2); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.told__n span:last-child { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.told__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.told__key li { display: inline-flex; align-items: center; gap: var(--space-2); }
.told__key i { inline-size: 20px; block-size: 10px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.told__part { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.told__key i.is-waits { background: none; border: 3px solid var(--lime-hue); }
.told__key i.is-back { background: none; border: 2px dashed var(--text-3); }
.told__key i.is-stroke { inline-size: 5px; block-size: 18px; background: var(--text-2); }
.name { font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.under { display: grid; justify-items: start; font-weight: var(--weight-text); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.said { display: block; font-variant-numeric: tabular-nums; }
.tables { margin-block-start: var(--space-5); }
.empties { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.empties button { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 40px; padding-inline: var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text); font: inherit; font-size: var(--type-1); text-align: start; cursor: pointer; }
.empties button:hover { background: var(--text); color: var(--tile); }
</style>
