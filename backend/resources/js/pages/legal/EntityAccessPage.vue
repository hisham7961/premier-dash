<script setup>
/*
 * Who opens one legal entity's records, and letting somebody in by name.
 *
 * Most people reach an entity through a company they hold, and that is changed where companies are
 * given out. What is given here is the exception: this entity and no other, for a purpose, and for
 * somebody from outside the business until a day.
 */
import { computed, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import ChoiceList from '../../components/legal/guardrails/ChoiceList.vue';
import DataTable from '../../components/DataTable.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import AnswerLead from '../../components/legal/AnswerLead.vue';
import CountList from '../../components/legal/CountList.vue';
import DayLine from '../../components/DayLine.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import Paper from '../../components/legal/Paper.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateTime, formatList } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { legal as api } from '../../api/endpoints.js';
import { counted, today } from '../../lib/legalRisk.js';
import { daysTo } from '../../lib/entityWords.js';
import { useQuietColumns } from '../../composables/useQuietColumns.js';
import { useAct } from '../../composables/useAct.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useRoute } from 'vue-router';
import { useUiStore } from '../../stores/ui.js';

const route = useRoute();
const { t, tn, locale } = useI18n();
const ui = useUiStore();

/** Kept while the page is being left: the address changes before the page is gone. */
const id = computed((before) => route.params.entity ?? before);
const resource = useCompanyResource((signal) => api.entityAccess(id.value, signal), () => id.value);

const access = computed(() => resource.data.value?.data ?? null);
const meta = computed(() => resource.data.value?.meta ?? null);
const called = computed(() => access.value && asWritten(inLocale(access.value.entity, 'name', locale.value)));
const title = computed(() => (called.value === null ? t('legal.access.link') : t('legal.access.title', { entity: called.value })));

const kindName = (key) => meta.value.words[key][locale.value];
const nameOf = (person) => (person.you ? t('legal.access.you', { name: asWritten(person.name) }) : person.name);

/* ── Who is let in by name ─────────────────────────────────────────────────────────────── */

// One that begins on a later day has not ended: it stands with the others, and says that it opens nothing yet.
const standing = computed(() => access.value.grants.filter((grant) => grant.stands || !grant.ended));
const over = computed(() => access.value.grants.filter((grant) => !grant.stands && grant.ended));

const purposeOf = (row) => row.purpose ?? t('legal.access.notRecorded');
const untilOf = (row) => (row.expires_at ? formatDate(row.expires_at, locale.value) : t('legal.access.noEnd'));
/** Whoever has a last day, the nearest first, and how far off it is. */
const leaving = computed(() => standing.value.filter(({ expires_at: on }) => on).map((row) => ({ key: String(row.id), name: nameOf(row.person), days: daysTo(row.expires_at.slice(0, 10), today()) })).sort((a, b) => a.days - b.days));
const write = (days) => (days === 0 ? t('legal.record.endsToday') : tn(days > 0 ? 'legal.frame.dueIn' : 'legal.frame.dueAgo', Math.abs(days)));
const ofKinds = computed(() => [...new Set(standing.value.map(({ kind }) => kind))].map((key) => ({ key, label: kindName(key), metric: counted(standing.value.filter(({ kind }) => kind === key).length) })));
/**
 * Of somebody let in for a purpose, until a day, or from a day that is still to come, a row says which. Most are let in with none of
 * these: they are names beside each other, each with its act, and what they share is said once over them.
 */
const isSaidOf = (row) => Boolean(row.purpose || row.expires_at || !row.stands);
const told = computed(() => standing.value.filter(isSaidOf));
const plain = computed(() => {
    const rows = standing.value.filter((row) => !isSaidOf(row));
    const oneKind = new Set(rows.map(({ kind }) => kind)).size === 1;

    return [
        { key: 'open', rows: rows.filter(({ person }) => person.opens_the_centre), says: null },
        { key: 'shut', rows: rows.filter(({ person }) => !person.opens_the_centre), says: t('legal.access.noPagesThese') },
    ].filter((group) => group.rows.length > 0).map((group) => ({ ...group, kind: oneKind && rows.length > 0 ? kindName(rows[0].kind) : null }));
});
const byName = useQuietColumns(() => [
    { key: 'person', label: t('legal.access.person'), primary: true, prose: true },
    { key: 'purpose', label: t('legal.access.purpose'), prose: true, of: purposeOf, usual: true },
    { key: 'until', label: t('legal.access.lastDay'), nowrap: true, of: untilOf, usual: true },
    { key: 'act', label: '', align: 'end', nowrap: true },
], () => told.value);
const overColumns = computed(() => [
    { key: 'person', label: t('legal.access.person'), primary: true, prose: true },
    { key: 'purpose', label: t('legal.access.purpose'), prose: true },
    { key: 'ended', label: t('legal.access.ended'), prose: true },
]);

const howItEnded = ({ at, by, ran_out: ranOut }) => (ranOut
    ? t('legal.access.ranOut', { at: formatDateTime(at, locale.value) })
    : t('legal.access.endedBy', { by: asWritten(by), at: formatDateTime(at, locale.value) }));

/* ── Everybody else ────────────────────────────────────────────────────────────────────── */

/** The owners, and whoever holds a company of this entity: nothing here changes those. */
const others = computed(() => [
    { id: 'owners', through: t('legal.access.owners'), people: access.value.owners },
    ...access.value.companies.map(({ company, people }) => ({ id: company.id, through: company.name, people })),
].map((row) => ({ ...row, names: row.people.length > 0 ? formatList(row.people.map((person) => asWritten(nameOf(person))), locale.value) : t('legal.access.nobody') })));

const otherColumns = computed(() => [
    { key: 'through', label: t('legal.access.through'), primary: true, prose: true },
    { key: 'names', label: t('legal.access.people'), prose: true },
]);

/* ── The two acts ──────────────────────────────────────────────────────────────────────── */

const { busy, refusals, run, forget } = useAct();
const giving = ref(false);
const ending = ref(null);
const asked = ref({});
const why = ref('');

const kinds = computed(() => (meta.value?.kinds ?? []).map(({ key }) => ({ value: key, label: kindName(key), body: t(`legal.access.kinds.${key}`) })));
const outside = computed(() => asked.value.kind === 'advisor');
const ready = computed(() => asked.value.sign_in_name?.trim() !== '' && Boolean(asked.value.kind) && asked.value.purpose?.trim().length >= 10 && (!outside.value || asked.value.until !== ''));

function askToGive() {
    forget();
    asked.value = { sign_in_name: '', kind: kinds.value.length === 1 ? kinds.value[0].value : null, purpose: '', until: '' };
    giving.value = true;
}

async function give() {
    let given = null;
    if (!await run(async () => { given = (await api.giveEntityAccess(id.value, { ...asked.value, until: asked.value.until || null })).data; })) return;

    giving.value = false;
    ui.toast(t(given.person.opens_the_centre ? 'legal.access.given' : 'legal.access.givenAndShut', { name: given.person.name }), given.person.opens_the_centre ? 'success' : 'warning');
    resource.load();
}

function askToEnd(grant) {
    forget();
    why.value = '';
    ending.value = grant;
}

/** Taking a grant back ends that grant. Whoever holds a company of the entity goes on reaching it. */
const whatIsLost = computed(() => {
    if (ending.value === null) return null;

    const { id: who, name } = ending.value.person;
    const through = others.value.filter(({ people }) => people.some((person) => person.id === who)).map((way) => asWritten(way.through));

    if (through.length > 0) return t('legal.access.takeBackStill', { name: asWritten(name), through: formatList(through, locale.value) });

    return t(access.value.companies_not_named > 0 ? 'legal.access.takeBackUnless' : 'legal.access.takeBackBody', { name: asWritten(name) });
});

async function end() {
    if (!await run(() => api.endEntityAccess(id.value, ending.value.id, { reason: why.value }))) return;

    ending.value = null;
    ui.toast(t('legal.access.taken'), 'success');
    resource.load();
}
</script>

<template>
  <LegalPage :title="title" :subtitle="t('legal.access.subtitle')" :within="{ label: called ?? t('legal.frame.entity') }">
    <template #actions>
      <UiButton v-if="kinds.length > 0" variant="primary" @click="askToGive">{{ t('legal.access.give') }}</UiButton>
    </template>

    <StateBlock v-if="resource.error.value?.status === 404" state="empty" :title="t('legal.access.notHere')" :body="t('legal.access.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="resource" :rows="6">
      <Gripping form="step" :rows="[130, 130]">
        <template #lead="{ grips }">
          <AnswerLead :label="t('legal.folder.readers')" :metric="counted(standing.length)" :grips="grips">
            <template #facts><CountList :items="ofKinds" /></template>
            <template v-if="leaving.length > 0" #default><DayLine :items="leaving" :label="t('legal.access.lastDay')" :today="t('legal.folder.today')" :write="write" :height="200" /></template>
          </AnswerLead>
        </template>
        <template #beside="{ grips }">
          <Tile :hue="leaving.length > 0 ? 'amber' : 'graphite'" :title="t('legal.folder.leaveNext')" :wide="12" :grips="grips">
            <template v-if="leaving.length > 0"><p class="who"><bdi>{{ leaving[0].name }}</bdi></p><p>{{ isolateFigures(write(leaving[0].days)) }}</p></template>
            <p v-else>{{ t('legal.folder.nobodyLeaves') }}</p>
          </Tile>
        </template>
        <Tile hue="orchid" :title="t('legal.folder.byRole')" :wide="12"><CountList :items="others.map(({ id: key, through, people }) => ({ key, label: through, metric: counted(people.length) }))" /></Tile>
      </Gripping>

      <Paper :title="t('legal.access.byName')" :framed="told.length > 0">
        <p v-if="standing.length === 0" class="note">{{ t('legal.access.nobodyByName') }}</p>
        <DataTable v-if="told.length > 0" :columns="byName.columns.value" :rows="told">
          <template #cell-person="{ row }">
            <span class="name"><bdi>{{ nameOf(row.person) }}</bdi></span>
            <span class="under">{{ kindName(row.kind) }}</span>
            <span v-if="!row.stands" class="under">{{ t('legal.access.notBegun') }}</span>
            <span v-else-if="!row.person.opens_the_centre" class="under">{{ t('legal.access.noPages') }}</span>
          </template>
          <template #cell-purpose="{ row }"><bdi :class="{ 'sr-only': byName.isUsual('purpose', row) }">{{ purposeOf(row) }}</bdi></template>
          <template #cell-until="{ row }"><bdi :class="{ 'sr-only': byName.isUsual('until', row) }">{{ untilOf(row) }}</bdi></template>
          <template #cell-act="{ row }"><UiButton size="sm" variant="secondary" @click="askToEnd(row)">{{ t('legal.access.takeBack') }}</UiButton></template>
        </DataTable>
        <ListNotes v-if="byName.same.value.length > 0" :notes="byName.same.value" />
        <section v-for="(group, at) in plain" :key="group.key" class="plain" :aria-labelledby="`plain-${group.key}`">
          <h3 :id="`plain-${group.key}`" class="plain__head">
            {{ at === 0 ? t('legal.access.plain') : group.says }}
            <span v-if="at === 0 && group.says" class="plain__kind">{{ group.says }}</span>
            <span v-if="group.kind" class="plain__kind">{{ group.kind }}</span>
          </h3>
          <ul class="plain__names">
            <li v-for="row in group.rows" :key="row.id">
              <span class="plain__name"><bdi>{{ nameOf(row.person) }}</bdi><span v-if="!group.kind" class="under">{{ kindName(row.kind) }}</span></span>
              <UiButton size="sm" variant="ghost" :aria-label="t('legal.access.takeBackFrom', { name: asWritten(row.person.name) })" @click="askToEnd(row)">{{ t('legal.access.takeBack') }}</UiButton>
            </li>
          </ul>
        </section>
      </Paper>

      <Paper :title="t('legal.access.others')" :subtitle="t('legal.access.othersBody')">
        <div class="framed">
          <DataTable :columns="otherColumns" :rows="others">
            <template #cell-through="{ row }"><bdi>{{ row.through }}</bdi></template>
            <template #cell-names="{ row }"><span class="cell">{{ row.names }}</span></template>
          </DataTable>
        </div>
        <p v-if="access.companies_not_named > 0" class="note">{{ tn('legal.access.notNamed', access.companies_not_named) }}</p>
      </Paper>

      <details v-if="over.length > 0" class="over">
        <summary>{{ tn('legal.access.endedCount', over.length) }}</summary>
        <div class="framed">
          <DataTable :columns="overColumns" :rows="over">
            <template #cell-person="{ row }">
              <span class="name"><bdi>{{ nameOf(row.person) }}</bdi></span>
              <span class="under">{{ kindName(row.kind) }}</span>
            </template>
            <template #cell-purpose="{ row }"><bdi>{{ row.purpose ?? t('legal.access.notRecorded') }}</bdi></template>
            <template #cell-ended="{ row }">
              <span class="cell">
                {{ isolateFigures(howItEnded(row.ended)) }}
                <span v-if="row.ended.reason" class="under"><bdi>{{ row.ended.reason }}</bdi></span>
              </span>
            </template>
          </DataTable>
        </div>
      </details>
    </ResourceState>

    <ActDialog
      :open="giving"
      :title="t('legal.access.give')"
      :body="t('legal.access.giveBody')"
      :action="t('legal.access.giveAct')"
      :disabled="!ready"
      :busy="busy"
      :refusals="refusals"
      @close="giving = false"
      @done="give"
    >
      <UiField :label="t('legal.access.signIn')" for-id="access-who" required :hint="t('legal.access.signInHint')">
        <UiInput id="access-who" v-model="asked.sign_in_name" autocomplete="off" autocapitalize="none" spellcheck="false" dir="ltr" />
      </UiField>
      <ChoiceList v-if="kinds.length > 1" v-model="asked.kind" :legend="t('legal.access.kind')" :options="kinds" />
      <p v-else-if="kinds.length === 1" class="note">{{ kinds[0].body }}</p>
      <UiField :label="t('legal.access.purpose')" for-id="access-purpose" required :hint="t('legal.access.purposeHint')">
        <UiTextArea id="access-purpose" v-model="asked.purpose" :rows="2" />
      </UiField>
      <UiField :label="t('legal.access.lastDay')" for-id="access-until" :required="outside" :hint="outside ? isolateFigures(t('legal.access.atMost', { on: formatDate(meta.latest_end_for_an_advisor, locale) })) : null">
        <UiInput id="access-until" v-model="asked.until" type="date" :max="outside ? meta.latest_end_for_an_advisor : null" />
      </UiField>
    </ActDialog>

    <ActDialog
      :open="ending !== null"
      :title="t('legal.access.takeBack')"
      :body="whatIsLost"
      :action="t('legal.access.takeBack')"
      danger
      :disabled="why.trim() === ''"
      :busy="busy"
      :refusals="refusals"
      @close="ending = null"
      @done="end"
    >
      <UiField :label="t('legal.access.why')" for-id="access-why" required><UiTextArea id="access-why" v-model="why" :rows="2" /></UiField>
    </ActDialog>
  </LegalPage>
</template>

<style scoped>
.name { font-weight: var(--weight-word); color: var(--text); }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.cell { display: inline-block; }
/* Under a table that runs from edge to edge the names keep the margin of the paper. */
.plain { margin-block-start: var(--space-5); padding-inline: var(--table-inset, 0px); }
.plain__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text-2); }
.plain__kind { font-weight: 400; color: var(--text-muted); }
/* Names beside each other as long as each keeps its act on its own line. */
.plain__names { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 23rem), 1fr)); gap: 0 var(--space-6); margin: 0; padding: 0; list-style: none; }
.plain__names li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 44px; }
.plain__names li > :deep(.btn) { flex: none; white-space: nowrap; }
.plain__name { min-width: 0; font-size: var(--type-2); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.who { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.over summary { width: fit-content; padding-block: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-muted); cursor: pointer; }
.over summary:hover { color: var(--text); }
.over .framed { margin-block-start: var(--space-2); }
@media (max-width: 640px) {
    .cell { text-align: end; }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; }
}
</style>
