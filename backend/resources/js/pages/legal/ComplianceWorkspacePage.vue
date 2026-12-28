<script setup>
/*
 * The front page of a compliance workspace: what has already fallen due, what applies here, and what
 * the business is asked for, by who asks.
 *
 * `/legal/controls` and `/legal/technology` are the same page over two lists of modules, and the
 * server says which modules those are.
 *
 * Over every company the reader may open it is what is asked of each of them. What falls due and
 * which duties apply are worked out for one company at a time.
 */
import { computed } from 'vue';
import AppliesHere from '../../components/legal/compliance/AppliesHere.vue';
import DueTable from '../../components/legal/compliance/DueTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LeftOut from '../../components/legal/LeftOut.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import PageSection from '../../components/PageSection.vue';
import RequirementGroups from '../../components/legal/compliance/RequirementGroups.vue';
import RequirementsOfEvery from '../../components/legal/compliance/RequirementsOfEvery.vue';
import ResourceState from '../../components/ResourceState.vue';
import { isolateFigures } from '../../components/figureText.js';
import { compliance as api } from '../../api/endpoints.js';
import { useEntityResource, useLegalEntity, useLegalView } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';
import { isTool, modulePlace, said, whyNothingAsked } from '../../lib/compliance.js';
import { EVERY } from '../../lib/everyCompany.js';
import { formatNumber } from '../../lib/format.js';

const props = defineProps({ workspace: { type: String, required: true } });

const { t, tn, locale } = useI18n();
const { entity, entityId } = useLegalEntity();

const WITHIN = 90;

const list = useLegalList(
    (whose, params, signal) => api.requirements(whose, { workspace: props.workspace, ...params }, signal),
    ['status'], ['place', 'activity', 'form'], { several: true },
);
const { resource: requirements, every } = list;
const { view, viewed } = useLegalView(['place', 'activity', 'form'], () => every.value);

/* Asked for no company, the modules are only named: whether one applies is a question about one company. */
const modules = useEntityResource((whose, signal) => api.modules(whose === EVERY ? null : whose, props.workspace, signal), () => null, { several: true });
const due = useEntityResource(
    (entity, signal) => api.due(entity, { within_days: WITHIN, workspace: props.workspace, ...view.value }, signal),
    () => JSON.stringify(view.value), { alone: true },
);

const all = computed(() => modules.data.value?.data.modules ?? []);
const duties = computed(() => all.value.filter((module) => !isTool(module)));
const tools = computed(() => all.value.filter(isTool));
const names = computed(() => Object.fromEntries(all.value.map((module) => [module.key, said(module, locale.value)])));

const asked = list.rows;
const items = computed(() => due.data.value?.data ?? []);
const facts = computed(() => due.data.value?.meta ?? {});
const passed = computed(() => ({ state: 'ok', value: String(facts.value.overdue ?? 0) }));

const said90 = (key, n) => isolateFigures(tn(`legal.compliance.due.${key}`, n, { n: formatNumber(n, { locale: locale.value }), days: formatNumber(WITHIN, { locale: locale.value }) }));
const scope = computed(() => [
    said90('coming', (facts.value.count ?? 0) - (facts.value.overdue ?? 0)),
    facts.value.not_confirmed > 0 && said90('notConfirmed', facts.value.not_confirmed),
    facts.value.withheld > 0 && said90('withheld', facts.value.withheld),
].filter(Boolean));

const notes = computed(() => {
    const meta = modules.data.value?.meta ?? {};

    return [said(meta, locale.value, 'applicability_note'), said(meta, locale.value, 'absence_note')];
});
</script>

<template>
  <LegalPage :title="t(`legal.modules.${workspace}`)" :subtitle="t(`legal.compliance.about.${workspace}`)" entity several :follows="['place', 'activity', 'form']">
    <ResourceState v-if="!every" :resource="due" :rows="3">
      <LeadFigure :label="t('legal.compliance.due.passed')" :metric="passed" kind="count">
        <ul class="scope"><li v-for="line in scope" :key="line">{{ line }}</li></ul>
      </LeadFigure>
      <PageSection v-if="items.length > 0" :title="t('legal.compliance.due.title')" framed>
        <DueTable :items="items" :modules="all" :workspace="workspace" :entity="entityId" :most="5" />
      </PageSection>
      <LeftOut :meta="facts" />
    </ResourceState>

    <ResourceState v-if="!every" :resource="modules" :rows="6">
      <PageSection :title="t('legal.compliance.duties')" framed>
        <AppliesHere :modules="duties" :workspace="workspace" :entity="entityId" :planned="entity.kind === 'planned'" />
      </PageSection>
      <ListNotes :notes="viewed ? [t('legal.compliance.wholeCompany')] : []" />
    </ResourceState>

    <RequirementsOfEvery v-if="every" :asked="list" :modules="names" :workspace="workspace" />
    <PageSection v-else :title="t('legal.compliance.asked')" :subtitle="asked.length > 0 ? t('legal.compliance.askedApart') : null">
      <ResourceState :resource="requirements" :rows="3">
        <p v-if="asked.length === 0" class="none">{{ t(viewed ? 'legal.view.nothing' : `legal.compliance.requirement.${whyNothingAsked(duties, entity)}`) }}</p>
        <RequirementGroups
          v-else
          :requirements="asked"
          :words="requirements.data.value.meta.words"
          :modules="names"
          :workspace="workspace"
          :entity="entityId"
          :open="false"
        />
        <LeftOut :meta="list.meta.value" />
      </ResourceState>
    </PageSection>

    <PageSection v-if="every && duties.length > 0" :title="t('legal.compliance.registers')">
      <ul class="tools">
        <li v-for="module in duties" :key="module.key">
          <router-link v-if="module.permitted" :to="modulePlace(workspace, module.key, EVERY)" class="tools__name">{{ said(module, locale) }}</router-link>
          <span v-else class="tools__name tools__name--closed">{{ said(module, locale) }}</span>
          <span class="tools__about">{{ module.permitted ? said(module, locale, 'about') : t('legal.compliance.closed') }}</span>
        </li>
      </ul>
    </PageSection>
    <ListNotes v-if="every" :notes="[t('legal.compliance.oneByOne')]" />

    <PageSection v-if="!every && tools.length > 0" :title="t('legal.compliance.tools')">
      <ul class="tools">
        <li v-for="tool in tools" :key="tool.key">
          <router-link v-if="tool.permitted" :to="modulePlace(workspace, tool.key, entityId)" class="tools__name">{{ said(tool, locale) }}</router-link>
          <span v-else class="tools__name tools__name--closed">{{ said(tool, locale) }}</span>
          <span class="tools__about">{{ tool.permitted ? said(tool, locale, 'about') : t('legal.compliance.closed') }}</span>
        </li>
      </ul>
    </PageSection>

    <ExplainNotes :notes="notes" :title="t('legal.compliance.howToRead')" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0; padding: 0; list-style: none; }
.none { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.tools { margin: 0; padding: 0; list-style: none; border-block: 1px solid var(--border); }
.tools li { display: grid; gap: 0 var(--space-4); padding: var(--space-3) var(--space-1); }
.tools li + li { border-block-start: 1px solid var(--border); }
.tools__name { font-size: var(--type-2); font-weight: 500; color: var(--text); text-decoration: none; }
a.tools__name:hover { text-decoration: underline; }
.tools__name--closed { color: var(--text-muted); }
.tools__about { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 820px) { .tools li { grid-template-columns: 16rem minmax(0, 1fr); align-items: baseline; } }
</style>
