<script setup>
/*
 * One duty of the business. It answers: does this area reach the company, and what in it fails or comes soon. Whether it applies leads
 * as one word with the sentence that decided it, over the days of the area as one line; what is past stands beside it by name, or else
 * what comes next. Then what the rules ask it to hold against what is held, the registers on one sheet with the one that fails first,
 * and what is asked, by who asks.
 *
 * An area whose own matter is more than that (names that wait for a decision, the checks the business runs on itself, invoices that lack
 * a detail) and every way to work open with that matter (`OPENS`); whether the area applies then stands under it.
 *
 * Every module of both workspaces is this page. What it draws follows what the server says the
 * module has, so a module declared on the server needs nothing here.
 *
 * The country and the activity the center is narrowed to narrow its registers, what is asked and
 * what falls due. Whether the duty applies is worked out for the company as a whole.
 */
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import CasesPanel from '../../components/legal/compliance/panels/CasesPanel.vue';
import ChangesPanel from '../../components/legal/compliance/panels/ChangesPanel.vue';
import ControlsPanel from '../../components/legal/compliance/panels/ControlsPanel.vue';
import CostPanel from '../../components/legal/compliance/panels/CostPanel.vue';
import DeclaredForm from '../../components/legal/compliance/DeclaredForm.vue';
import DayLine from '../../components/DayLine.vue';
import DueRows from '../../components/legal/compliance/DueRows.vue';
import EvidencePanel from '../../components/legal/compliance/panels/EvidencePanel.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import Gripping from '../../components/layout/Gripping.vue';
import HeldPanel from '../../components/legal/compliance/panels/HeldPanel.vue';
import InvoicePanel from '../../components/legal/compliance/panels/InvoicePanel.vue';
import KnowledgePanel from '../../components/legal/compliance/panels/KnowledgePanel.vue';
import LeftOut from '../../components/legal/LeftOut.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MarketsPanel from '../../components/legal/compliance/panels/MarketsPanel.vue';
import ModuleApplies from '../../components/legal/compliance/ModuleApplies.vue';
import PartiesPanel from '../../components/legal/compliance/panels/PartiesPanel.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RegimePanel from '../../components/legal/compliance/panels/RegimePanel.vue';
import RegisterSection from '../../components/legal/compliance/RegisterSection.vue';
import RegistersOfEvery from '../../components/legal/compliance/RegistersOfEvery.vue';
import RegistrationsPanel from '../../components/legal/compliance/panels/RegistrationsPanel.vue';
import ReportsPanel from '../../components/legal/compliance/panels/ReportsPanel.vue';
import RequirementGroups from '../../components/legal/compliance/RequirementGroups.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import ScreeningPanel from '../../components/legal/compliance/panels/ScreeningPanel.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import WorkflowsPanel from '../../components/legal/compliance/panels/WorkflowsPanel.vue';
import { compliance as api } from '../../api/endpoints.js';
import { useComplianceActions } from '../../composables/useComplianceActions.js';
import { useEntityResource, useLegalEntity, useLegalView, useRecordId } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { isolateFigures } from '../../components/figureText.js';
import { useI18n } from '../../i18n/index.js';
import { choicesFrom, isTool, placeOfDue, said, whyNothingAsked } from '../../lib/compliance.js';
import { formatNumber } from '../../lib/format.js';
import { entryFields, entryPayload, requirementFields } from '../../lib/complianceForms.js';
import { EVERY } from '../../lib/everyCompany.js';

const props = defineProps({ workspace: { type: String, required: true } });

/** What each part of a module's page is called by the server. One nobody knows yet is not drawn. */
const PANELS = {
    regime: RegimePanel, registrations: RegistrationsPanel, parties: PartiesPanel, required_and_held: HeldPanel, markets: MarketsPanel,
    screening: ScreeningPanel, controls: ControlsPanel, invoice_readiness: InvoicePanel, cases: CasesPanel,
    changes: ChangesPanel, workflows: WorkflowsPanel, knowledge: KnowledgePanel, reports: ReportsPanel,
    cost: CostPanel, evidence: EvidencePanel,
};

/** Parts that open the page with a matter of their own. What stands on the leading piece, and what is shown for the duty, by its order. */
const OPENS = new Set(['screening', 'controls', 'invoice_readiness', 'cases', 'workflows', 'knowledge', 'reports', 'cost', 'evidence']);
const SHOWN = ['changes', 'required_and_held', 'registrations', 'parties', 'markets'];

const { t, tn, locale } = useI18n();
const router = useRouter();
const { entity, entityId } = useLegalEntity();
const planned = computed(() => entity.value?.kind === 'planned');
const key = useRecordId('module');

/** Counts up with every write, so each part of the page asks its own question again. */
const version = ref(0);
const actions = useComplianceActions(() => { version.value += 1; });
const { form, mayWrite } = actions;

/* What is asked, of one company or of every one the reader may open. No longer asked is kept with the one. */
const asked = useLegalList(
    (whose, params, signal) => api.requirements(whose, { module: key.value, include_retired: whose === EVERY ? null : 1, ...params }, signal),
    ['status'], ['place', 'activity', 'form'], { several: true, also: () => key.value },
);
const { resource: requirements, every } = asked;
const { view, viewed } = useLegalView(['place', 'activity', 'form'], () => every.value);
const words = computed(() => asked.meta.value?.words);

const answer = useEntityResource((entity, signal) => api.module(entity, key.value, signal), () => key.value, { alone: true });
const due = useEntityResource(
    (entity, signal) => api.due(entity, { module: key.value, within_days: 90, ...view.value }, signal),
    () => `${key.value} ${JSON.stringify(view.value)}`, { alone: true },
);
/** What the module is and how much each company has on its registers. One company's page is told both by `answer`. */
const across = useEntityResource(
    async (whose, signal) => (whose === EVERY ? api.records(EVERY, { module: key.value, per_page: 1, ...view.value }, signal) : null),
    () => `${key.value} ${JSON.stringify(view.value)}`, { several: true },
);
const module = computed(() => (every.value ? across.data.value?.meta.module : answer.data.value?.data) ?? null);
const tool = computed(() => isTool(module.value));

/* The days of this area: all of them on the line, the ones that are past by name beside it, or else the next to come. */
const dates = computed(() => (due.state.value === 'ready' ? due.data.value.data : []));
const late = computed(() => dates.value.filter((item) => item.days_left < 0));
const ahead = computed(() => dates.value.filter((item) => item.days_left >= 0));
const beads = computed(() => dates.value.map((item) => ({ key: item.key, name: said(item, locale.value, 'title'), days: item.days_left })));
function far(days) {
    if (days === 0) return t('legal.compliance.due.today');
    const n = formatNumber(Math.abs(days), { locale: locale.value });

    return isolateFigures(tn(days < 0 ? 'legal.compliance.due.daysAgo' : 'legal.compliance.due.inDays', Math.abs(days), { n }));
}
const openDue = (key) => { const item = dates.value.find((one) => one.key === key); if (item) router.push(placeOfDue(item, props.workspace, entityId.value)); };

watch(version, () => { answer.load(); due.load(); requirements.load(); });

const status = computed(() => asked.filters.value.status);

/** The register with the most to put right stands first. */
const pressing = (kind) => kind.expired * 100 + kind.not_counted * 10 + kind.expiring;
const used = computed(() => module.value.registers.filter((kind) => kind.live + kind.ended > 0).sort((a, b) => pressing(b) - pressing(a)));
/** An answer that a part of the page above already asks for is not also offered as an empty register. */
const unused = computed(() => module.value.registers.filter((kind) => kind.live + kind.ended === 0
    && !(kind.key === 'regime_determination' && module.value.panels.includes('regime'))));

/** The parts of this module's page, each given what it asks for and nothing else. */
const panels = computed(() => module.value.panels.filter((name) => name in PANELS).map((name) => {
    const panel = PANELS[name];
    const facts = {
        module: module.value, states: answer.data.value.meta.held_states, statuses: answer.data.value.meta.requirement_statuses, entity: entityId.value,
        workspace: props.workspace, actions, version: version.value, late: late.value, ahead: ahead.value,
    };

    return {
        name,
        panel,
        given: {
            ...Object.fromEntries(Object.entries(facts).filter(([key]) => key in panel.props)),
            ...(panel.emits?.includes('add') ? { onAdd: add } : {}),
        },
    };
}));

const opening = computed(() => panels.value.find(({ name }) => OPENS.has(name)) ?? (tool.value ? panels.value.find(({ name }) => name === 'changes') : null) ?? null);
/** The days of an area whose opening matter does not draw them. A case has its own days in the list of cases. */
const apart = computed(() => {
    if (!opening.value || 'late' in opening.value.panel.props) return [];
    const ofOthers = ({ subject }) => opening.value.name !== 'cases' || subject !== 'legal_case';

    return [
        { key: 'late', hue: 'coral', title: t('legal.compliance.due.passed'), rows: late.value.filter(ofOthers) },
        { key: 'next', hue: 'amber', title: t('legal.compliance.due.next'), rows: ahead.value.filter(ofOthers) },
    ].filter(({ rows }) => rows.length > 0);
});
const regime = computed(() => panels.value.find(({ name }) => name === 'regime') ?? null);
/** A company with no registration of this kind is told so in one line under the answer, and not in a piece of its own. */
const nothingOnFile = computed(() => module.value.panels.includes('registrations') && module.value.on_file.registrations.length === 0);
const alsoSaid = computed(() => [
    viewed.value && t('legal.compliance.wholeCompany'),
    nothingOnFile.value && t('legal.compliance.registration.none'),
].filter(Boolean));
const showing = computed(() => SHOWN.map((name) => panels.value.find((one) => one.name === name && one !== opening.value)).filter((one) => one && !(one.name === 'registrations' && nothingOnFile.value)));
/** Where the days fill one block only, what the duty is shown by stands under it. */
const under = computed(() => (opening.value || dates.value.length === 0 || (late.value.length > 0 && ahead.value.length > 0) ? null : showing.value.find(({ name }) => ['required_and_held', 'registrations'].includes(name)) ?? null));
const shown = computed(() => showing.value.filter((one) => one !== under.value));
const rowsOf = computed(() => [late.value.length || ahead.value.length, under.value ? 4 : ahead.value.length].map((n) => 96 + Math.min(n, 5) * 44));

function add(kind) {
    actions.ask({
        title: said(kind, locale.value),
        note: said(kind, locale.value, 'about'),
        fields: entryFields(kind, t, { under: module.value.registers.find((one) => one.key === kind.parent) ?? null }),
        save: (values) => api.addRecord(entityId.value, { kind: kind.key, ...entryPayload(values) }),
    });
}
const addRequirement = () => actions.ask({
    title: t('legal.compliance.requirement.add'),
    note: t('legal.compliance.requirement.addNote'),
    fields: requirementFields(t, words.value),
    save: (values) => api.addRequirement(entityId.value, { module_key: key.value, ...values }),
});
const askTheRules = () => actions.act('rules', () => api.askTheRules(entityId.value), ({ data }) => (
    data.added + data.changed + data.retired === 0 ? t('legal.compliance.requirement.nothingNew') : t('legal.compliance.requirement.asked', data)
));
</script>

<template>
  <LegalPage
    :title="module ? said(module, locale) : t(`legal.modules.${workspace}`)"
    :purpose="module ? said(module, locale, 'about') : null"
    entity
    several
    :follows="['place', 'activity', 'form']"
    :period="module?.panels?.includes('invoice_readiness') ?? false"
  >
    <ResourceState v-if="every" :resource="across" :rows="6">
      <RegistersOfEvery :answer="across.data.value" :asked="asked" :workspace="workspace" />
    </ResourceState>
    <RecordState v-else :resource="answer" :title="t('legal.compliance.noArea')" :body="t('legal.compliance.noAreaBody')">
      <component :is="opening.panel" v-if="opening" v-bind="opening.given">
        <ModuleApplies v-if="!tool" beside :module="module" :planned="planned" />
        <ListNotes :notes="alsoSaid" />
        <TileGrid v-if="apart.length > 0">
          <Tile v-for="one in apart" :key="one.key" :hue="one.hue" :title="one.title" :wide="apart.length > 1 ? 6 : 12"><DueRows :items="one.rows" :workspace="workspace" :entity="entityId" /></Tile>
        </TileGrid>
      </component>
      <Gripping v-else-if="!tool" form="step" :wide="7" :rows="rowsOf" :stacked="Boolean(regime)">
        <template #lead="{ grips }">
          <Tile rank="lead" class="first" :title="t('legal.compliance.appliesHere')" :wide="12" :grips="grips">
            <ModuleApplies :module="module" :planned="planned" />
            <DayLine v-if="beads.length > 1 || (under && beads.length > 0)" class="first__line" :items="beads" :label="t('legal.compliance.due.title')" :today="t('legal.compliance.due.today')" :write="far" :height="regime ? 300 : 220" @choose="openDue" />
            <ListNotes :notes="alsoSaid" />
          </Tile>
        </template>
        <template v-if="dates.length > 0 || regime" #beside="{ grips }">
          <component :is="regime.panel" v-if="dates.length === 0" v-bind="regime.given" :grips="grips" />
          <Tile v-else-if="late.length > 0" hue="coral" :title="t('legal.compliance.due.passed')" :grips="grips">
            <DueRows :items="late" :workspace="workspace" :entity="entityId" />
          </Tile>
          <Tile v-else hue="amber" :title="t('legal.compliance.due.next')" :grips="grips">
            <DueRows :items="ahead" :workspace="workspace" :entity="entityId" />
          </Tile>
        </template>
        <template v-if="under || (late.length > 0 && ahead.length > 0) || (regime && dates.length > 0)" #default>
          <component :is="under.panel" v-if="under" v-bind="under.given" />
          <Tile v-else-if="late.length > 0 && ahead.length > 0" hue="amber" :title="t('legal.compliance.due.next')"><DueRows :items="ahead" :workspace="workspace" :entity="entityId" /></Tile>
          <component :is="regime.panel" v-if="regime && dates.length > 0" v-bind="regime.given" />
        </template>
      </Gripping>
      <LeftOut :meta="due.data.value?.meta" />

      <TileGrid v-if="shown.length > 0"><component :is="panel" v-for="{ name, panel, given } in shown" :key="name" v-bind="given" /></TileGrid>

      <Sheet v-if="used.length + unused.length > 0" :title="t('legal.compliance.registers')">
        <RegisterSection v-for="kind in used" :key="`${entityId}:${kind.key}`" :kind="kind" :held="kind.live + kind.ended" :workspace="workspace" :may-write="mayWrite" :version="version" @add="add" />
        <SheetPart v-if="unused.length > 0" :title="used.length > 0 ? t('legal.compliance.otherRegisters') : null">
          <ul class="unused">
            <li v-for="kind in unused" :key="kind.key">
              <span class="unused__name">{{ said(kind, locale, 'plural') }}</span>
              <span class="unused__about">{{ said(kind, locale, 'about') }}</span>
              <UiButton v-if="mayWrite" size="sm" @click="add(kind)">{{ t('legal.compliance.addTo') }}</UiButton>
              <span v-else class="unused__about">{{ t('legal.compliance.noEntries') }}</span>
            </li>
          </ul>
        </SheetPart>
      </Sheet>

      <Sheet v-if="!tool">
        <SheetPart :title="t('legal.compliance.asked')" :note="asked.rows.value.length > 0 ? t('legal.compliance.askedApart') : null">
          <template v-if="mayWrite && words" #acts>
            <UiButton v-if="!planned" size="sm" :loading="actions.busy.value === 'rules'" @click="askTheRules">{{ t('legal.compliance.requirement.askTheRules') }}</UiButton>
            <UiButton size="sm" @click="addRequirement">{{ t('legal.compliance.requirement.add') }}</UiButton>
          </template>
          <UiField v-if="words && (asked.meta.value.total > 6 || status)" :label="t('legal.compliance.report.status')" for-id="requirement-status" class="only">
            <UiSelect id="requirement-status" :model-value="status" :options="choicesFrom(words.statuses, locale)" :placeholder="t('legal.compliance.report.every')" @update:model-value="asked.set({ status: $event })" />
          </UiField>
          <ResourceState :resource="requirements" :rows="3">
            <RequirementGroups v-if="asked.rows.value.length > 0 && words" :requirements="asked.rows.value" :words="words" :totals="asked.meta.value.by_source" :workspace="workspace" :entity="entityId" />
            <StateBlock v-else-if="status" state="empty" :title="t('legal.compliance.requirement.noneOfStatus')" />
            <p v-else class="none">{{ t(viewed ? 'legal.view.nothing' : `legal.compliance.requirement.${whyNothingAsked([module], entity)}`) }}</p>
            <LeftOut :meta="asked.meta.value" />
          </ResourceState>
        </SheetPart>
      </Sheet>

      <ExplainNotes v-if="!tool" :notes="[answer.data.value.meta.absence_note]" :title="t('legal.compliance.howToRead')" />
    </RecordState>

    <DeclaredForm v-bind="form" :entity="entityId" @close="actions.close" @saved="actions.saved" />
  </LegalPage>
</template>

<style scoped>
.unused { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
.unused li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: start; gap: var(--space-1) var(--space-4); }
.unused__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); }
.unused__about { grid-row: 2; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.unused li :deep(button) { grid-row: 1 / 3; grid-column: 2; }
.none { margin: 0; max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.first :deep(.tile__body) { display: flex; flex-direction: column; gap: var(--space-5); }
.first__line { margin-block-start: auto; }
.only { max-width: 16rem; margin-block-end: var(--space-3); }
</style>
