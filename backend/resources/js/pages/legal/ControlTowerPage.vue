<script setup>
/*
 * How the group stands with the law today: the share of duties shown to be met over the duties themselves, a column each; on the
 * signal what is confirmed wrong; what is past its day and what comes, a block each; and beneath them the reader's own work, what each
 * company owes and what the rules reach.
 *
 * Every figure is read from the engine that owns it and is as at now, so the question is only which
 * companies and which place. A figure nobody can give is named at the foot with its reason: left
 * out, it would be read as nought.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import AmountRows from '../../components/legal/tower/AmountRows.vue';
import CompaniesOwing from '../../components/legal/tower/CompaniesOwing.vue';
import ConfirmedFindings from '../../components/legal/duty/ConfirmedFindings.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NeedsYou from '../../components/legal/tower/NeedsYou.vue';
import PageSection from '../../components/PageSection.vue';
import PlacesInScope from '../../components/legal/tower/PlacesInScope.vue';
import ResourceState from '../../components/ResourceState.vue';
import ScoreLead from '../../components/legal/tower/ScoreLead.vue';
import ShareRow from '../../components/legal/tower/ShareRow.vue';
import PageComing from '../../components/layout/PageComing.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import Waits from '../../components/legal/tower/Waits.vue';
import UiButton from '../../components/UiButton.vue';
import StateBlock from '../../components/StateBlock.vue';
import WorkRows from '../../components/legal/tower/WorkRows.vue';
import { legal as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { amountsShown, figuresMissing, owesNothing, sharesShown } from '../../lib/controlTower.js';
import { hasFigure } from '../../lib/entitiesCompared.js';
import { formatDateTime, formatList } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';

const { t, locale } = useI18n();
const { view, viewed } = useLegalView(['place']);
const tower = useCompanyResource((signal) => api.controlTower(view.value, signal), () => JSON.stringify(view.value));

const answer = computed(() => tower.data.value?.data ?? {});
const meta = computed(() => tower.data.value?.meta ?? {});
const figures = computed(() => answer.value.figures ?? {});
const companies = computed(() => answer.value.companies ?? []);

const nobody = computed(() => figures.value.legal_entities_live?.value === 0 && companies.value.length === 0);
const shares = computed(() => sharesShown(figures.value));
/** Whoever may not see the amounts has the shares over the whole row. */
const hasAmounts = computed(() => amountsShown(figures.value, companies.value).length > 0);

/* What was asked of every duty, what presses first: each its own count of the server, and one duty can be in several. */
const DUTIES = [
    ['obligations_applicable', 'applies', 'chalk'],
    ['obligations_in_breach', 'inBreach', 'coral'],
    ['obligations_overdue', 'overdue', 'coral'],
    ['obligations_at_risk', 'atRisk', 'amber'],
    ['obligations_due_soon', 'dueSoon', 'sky'],
    ['obligations_compliant', 'compliant', 'teal'],
    ['obligations_compliance_unknown', 'complianceUnknown', 'graphite', true],
];
const nameOfDuty = (key, label) => (key === 'obligations_due_soon' ? isolateFigures(t('legal.tower.dueSoonWindow', { days: meta.value.due_soon_days ?? 30 })) : t(`legal.tower.${label}`));
const missing = computed(() => figuresMissing(figures.value, companies.value, { t, locale: locale.value }, DUTIES.map(([key, label]) => ({ key, name: nameOfDuty(key, label) }))));
const duties = computed(() => DUTIES.filter(([key]) => hasFigure(figures.value[key])).map(([key, label, hue, isUnsure]) => ({
    key, hue, isUnsure,
    name: nameOfDuty(key, label),
    metric: figures.value[key],
})));
/** How many there are: what stands beside the share. */
const held = computed(() => [
    figures.value.obligations_on_record && { key: 'on_record', label: t('legal.tower.onRecord'), metric: figures.value.obligations_on_record, kind: 'count' },
].filter(Boolean));
const attention = computed(() => (answer.value.attention?.rows ?? []));
const pressing = computed(() => [
    { title: t('legal.tower.late'), hue: 'coral', rows: attention.value.filter((row) => row.pressing === 'late') },
    { title: t('legal.tower.soon'), hue: 'amber', rows: attention.value.filter((row) => row.pressing !== 'late') },
].filter(({ rows }) => rows.length > 0));

/* A year of every company's books is behind these, so they are kept until something they rest on changes. */
const workedOut = computed(() => {
    const at = figures.value.tax_recorded?.meta?.worked_out_at;

    return at ? isolateFigures(t('legal.tower.workedOutAt', { when: formatDateTime(at, locale.value) })) : null;
});

/** Something of the reader's own, and something in hand among the companies, one that nobody could tell of included. */
const isAsked = computed(() => (answer.value.today?.items ?? []).length > 0);
const isWorked = computed(() => ['tasks_open', 'cases_open', 'licences_to_renew', 'regulatory_changes'].some((key) => {
    const { value, meta: of = {} } = figures.value[key] ?? {};

    return figures.value.tasks_open && (value > 0 || (of?.rows ?? of?.cases ?? of?.changes ?? []).length > 0);
}));
/** What the companies owe is asked of them all; a table of it stands only where one of them owes something. */
const owes = computed(() => duties.value.length > 0 && companies.value.length > 0);
const isOwing = computed(() => owes.value && !companies.value.every(owesNothing));
const isNone = computed(() => Boolean((answer.value.today && !isAsked.value) || (figures.value.tasks_open && !isWorked.value) || answer.value.attention?.none || (owes.value && !isOwing.value)));
/** One line of what there is none of and one of what nobody measured stand beside each other. */
const isBrief = computed(() => missing.value.length === 1 && Boolean(answer.value.attention?.none) && !(answer.value.today && !isAsked.value) && !(figures.value.tasks_open && !isWorked.value) && !(owes.value && !isOwing.value));
const notes = computed(() => [
    meta.value.coverage_note,
    meta.value.score_note,
    said(figures.value.compliance_score?.meta?.method?.how_this_was_measured, locale.value),
    meta.value.legal_cost_note,
]);

const router = useRouter();
const auth = useAuthStore();
const opens = useOpenable();
/** Where the first legal entity is recorded, for whoever may do that. */
const records = computed(() => (auth.can('legal.manage_entities') ? opens('/legal/onboarding') : null));
</script>

<template>
  <LegalPage :title="t('legal.title')" :subtitle="t('legal.subtitle')" :follows="['place']">
    <ResourceState :resource="tower" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="bay" :reach="72" :rows="[430, 236]" @retry="again" /></template>
      <div class="tower">
        <template v-if="nobody">
          <ConfirmedFindings :findings="answer.confirmed_critical" named />
          <StateBlock
            state="empty"
            :title="t('legal.tower.emptyTitle')"
            :body="t(viewed ? 'legal.view.nothing' : 'legal.tower.emptyBody')"
            :retryable="false"
          >
            <UiButton v-if="!viewed && records" variant="primary" icon="plus" @click="router.push(records)">{{ t('legal.entities.add') }}</UiButton>
          </StateBlock>
        </template>
        <template v-else>
          <ScoreLead :score="figures.compliance_score" :scope="answer.scope" :as-of="answer.as_of" :facts="held" :stands="duties" :all="figures.obligations_on_record">
            <!-- Beside the share: one of ninety-eight says nothing about the breach it left out. -->
            <template v-if="answer.confirmed_critical?.count > 0" #beside><ConfirmedFindings :findings="answer.confirmed_critical" named /></template>
            <!-- What is past its day stands beside the breach, and what comes under both: each is as tall as what it says. -->
            <template v-if="pressing.length > 0" #others><Waits v-bind="pressing[0]" /></template>
          </ScoreLead>
          <TileGrid v-if="pressing.length > 1"><Waits v-bind="pressing[1]" :wide="12" /></TileGrid>
          <p v-if="answer.scope?.of_the_whole_company" class="note">{{ inLocale(answer.scope, 'of_the_whole_company', locale) }}</p>

          <TileGrid v-if="isAsked || isWorked">
            <NeedsYou v-if="isAsked" :today="answer.today" />
            <Tile v-if="isWorked" :title="t('legal.tower.workInHand')" :wide="isAsked ? 5 : 12"><WorkRows :figures="figures" /></Tile>
          </TileGrid>
          <PageSection v-if="isOwing" :title="t('legal.tower.whatIsOwed')" framed><CompaniesOwing :companies="companies" :figures="figures" /></PageSection>

          <TileGrid>
            <Tile v-if="shares.length > 0" :title="t('legal.tower.readiness')" :wide="hasAmounts ? 6 : 12"><ShareRow v-for="share in shares" :key="share.key" :share="share" :metric="figures[share.key]" :companies="companies" /></Tile>
            <Tile v-if="hasAmounts" :title="t('legal.tower.amounts')" :wide="shares.length > 0 ? 6 : 12"><AmountRows :figures="figures" :companies="companies" :view="view" /><template v-if="workedOut" #foot><p class="note">{{ workedOut }}</p></template></Tile>
            <!-- What there is none of is said once and in one place, under what there is. -->
            <Tile v-if="isNone" :title="t('legal.tower.noneTitle')" :wide="isBrief ? 6 : 12">
              <dl class="absent">
                <div v-if="answer.today && !isAsked"><dt>{{ t('legal.tower.yours') }}</dt><dd>{{ t('legal.tower.yoursNone') }}</dd></div>
                <div v-if="(figures.tasks_open && !isWorked) || answer.attention?.none">
                  <dt>{{ t('legal.tower.workInHand') }}</dt>
                  <dd v-if="figures.tasks_open && !isWorked"><WorkRows :figures="figures" /></dd>
                  <dd v-if="answer.attention?.none">{{ said(answer.attention.none, locale) }}</dd>
                </div>
                <div v-if="owes && !isOwing"><dt>{{ t('legal.tower.whatIsOwed') }}</dt><dd class="absent__owing"><CompaniesOwing :companies="companies" :figures="figures" /></dd></div>
              </dl>
            </Tile>
            <Tile v-if="missing.length > 0" :title="t('legal.tower.notMeasured')" :wide="isBrief ? 6 : 12">
              <dl class="absent">
                <div v-for="one in missing" :key="one.why">
                  <dt>{{ formatList(one.labels, locale) }}</dt>
                  <dd>{{ isolateFigures(one.why) }}</dd>
                </div>
              </dl>
            </Tile>
          </TileGrid>

          <PageSection v-if="answer.places" :title="t('legal.tower.scope')" framed>
            <PlacesInScope :places="answer.places" :uncovered="answer.scope.jurisdictions_without_a_pack" :coverage="answer.coverage_by_kind" />
          </PageSection>

          <ExplainNotes :notes="notes" />
        </template>
      </div>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.tower { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.note { margin: 0; padding-inline: var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.absent { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.absent dt { font-size: var(--type-2); color: var(--text); }
.absent__owing { --table-inset: 0px; }
.absent dd { margin: 0; max-width: 46rem; color: var(--text-3); }
</style>
