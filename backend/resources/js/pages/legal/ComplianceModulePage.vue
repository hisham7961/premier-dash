<script setup>
/*
 * One duty of the business: whether it applies here, what has to be shown for it, the registers
 * that show it, and what is asked, by who asks.
 *
 * Every module of both workspaces is this page. What it draws follows what the server says the
 * module has, so a module declared on the server needs nothing here.
 */
import { computed, ref, watch } from 'vue';
import CasesPanel from '../../components/legal/compliance/panels/CasesPanel.vue';
import ChangesPanel from '../../components/legal/compliance/panels/ChangesPanel.vue';
import ControlsPanel from '../../components/legal/compliance/panels/ControlsPanel.vue';
import CostPanel from '../../components/legal/compliance/panels/CostPanel.vue';
import DeclaredForm from '../../components/legal/compliance/DeclaredForm.vue';
import DueTable from '../../components/legal/compliance/DueTable.vue';
import EvidencePanel from '../../components/legal/compliance/panels/EvidencePanel.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import HeldPanel from '../../components/legal/compliance/panels/HeldPanel.vue';
import InvoicePanel from '../../components/legal/compliance/panels/InvoicePanel.vue';
import KnowledgePanel from '../../components/legal/compliance/panels/KnowledgePanel.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MarketsPanel from '../../components/legal/compliance/panels/MarketsPanel.vue';
import ModuleApplies from '../../components/legal/compliance/ModuleApplies.vue';
import PageSection from '../../components/PageSection.vue';
import PartiesPanel from '../../components/legal/compliance/panels/PartiesPanel.vue';
import RegimePanel from '../../components/legal/compliance/panels/RegimePanel.vue';
import RegisterSection from '../../components/legal/compliance/RegisterSection.vue';
import RegistrationsPanel from '../../components/legal/compliance/panels/RegistrationsPanel.vue';
import ReportsPanel from '../../components/legal/compliance/panels/ReportsPanel.vue';
import RequirementGroups from '../../components/legal/compliance/RequirementGroups.vue';
import ResourceState from '../../components/ResourceState.vue';
import ScreeningPanel from '../../components/legal/compliance/panels/ScreeningPanel.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import WorkflowsPanel from '../../components/legal/compliance/panels/WorkflowsPanel.vue';
import { compliance as api } from '../../api/endpoints.js';
import { useComplianceActions } from '../../composables/useComplianceActions.js';
import { useEntityResource, useLegalEntity, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { choicesFrom, isTool, said, whyNothingAsked } from '../../lib/compliance.js';
import { entryFields, entryPayload, requirementFields } from '../../lib/complianceForms.js';

const props = defineProps({ workspace: { type: String, required: true } });

/** What each part of a module's page is called by the server. One nobody knows yet is not drawn. */
const PANELS = {
    regime: RegimePanel, registrations: RegistrationsPanel, parties: PartiesPanel, required_and_held: HeldPanel, markets: MarketsPanel,
    screening: ScreeningPanel, controls: ControlsPanel, invoice_readiness: InvoicePanel, cases: CasesPanel,
    changes: ChangesPanel, workflows: WorkflowsPanel, knowledge: KnowledgePanel, reports: ReportsPanel,
    cost: CostPanel, evidence: EvidencePanel,
};

const { t, locale } = useI18n();
const { entity, entityId } = useLegalEntity();
const planned = computed(() => entity.value?.kind === 'planned');
const key = useRecordId('module');

/** Counts up with every write, so each part of the page asks its own question again. */
const version = ref(0);
const actions = useComplianceActions(() => { version.value += 1; });
const { form, mayWrite } = actions;

const answer = useEntityResource((entity, signal) => api.module(entity, key.value, signal), () => key.value);
const module = computed(() => answer.data.value?.data ?? null);
const tool = computed(() => isTool(module.value));

const due = useEntityResource((entity, signal) => api.due(entity, { module: key.value, within_days: 90 }, signal), () => key.value);
const requirements = useEntityResource((entity, signal) => api.requirements(entity, { module: key.value, include_retired: 1 }, signal), () => key.value);
const asked = computed(() => requirements.data.value?.data ?? []);
const words = computed(() => requirements.data.value?.meta.words);

watch(version, () => { answer.load(); due.load(); requirements.load(); });

const status = ref('');
watch(key, () => { status.value = ''; });
const listed = computed(() => (status.value === '' ? asked.value : asked.value.filter((row) => row.status === status.value)));

const used = computed(() => module.value.registers.filter((kind) => kind.live + kind.ended > 0));
/** An answer that a part of the page above already asks for is not also offered as an empty register. */
const unused = computed(() => module.value.registers.filter((kind) => kind.live + kind.ended === 0
    && !(kind.key === 'regime_determination' && module.value.panels.includes('regime'))));

/** The parts of this module's page, each given what it asks for and nothing else. */
const panels = computed(() => module.value.panels.filter((name) => name in PANELS).map((name) => {
    const panel = PANELS[name];
    const facts = {
        module: module.value, states: answer.data.value.meta.held_states, statuses: answer.data.value.meta.requirement_statuses, entity: entityId.value,
        workspace: props.workspace, actions, version: version.value,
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
    :subtitle="module ? said(module, locale, 'about') : null"
    entity
    :period="module?.panels.includes('invoice_readiness') ?? false"
  >
    <template #actions>
      <router-link :to="{ name: `legal.${workspace}`, query: entityId ? { entity: entityId } : {} }" class="back">{{ t(`legal.modules.${workspace}`) }}</router-link>
    </template>

    <ResourceState :resource="answer" :rows="6">
      <ModuleApplies v-if="!tool" :module="module" :planned="planned" />

      <PageSection v-if="due.state.value === 'ready' && due.data.value.data.length > 0" :title="t('legal.compliance.due.title')" framed>
        <DueTable :items="due.data.value.data" :modules="[module]" :workspace="workspace" :entity="entityId" :most="5" />
      </PageSection>

      <component :is="panel" v-for="{ name, panel, given } in panels" :key="name" v-bind="given" />

      <RegisterSection v-for="kind in used" :key="`${entityId}:${kind.key}`" :kind="kind" :entity="entityId" :workspace="workspace" :may-write="mayWrite" :version="version" @add="add" />

      <PageSection v-if="unused.length > 0" :title="t(used.length > 0 ? 'legal.compliance.otherRegisters' : 'legal.compliance.registers')">
        <ul class="unused">
          <li v-for="kind in unused" :key="kind.key">
            <span class="unused__name">{{ said(kind, locale, 'plural') }}</span>
            <span class="unused__about">{{ said(kind, locale, 'about') }}</span>
            <UiButton v-if="mayWrite" size="sm" @click="add(kind)">{{ t('legal.compliance.addTo') }}</UiButton>
            <span v-else class="unused__about">{{ t('legal.compliance.noEntries') }}</span>
          </li>
        </ul>
      </PageSection>

      <PageSection v-if="!tool" :title="t('legal.compliance.asked')" :subtitle="asked.length > 0 ? t('legal.compliance.askedApart') : null">
        <template v-if="mayWrite && words" #actions>
          <UiButton v-if="!planned" size="sm" :loading="actions.busy.value === 'rules'" @click="askTheRules">{{ t('legal.compliance.requirement.askTheRules') }}</UiButton>
          <UiButton size="sm" @click="addRequirement">{{ t('legal.compliance.requirement.add') }}</UiButton>
        </template>
        <ResourceState :resource="requirements" :rows="3">
          <p v-if="asked.length === 0" class="none">{{ t(`legal.compliance.requirement.${whyNothingAsked([module], entity)}`) }}</p>
          <template v-else>
            <UiField v-if="asked.length > 6" :label="t('legal.compliance.report.status')" for-id="requirement-status" class="only">
              <UiSelect id="requirement-status" v-model="status" :options="choicesFrom(words.statuses, locale)" :placeholder="t('legal.compliance.report.every')" />
            </UiField>
            <StateBlock v-if="listed.length === 0" state="empty" :title="t('legal.compliance.requirement.noneOfStatus')" />
            <RequirementGroups v-else :requirements="listed" :words="words" :totals="module.requirements.by_source" :workspace="workspace" :entity="entityId" />
          </template>
        </ResourceState>
      </PageSection>

      <ExplainNotes v-if="!tool" :notes="[answer.data.value.meta.absence_note]" :title="t('legal.compliance.howToRead')" />
    </ResourceState>

    <DeclaredForm v-bind="form" :entity="entityId" @close="actions.close" @saved="actions.saved" />
  </LegalPage>
</template>

<style scoped>
.back { font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
.unused { margin: 0; padding: 0; list-style: none; border-block: 1px solid var(--border); }
.unused li { display: grid; gap: 4px 20px; padding: 12px 2px; }
.unused li + li { border-block-start: 1px solid var(--border); }
.unused__name { font-size: 14.5px; font-weight: 600; color: var(--text); }
.unused__about { font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.unused li :deep(button) { justify-self: start; }
.none { margin: 0; max-width: 46rem; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.only { max-width: 16rem; margin-block-end: 12px; }
@media (min-width: 820px) { .unused li { grid-template-columns: 16rem minmax(0, 1fr) auto; align-items: baseline; } }
</style>
