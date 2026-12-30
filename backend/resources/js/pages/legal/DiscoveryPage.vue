<script setup>
/*
 * Which duties the approved rules put on the companies in view: how many apply as one bar of all answers, and under it the same
 * bar for each place. What nobody can say stands beside it with the companies to ask about. Each row opens the step below it.
 *
 * A place nobody has rules for and a company nobody has gone through have no counts. A nought there
 * would say that nothing is owed.
 */
import { computed } from 'vue';
import AnswerBar from '../../components/legal/duty/AnswerBar.vue';
import AnswerKey from '../../components/legal/duty/AnswerKey.vue';
import AnswerRows from '../../components/legal/duty/AnswerRows.vue';
import DiscoveryTabs from '../../components/legal/duty/DiscoveryTabs.vue';
import DutiesByActivity from '../../components/legal/duty/DutiesByActivity.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureText from '../../components/ui/FigureText.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import Tile from '../../components/layout/Tile.vue';
import { duties as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatNumber } from '../../lib/format.js';
import { counted } from '../../lib/legalDuty.js';
import { goneThrough, isGoneThrough } from '../../lib/whatApplies.js';

const { t, tn, locale } = useI18n();
const { view, viewed } = useLegalView(['place', 'activity']);
const found = useCompanyResource((signal) => api.whatApplies(view.value, signal), () => JSON.stringify(view.value));

const answer = computed(() => found.data.value?.data ?? {});
const counts = computed(() => answer.value.counts ?? {});

const count = (value) => formatNumber(value, { locale: locale.value });
const nameOf = (one) => inLocale(one, 'name', locale.value);

/** The places without a rule first: nothing is known of them, and no count says so. */
const places = computed(() => (answer.value.places ?? []).map((row) => ({
    ...row,
    key: row.place.id,
    name: nameOf(row.place),
    to: { name: 'legal.discovery', query: { jurisdiction_id: row.place.id } },
    hasRules: row.subjects_spoken_for > 0,
    isKnown: row.subjects_spoken_for > 0 || row.counts.in_all > 0,
})).sort((a, b) => a.hasRules - b.hasRules || b.counts.in_all - a.counts.in_all));

const companies = computed(() => (answer.value.companies ?? []).map((row) => ({
    ...row, key: row.company.id, name: nameOf(row.company), to: dutiesOf(row.company), isKnown: isGoneThrough(row.pass) || row.counts.in_all > 0,
})));
const known = computed(() => companies.value.filter(({ isKnown }) => isKnown));
/** When they were last gone through: said once where it is the same of all of them. */
const passes = computed(() => new Set(known.value.map(({ pass }) => goneThrough(pass, { t, locale: locale.value }))));
/** Where nobody has looked, by name: the sentence counts them, and each leads to where it is looked at. */
const unseen = computed(() => [
    { key: 'companies', says: answer.value.companies_never_gone_through > 0 && tn('legal.applies.neverGone', answer.value.companies_never_gone_through), of: companies.value.filter(({ pass }) => !isGoneThrough(pass)) },
    { key: 'places', says: answer.value.places_without_rules > 0 && tn('legal.applies.placesWithoutRules', answer.value.places_without_rules), of: places.value.filter(({ hasRules }) => !hasRules) },
].filter(({ says }) => says));
const undecided = computed(() => companies.value.filter(({ counts: { unknown: some } }) => some > 0).sort((a, b) => b.counts.unknown - a.counts.unknown));

const dutiesOf = (company, place = undefined) => ({ name: 'legal.discovery.duties', query: { entity: company.id, jurisdiction_id: place } });
const notes = computed(() => ['howCounted', 'howSeveral', 'howUnknown', 'howOften'].map((key) => t(`legal.applies.${key}`)));
</script>

<template>
  <LegalPage :title="t('legal.applies.title')" :subtitle="t('legal.applies.subtitle')" :follows="['place', 'activity']">
    <DiscoveryTabs />
    <ResourceState :resource="found" :rows="8">
      <StateBlock
        v-if="companies.length === 0"
        state="empty"
        :title="viewed ? null : t('legal.applies.noCompany')"
        :body="t(viewed ? 'legal.view.nothing' : 'legal.applies.noCompanyBody')"
        :retryable="false"
      />
      <template v-else>
        <Gripping form="step" :wide="8">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="t('legal.applies.counts.yes')" :wide="12" :grips="grips">
              <div class="told">
                <p class="count"><FigureText class="big" :metric="counted(counts.yes)" kind="count" /></p>
                <p class="says">{{ isolateFigures(tn('legal.applies.ofAll', counts.in_all)) }}</p>
              </div>
              <AnswerBar v-if="counts.in_all > 0" big :counts="counts" :most="counts.in_all" />
              <AnswerKey :counts="counts" />
              <section class="places">
                <h3>{{ t('legal.applies.byPlace') }}</h3>
                <AnswerRows :rows="places">
                  <template #under="{ row }">
                    <template v-for="(company, at) in row.companies" :key="company.id"><template v-if="at > 0">{{ locale === 'ar' ? '، ' : ', ' }}</template><router-link :to="dutiesOf(company, row.place.id)"><bdi>{{ nameOf(company) }}</bdi></router-link></template>
                  </template>
                  <template #unknown="{ row }"><StatusChip tone="warning" :label="row.is_switched_off ? t('legal.place.off.is') : `${t('legal.applies.rules')}: ${t('legal.tower.hasNoRules')}`" /></template>
                  <template #end="{ row }"><span v-if="row.hasRules" :title="t('legal.applies.rules')">{{ isolateFigures(t('legal.applies.spokenFor', { count: count(row.subjects_spoken_for), all: count(answer.subjects) })) }}</span></template>
                </AnswerRows>
              </section>
            </Tile>
          </template>
          <template #beside="{ grips }">
            <Tile :hue="counts.unknown > 0 ? 'amber' : null" :title="t('legal.applies.counts.unknown')" :wide="12" :grips="grips">
              <p class="count"><FigureText class="big" :metric="counted(counts.unknown)" kind="count" /></p>
              <ul v-if="undecided.length > 0" class="ask">
                <li v-for="row in undecided" :key="row.key"><router-link :to="{ name: 'legal.discovery.duties', query: { entity: row.company.id, answer: 'unknown' }, hash: '#duties' }"><bdi>{{ row.name }}</bdi></router-link><b class="num">{{ count(row.counts.unknown) }}</b></li>
              </ul>
            </Tile>
          </template>
          <Tile v-if="unseen.length > 0" :title="t('legal.applies.nothingKnown')" :wide="12">
            <div v-for="one in unseen" :key="one.key" class="unseen">
              <p>{{ isolateFigures(one.says) }}</p>
              <ul><li v-for="row in one.of" :key="row.key"><router-link :to="row.to"><bdi>{{ row.name }}</bdi></router-link></li></ul>
            </div>
          </Tile>
        </Gripping>

        <Sheet>
          <SheetPart :title="t('legal.applies.byCompany')" :note="passes.size === 1 ? isolateFigures(t('legal.applies.goneThroughOn', { when: [...passes][0] })) : null">
            <AnswerRows v-if="known.length > 0" :rows="known">
              <template #under="{ row }">
                <span v-if="row.places_without_rules > 0">{{ isolateFigures(tn('legal.applies.inPlacesWithoutRules', row.places_without_rules)) }}</span>
                <span v-if="passes.size > 1">{{ isolateFigures(goneThrough(row.pass, { t, locale })) }}</span>
              </template>
            </AnswerRows>
          </SheetPart>
          <DutiesByActivity :view="view" />
        </Sheet>

        <ExplainNotes :notes="notes" />
      </template>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.told { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-5); margin-block-end: var(--space-4); }
.count { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.places { margin-block-start: var(--space-5); }
h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.ask { display: grid; margin: 0; padding: 0; list-style: none; }
.ask { gap: var(--space-3); margin-block-start: var(--space-4); font-size: var(--type-2); line-height: var(--leading-head); }
.ask li { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-4); }
.ask a { font-weight: var(--weight-name); color: inherit; text-underline-offset: 4px; }
.ask b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.unseen + .unseen { margin-block-start: var(--space-4); }
.unseen p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.unseen ul { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.unseen a { font-weight: var(--weight-name); color: var(--text); text-underline-offset: 4px; }
</style>
