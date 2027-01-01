<script setup>
/*
 * A company's records, a list of its duties, or the evidence that they were met, brought in from a file.
 *
 * The file is looked at first and nothing of it is kept: each row is shown as the record it would
 * become, beside everything that is wrong with it. Where a column goes by a name nobody here knows,
 * whoever has the file says what it is. It is taken in whole or not at all.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import CompanyHere from '../../components/legal/entity/CompanyHere.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import FileColumns from '../../components/legal/entity/FileColumns.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import AnswerLead from '../../components/legal/AnswerLead.vue';
import DotCount from '../../components/layout/DotCount.vue';
import FactGrid from '../../components/legal/FactGrid.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ModuleTabs from '../../components/legal/ModuleTabs.vue';
import OpeningRows from '../../components/legal/OpeningRows.vue';
import Paper from '../../components/legal/Paper.vue';
import PlainForm from '../../components/legal/PlainForm.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import { entityRecord as api } from '../../api/endpoints.js';
import { factRow, nameOf, textOf } from '../../lib/entityWords.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { periodName } from '../../lib/legalDuty.js';
import { partPath } from '../../lib/entityParts.js';
import { provideEntityRecord, useAbout } from '../../composables/useEntityRecord.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useRecordId } from '../../composables/useLegalScope.js';

/** What a file can hold, and what writing it takes besides filing the file itself. */
const HELD = { facts: 'legal.manage_entities', evidence: 'legal.manage_obligations', duties: 'legal.manage_obligations' };
/** How many records are drawn. The counts are of all of them, and so is every problem. */
const SHOWN = 100;
const TONES = { new: 'positive', already_here: 'neutral' };
/** What is wrong with a column, and is put right by saying what it is. */
const OF_A_COLUMN = ['no_such_heading', 'no_heading', 'twice'];

const { t, tn, locale } = useI18n();
const route = useRoute();
const auth = useAuthStore();
const filters = useFilterStore();
const named = useRecordId('entity');
const entityId = computed(() => Number(named.value));
const record = provideEntityRecord(entityId);
const { company, catalogue, words, changed } = record;

watch(entityId, (id) => filters.setEntity(id), { immediate: true });

const offered = Object.keys(HELD).filter((kind) => auth.can(HELD[kind]));
const holds = computed(() => (offered.includes(route.params.holds) ? route.params.holds : offered[0] ?? null));
const pathOf = (kind) => `/legal/entities/${entityId.value}/from-file${kind === offered[0] ? '' : `/${kind}`}`;
const tabs = computed(() => offered.map((kind) => ({ to: pathOf(kind), label: t(`legal.fromFile.holds.${kind}`) })));
const title = computed(() => (company.value ? nameOf(company.value, locale.value) : t('legal.fromFile.title')));

const needs = useAbout((entity, signal) => (holds.value === null ? Promise.resolve(null) : api.fileNeeds(entity, holds.value, signal)), () => holds.value, record);
const asks = computed(() => needs.data.value?.data ?? null);

/* ── Looking at a file, and taking it in ──────────────────────────────────────────────── */

const looked = ref(null);
const taken = ref(null);
const { busy, refusals, run, forget } = useAct();

function putAway() {
    looked.value = null;
    taken.value = null;
    forget();
}
watch([entityId, holds], putAway);

const fields = computed(() => [{
    key: 'file', type: 'file', label: t('legal.fromFile.file'), accept: '.csv,.xlsx', required: true, wide: true,
    hint: t('legal.fromFile.fileHint', { n: formatNumber(asks.value?.most_rows ?? 0, { locale: locale.value }) }),
}]);

/** What this reader says of the columns their heading does not tell, by the letter above each. */
const said = ref({});
/** What each was read as, nothing where nobody has said it. */
const readAs = ({ columns }) => Object.fromEntries(columns.map(({ letter, read_as: is }) => [letter, is ?? '']));
/** What was said since is not what was looked at, so the file is read again before it is taken in. */
const isSaidAnew = computed(() => Object.entries(readAs(looked.value)).some(([letter, is]) => said.value[letter] !== is));
const byLetter = (columns) => Object.fromEntries(Object.entries(columns).map(([letter, is]) => [`columns[${letter}]`, is]));

async function read(file, columns) {
    const { data } = await api.lookAtFile(entityId.value, holds.value, { file, ...byLetter(columns) });
    looked.value = { ...data, file };
    said.value = readAs(data);
}
const readAgain = () => read(looked.value.file, said.value);
async function look({ file }) {
    putAway();
    await read(file, {});
}

const take = () => run(async () => {
    const { file, file_sha256: digest } = looked.value;
    const { data } = await api.takeFile(entityId.value, holds.value, { file, file_sha256: digest, ...byLetter(readAs(looked.value)) });
    looked.value = null;
    taken.value = data;
    changed();
});

/* ── What the file says ───────────────────────────────────────────────────────────────── */

const isNotRead = computed(() => looked.value.problems.length > 0);
const isAsking = computed(() => [looked.value, ...looked.value.rows].some(({ problems }) => problems.some(({ code }) => OF_A_COLUMN.includes(code))));
const lead = computed(() => {
    const { counts } = looked.value;
    if (isNotRead.value) return t('legal.fromFile.notRead');
    if (counts.refused > 0) return tn('legal.fromFile.refused', counts.refused);

    return counts.new === 0 ? t('legal.fromFile.nothingNew') : tn('legal.fromFile.willAdd', counts.new);
});
const counted = computed(() => {
    const { counts, file_name: name } = looked.value;
    const some = (n) => (n > 0 ? formatNumber(n, { locale: locale.value }) : null);

    return [
        { key: 'name', label: t('legal.fromFile.file'), value: name },
        { key: 'read', label: t('legal.fromFile.rows'), value: some(counts.read) },
        { key: 'new', label: t('legal.fromFile.state.new'), value: some(counts.new) },
        { key: 'already', label: t('legal.fromFile.state.already_here'), value: some(counts.already_here) },
        { key: 'refused', label: t('legal.fromFile.wrong'), value: some(counts.refused) },
    ];
});

const wrongColumns = computed(() => [
    { key: 'line', label: t('legal.fromFile.row'), numeric: true },
    { key: 'column', label: t('legal.fromFile.column') },
    { key: 'why', label: t('legal.shared.why'), primary: true, prose: true },
]);
const wrong = computed(() => [
    ...looked.value.problems,
    ...looked.value.rows.flatMap(({ line, problems }) => problems.map((problem) => ({ line, ...problem }))),
].map(({ line, column, ...problem }, id) => ({
    id, line: line === null ? '' : formatNumber(line, { locale: locale.value }), column: nameOf(column, locale.value) ?? '', why: textOf(problem, locale.value),
})));

const joined = (parts) => parts.filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

/** A row as the record it becomes. Who wrote it down and when is not true of it yet. */
function factOf({ line, state, shown }) {
    const kind = catalogue.factKinds[shown.fact_key];
    if (!kind) return null;
    const { name, about, aside, facts } = factRow({ ...shown, id: line }, kind, words.value);

    return {
        key: line, name, aside, about: joined([nameOf(kind, locale.value), about]), state: t(`legal.fromFile.state.${state}`), tone: TONES[state],
        facts: facts.filter(({ key }) => !['recorded', 'checked', 'paper', 'closing'].includes(key)),
    };
}
const on = (date) => (date ? formatDate(date, locale.value) : null);
function proofOf({ line, state, shown }) {
    return {
        key: line, name: nameOf(shown.duty, locale.value), aside: nameOf(shown.proof, locale.value),
        about: joined([shown.duty.due_on ? t('legal.fromFile.dueOn', { on: on(shown.duty.due_on) }) : null, shown.reference]),
        state: t(`legal.fromFile.state.${state}`), tone: TONES[state],
        facts: [
            { key: 'shows', label: t('legal.duty.evidence.shows'), value: nameOf(shown.shows, locale.value) },
            { key: 'reference', label: t('legal.duty.evidence.reference'), value: shown.reference },
            { key: 'on', label: t('legal.duty.evidence.on'), value: on(shown.occurred_on) },
            { key: 'until', label: t('legal.duty.evidence.until'), value: on(shown.valid_until) },
        ],
    };
}
/** One a rule here describes goes by that rule's name and period, whatever else the row said. */
function dutyOf({ line, state, shown }) {
    return {
        key: line, name: nameOf(shown, locale.value), aside: shown.by_rule ? t('legal.fromFile.byRule') : null,
        about: joined([nameOf(shown.place, locale.value), shown.by_rule ? periodName(shown.period_key, { t, locale: locale.value }) : null]),
        state: t(`legal.fromFile.state.${state}`), tone: TONES[state],
        facts: [
            { key: 'subject', label: t('legal.duty.subject'), value: nameOf(shown.subject, locale.value) },
            { key: 'due', label: t('legal.fromFile.due'), value: on(shown.due_on) },
            { key: 'basis', label: t('legal.duty.add.basis'), value: shown.basis },
        ],
    };
}
const recorded = computed(() => looked.value.rows.filter(({ shown }) => shown !== null));
const drawn = computed(() => recorded.value.slice(0, SHOWN).map({ facts: factOf, evidence: proofOf, duties: dutyOf }[holds.value]).filter(Boolean));

/* ── What a file has to say ───────────────────────────────────────────────────────────── */

/** The columns that have to be filled in on every row, and those that are where they apply. */
const needed = (isNeeded) => asks.value.columns.filter((column) => Boolean(column.needed) === isNeeded);
const namesOf = (rows) => formatList(rows.map((row) => nameOf(row, locale.value)), locale.value);
const kinds = computed(() => asks.value.kinds.map((kind) => ({
    key: kind.key, name: nameOf(kind, locale.value), about: namesOf(kind.needs),
    facts: [
        { key: 'needs', label: t('legal.fromFile.needsThese'), value: namesOf(kind.needs) },
        { key: 'may', label: t('legal.fromFile.mayHave'), value: kind.may_have.length > 0 ? namesOf(kind.may_have) : null },
        ...[...kind.needs, ...kind.may_have].filter(({ choices }) => choices.length > 0)
            .map((field) => ({ key: field.key, label: t('legal.fromFile.oneOf', { field: nameOf(field, locale.value) }), value: namesOf(field.choices) })),
    ],
})));
const dutyColumns = computed(() => [
    { key: 'number', label: t('legal.fromFile.number'), numeric: true },
    { key: 'name', label: t('legal.fromFile.duty'), primary: true, prose: true },
    { key: 'due', label: t('legal.fromFile.due'), nowrap: true },
]);
const duties = computed(() => asks.value.duties.map((duty) => ({
    id: duty.number, number: String(duty.number), name: nameOf(duty, locale.value), due: on(duty.due_on) ?? '',
})));
const ruledColumns = computed(() => [
    { key: 'name', label: t('legal.fromFile.duty'), primary: true, prose: true },
    { key: 'place', label: t('legal.applies.place') },
    { key: 'period', label: t('legal.fromFile.asWritten'), nowrap: true },
]);
const ruled = computed(() => asks.value.places.flatMap((place) => place.duties.map((duty) => ({
    id: `${place.id}-${duty.name}`, name: nameOf(duty, locale.value), place: nameOf(place, locale.value), period: duty.period_key ?? '',
}))));
</script>

<template>
  <LegalPage :title="title" :subtitle="t('legal.fromFile.subtitle')">
    <StateBlock v-if="holds === null" state="forbidden" :retryable="false" />
    <CompanyHere v-else>
      <ModuleTabs v-if="tabs.length > 1" :tabs="tabs" :label="t('legal.fromFile.title')" />

      <AnswerLead v-if="taken" :label="t('legal.fromFile.done')" :statement="tn('legal.fromFile.taken', taken.counts.new)">
        <template #answer>
          <p class="file__body">{{ t(`legal.fromFile.takenBody.${holds}`) }}</p>
          <p class="file__links">
            <router-link v-if="taken.document" :to="{ name: 'legal.document', params: { document: taken.document.id } }">{{ t('legal.fromFile.openPaper') }}</router-link>
            <router-link v-if="holds === 'facts'" :to="partPath(entityId, 'standing')">{{ t('legal.fromFile.openCompany') }}</router-link>
            <router-link v-else :to="{ name: 'legal.status', query: { entity: entityId } }">{{ t('legal.fromFile.openDuties') }}</router-link>
          </p>
        </template>
      </AnswerLead>

      <template v-if="looked">
        <AnswerLead :label="t('legal.fromFile.found')" :statement="lead">
          <template #answer>
            <p v-if="isAsking || wrong.length > 0" class="file__body">{{ t(isAsking ? 'legal.fromFile.columns.body' : 'legal.fromFile.whole') }}</p>
            <template v-else-if="looked.may_be_taken_in && !isSaidAnew">
              <p class="file__body">{{ t(`legal.fromFile.takeBody.${holds}`) }}</p><RefusalNote :reasons="refusals" />
              <UiButton class="file__take" variant="primary" :loading="busy" @click="take">{{ t('legal.fromFile.take') }}</UiButton>
            </template>
          </template>
          <template #facts><FactGrid :facts="counted" /></template>
          <template v-if="looked.counts.read > 0" #default><DotCount :count="looked.counts.new" :of="looked.counts.read" :lines="3" hue="teal" /></template>
        </AnswerLead>

        <FileColumns v-if="looked.columns.length > 0" v-model="said" :columns="looked.columns" :asks="asks" :read="readAgain" :is-said-anew="isSaidAnew" />

        <Paper v-if="wrong.length > 0" :title="t('legal.fromFile.wrong')">
          <DataTable :columns="wrongColumns" :rows="wrong">
            <template #cell-column="{ value }"><bdi>{{ value }}</bdi></template>
          </DataTable>
        </Paper>

        <Paper v-if="drawn.length > 0" :title="t('legal.fromFile.records')">
          <OpeningRows v-slot="{ row }" :rows="drawn"><FactList :facts="row.facts" /></OpeningRows>
          <p v-if="recorded.length > drawn.length" class="file__more">{{ t('legal.fromFile.first', { n: formatNumber(drawn.length, { locale }), all: formatNumber(recorded.length, { locale }) }) }}</p>
        </Paper>
      </template>

      <AnswerLead v-if="needs.blocked.value" :label="t(looked || taken ? 'legal.fromFile.another' : 'legal.fromFile.choose')">
        <PlainForm :action="t('legal.fromFile.look')" :fields="fields" :send="look" :about="`${entityId}-${holds}`" />
      </AnswerLead>
      <ResourceState :resource="needs" :rows="6"><Gripping form="step" :rows="[110, 150]">
        <template #lead="{ grips }">
          <AnswerLead :label="t(looked || taken ? 'legal.fromFile.another' : 'legal.fromFile.choose')" :grips="grips">
            <PlainForm :action="t('legal.fromFile.look')" :fields="fields" :send="look" :about="`${entityId}-${holds}`" />
          </AnswerLead>
        </template>
        <template #beside="{ grips }">
          <Tile hue="sky" :title="t('legal.fromFile.everyRow')" :wide="12" :grips="grips"><ul class="file__names"><li v-for="one in needed(true)" :key="one.key">{{ nameOf(one, locale) }}</li></ul></Tile>
        </template>
        <Tile :title="t('legal.fromFile.whereItApplies')" :wide="12"><ul class="file__names"><li v-for="one in needed(false)" :key="one.key">{{ nameOf(one, locale) }}</li></ul></Tile>
      </Gripping></ResourceState>
      <ListNotes :notes="[t('legal.fromFile.needsBody')]" />
      <Paper v-if="asks && holds === 'facts'" :title="t('legal.fromFile.kinds')" :subtitle="t('legal.fromFile.kindsBody')">
        <OpeningRows v-slot="{ row }" class="opening--two" :rows="kinds"><FactList :facts="row.facts" /></OpeningRows>
      </Paper>
      <template v-if="asks && holds === 'evidence'">
        <Paper :title="t('legal.fromFile.proofs')">
          <FactList
            :facts="[
              { key: 'proofs', label: t('legal.fromFile.oneOf', { field: t('legal.duty.evidence.kind') }), value: namesOf(asks.proofs) },
              { key: 'shows', label: t('legal.fromFile.oneOf', { field: t('legal.duty.evidence.shows') }), value: namesOf(asks.shows) },
            ]"
          />
        </Paper>
        <Paper :title="t('legal.fromFile.duties')" :subtitle="t('legal.fromFile.dutiesBody')">
          <DataTable v-if="duties.length > 0" :columns="dutyColumns" :rows="duties" />
          <p v-else class="file__more">{{ t('legal.fromFile.noDuties') }}</p>
          <p v-if="asks.duties_in_all > duties.length" class="file__more">{{ t('legal.fromFile.first', { n: formatNumber(duties.length, { locale }), all: formatNumber(asks.duties_in_all, { locale }) }) }}</p>
        </Paper>
      </template>
      <template v-if="asks && holds === 'duties'">
        <Paper :title="t('legal.fromFile.subjects')">{{ namesOf(asks.subjects) }}</Paper>
        <Paper :title="t('legal.fromFile.ruled')" :subtitle="t('legal.fromFile.ruledBody')">
          <DataTable v-if="ruled.length > 0" :columns="ruledColumns" :rows="ruled">
            <template #cell-period="{ value }"><bdi data-code>{{ value }}</bdi></template>
          </DataTable>
          <p v-else class="file__more">{{ t('legal.fromFile.noneRuled') }}</p>
        </Paper>
      </template>
    </CompanyHere>
  </LegalPage>
</template>

<style scoped>
.file__body { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.file__take { margin-block-start: var(--space-3); }
.file__links { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); margin: var(--space-3) 0 0; font-size: var(--type-1); font-weight: var(--weight-word); }
.file__links a { color: var(--brand-ink); text-decoration-line: underline; }
.file__names { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-read); }
.file__more { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
