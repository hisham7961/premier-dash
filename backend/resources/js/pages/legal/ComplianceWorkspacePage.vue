<script setup>
/*
 * The front page of a compliance workspace: what has already fallen due, what applies here, and what
 * the business is asked for, by who asks.
 *
 * `/legal/controls` and `/legal/technology` are the same page over two lists of modules, and the
 * server says which modules those are.
 */
import { computed } from 'vue';
import AppliesHere from '../../components/legal/compliance/AppliesHere.vue';
import DueTable from '../../components/legal/compliance/DueTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import RequirementGroups from '../../components/legal/compliance/RequirementGroups.vue';
import ResourceState from '../../components/ResourceState.vue';
import { isolateFigures } from '../../components/figureText.js';
import { compliance as api } from '../../api/endpoints.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { modulePlace, said, whyNothingAsked } from '../../lib/compliance.js';
import { formatNumber } from '../../lib/format.js';

const props = defineProps({ workspace: { type: String, required: true } });

const { t, tn, locale } = useI18n();
const { entity, entityId } = useLegalEntity();

const WITHIN = 90;

const modules = useEntityResource((entity, signal) => api.modules(entity, props.workspace, signal));
const due = useEntityResource((entity, signal) => api.due(entity, { within_days: WITHIN, workspace: props.workspace }, signal));
const requirements = useEntityResource((entity, signal) => api.requirements(entity, { workspace: props.workspace }, signal));

const all = computed(() => modules.data.value?.data.modules ?? []);
/** Something every entity uses and that keeps no entries of its own: a way to work, and not a duty. */
const isTool = (module) => module.serves_every_entity && module.record_kinds.length === 0;
const duties = computed(() => all.value.filter((module) => !isTool(module)));
const tools = computed(() => all.value.filter(isTool));
const names = computed(() => Object.fromEntries(all.value.map((module) => [module.key, said(module, locale.value)])));

const asked = computed(() => requirements.data.value?.data ?? []);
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
  <LegalPage :title="t(`legal.modules.${workspace}`)" :subtitle="t(`legal.compliance.about.${workspace}`)" entity>
    <ResourceState :resource="due" :rows="3">
      <LeadFigure :label="t('legal.compliance.due.passed')" :metric="passed" kind="count">
        <ul class="scope"><li v-for="line in scope" :key="line">{{ line }}</li></ul>
      </LeadFigure>
      <PageSection v-if="items.length > 0" :title="t('legal.compliance.due.title')" framed>
        <DueTable :items="items" :modules="all" :workspace="workspace" :entity="entityId" :most="5" />
      </PageSection>
    </ResourceState>

    <ResourceState :resource="modules" :rows="6">
      <PageSection :title="t('legal.compliance.duties')" framed>
        <AppliesHere :modules="duties" :workspace="workspace" :entity="entityId" :planned="entity.kind === 'planned'" />
      </PageSection>
    </ResourceState>

    <PageSection :title="t('legal.compliance.asked')" :subtitle="asked.length > 0 ? t('legal.compliance.askedApart') : null">
      <ResourceState :resource="requirements" :rows="3">
        <p v-if="asked.length === 0" class="none">{{ t(`legal.compliance.requirement.${whyNothingAsked(duties, entity)}`) }}</p>
        <RequirementGroups
          v-else
          :requirements="asked"
          :words="requirements.data.value.meta.words"
          :modules="names"
          :workspace="workspace"
          :entity="entityId"
          :open="false"
        />
      </ResourceState>
    </PageSection>

    <PageSection v-if="tools.length > 0" :title="t('legal.compliance.tools')">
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
.none { margin: 0; max-width: 46rem; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.tools { margin: 0; padding: 0; list-style: none; border-block: 1px solid var(--border); }
.tools li { display: grid; gap: 0 20px; padding: 12px 2px; }
.tools li + li { border-block-start: 1px solid var(--border); }
.tools__name { font-size: 14.5px; font-weight: 600; color: var(--text); text-decoration: none; }
a.tools__name:hover { text-decoration: underline; }
.tools__name--closed { color: var(--text-muted); }
.tools__about { font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
@media (min-width: 820px) { .tools li { grid-template-columns: 16rem minmax(0, 1fr); align-items: baseline; } }
</style>
