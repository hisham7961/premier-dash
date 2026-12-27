<script setup>
/*
 * One study: how much can be compared, the places side by side, what to find out or do next about
 * each, what their rules leave unsaid, and how the question changed.
 *
 * Nothing on this page says which place is better. A place with nothing on file is named as that and
 * is neither.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import AlertBanner from '../../components/AlertBanner.vue';
import ComparisonTable from '../../components/legal/expansion/ComparisonTable.vue';
import FactList from '../../components/legal/FactList.vue';
import FindingForm from '../../components/legal/expansion/FindingForm.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NextSteps from '../../components/legal/expansion/NextSteps.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ResourceState from '../../components/ResourceState.vue';
import RulesOnFile from '../../components/legal/expansion/RulesOnFile.vue';
import StudyForm from '../../components/legal/expansion/StudyForm.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import WhatFollows from '../../components/legal/expansion/WhatFollows.vue';
import { expansion as api } from '../../api/endpoints.js';
import { figure, isolateFigures } from '../../components/figureText.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { decimalsOf, formatDecimal, formatPercent } from '../../lib/money.js';
import { answeredGroups, unanswered } from '../../lib/legalExpansion.js';
import { inLanguage, nameIn } from '../../lib/legalRisk.js';
import { isAvailable, isRange } from '../../lib/metric.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const id = useRecordId('study');

const record = useCompanyResource((signal) => api.one(id.value, signal), () => id.value);
/** A company opened next year is taxed by next year's rules. What people looked up keeps the day it was looked up on. */
const rulesOn = ref('');
const asked = () => `${id.value}/${rulesOn.value}`;
const matrix = useCompanyResource((signal) => api.comparison(id.value, rulesOn.value, signal), asked);
const advice = useCompanyResource((signal) => api.suggestions(id.value, rulesOn.value, signal), asked);

/** A year is typed one figure at a time, and 0002 is nobody's day. */
function readOn(day) {
    if (day === '' || day >= '1900') rulesOn.value = day;
}

const one = computed(() => record.data.value?.data ?? null);
/** What the company's own file leaves open. It comes with what follows for the places, which says so where neither came. */
const file = computed(() => advice.data.value?.data ?? null);
const words = (row, key) => inLanguage(locale.value, row?.[key], row?.[`${key}_ar`]);
const names = (list) => formatList(list.map(nameIn), locale.value);
const title = computed(() => words(one.value, 'title') ?? t('legal.expansion.study'));

/* ── What was asked, and how much of it can be answered ────────────────────────────────── */

const covered = computed(() => one.value.places.filter((place) => place.is_covered));
const uncovered = computed(() => one.value.places.filter((place) => !place.is_covered).map((place) => words(place, 'name')));

const lead = computed(() => {
    const [some, all] = [covered.value.length, one.value.places.length];
    if (some === 0) return t('legal.expansion.noneCovered');
    if (some === all) return t('legal.expansion.allCovered');

    return isolateFigures(t('legal.expansion.someCovered', { some: tn('legal.expansion.placeCount', some), all }));
});

const amount = (value) => formatDecimal(value, { decimals: decimalsOf(value, 0), locale: locale.value });
const facts = computed(() => {
    const { profile, named, reporting_currency: currency } = one.value;
    const band = profile.turnover_band;
    const needs = ['residence_needed', 'premises_needed', 'warehousing_needed'].filter((need) => profile[need]);

    return [
        { key: 'about', label: t('legal.expansion.about'), value: one.value.is_about_a_prospect ? t('legal.expansion.notFormed') : words(one.value, 'legal_entity') },
        { key: 'activities', label: t('legal.expansion.form.activities'), value: names(named.activities.map((one) => words(one, 'name'))), sentence: true },
        { key: 'share', label: t('legal.expansion.ownership'), value: t('legal.expansion.ownershipOf', { share: formatPercent(profile.intended_ownership_percent, { locale: locale.value, decimals: decimalsOf(profile.intended_ownership_percent, 0) }), nationalities: names(named.owner_nationalities.map((place) => words(place, 'name'))) }), sentence: true },
        { key: 'markets', label: t('legal.expansion.form.markets'), value: names(named.target_markets.map((place) => words(place, 'name'))), sentence: true },
        { key: 'size', label: t('legal.expansion.form.headcount'), value: profile.headcount === null ? null : formatNumber(profile.headcount, { locale: locale.value }) },
        { key: 'turnover', label: t('legal.expansion.turnover'), value: band ? t('metric.rangeSpan', { low: figure(amount(band.low), currency), high: figure(amount(band.high), currency) }) : null, sentence: true },
        { key: 'needs', label: t('legal.expansion.form.needs'), value: names(needs.map((need) => t(`legal.expansion.need.${need}`))), sentence: true },
    ];
});

/* ── The comparison ────────────────────────────────────────────────────────────────────── */

const comparison = computed(() => matrix.data.value?.data ?? null);
const compared = computed(() => comparison.value?.jurisdictions.filter(({ contributes }) => contributes) ?? []);
const something = computed(() => compared.value.length > 0 && answeredGroups(comparison.value.dimensions, compared.value).length > 0);

const notes = computed(() => {
    const missing = unanswered(comparison.value.dimensions, compared.value);
    const label = (row) => words(Object.values(row.cells)[0], 'label');
    const byPeople = missing.filter(({ group }) => group !== 'tax').map(label);
    const byRules = missing.filter(({ group }) => group === 'tax').map(label);
    const some = (test) => comparison.value.dimensions.some(({ cells }) => Object.values(cells).some(test));
    const converted = some((cell) => cell.native_figure && (isAvailable(cell.figure) || isRange(cell.figure)));

    return [
        some((cell) => cell.figure?.reason === 'not_permitted') && t('legal.expansion.costsWithheld'),
        converted && comparison.value.converted_with && t('legal.expansion.convertedWith', { company: nameIn(comparison.value.converted_with) }),
        byPeople.length > 0 && t('legal.expansion.notLookedUp', { subjects: formatList(byPeople, locale.value) }),
        byRules.length > 0 && t('legal.expansion.notInRules', { subjects: formatList(byRules, locale.value) }),
    ].filter(Boolean);
});

/* ── What can be done ──────────────────────────────────────────────────────────────────── */

const doing = ref(null);
/** What the form is opened on: an answer on file with its place, or a place alone. */
const writing = ref({});
const latest = computed(() => one.value?.versions.at(-1));
const isLatest = computed(() => latest.value?.is_this === true);
const mayAsk = computed(() => auth.can('legal.manage_entities'));
const mayRecord = computed(() => auth.can('legal.manage_jurisdictions'));
const seesCosts = computed(() => auth.can('legal.view_financial_exposure'));
/** An amount this reader cannot see is not theirs to write over. */
const writable = (row) => mayRecord.value && row.group !== 'tax' && (row.shape !== 'money' || seesCosts.value);

function write(what = {}) {
    writing.value = what;
    doing.value = 'record';
}
/** What was found changes the answers, and with them what follows from the answers. */
const readAgain = () => [matrix, advice].forEach((resource) => resource.load());
const revised = (study) => router.push({ name: 'legal.expansionStudy', params: { study: study.id } });

const changedIn = (version) => (version.changed.length === 0
    ? t('legal.expansion.firstWritten')
    : t('legal.expansion.changedIn', { what: formatList(version.changed.map((key) => t(`legal.expansion.changes.${key}`)), locale.value) }));
</script>

<template>
  <LegalPage :title="isolateFigures(title)">
    <template v-if="mayAsk && one && isLatest" #actions>
      <UiButton variant="secondary" @click="doing = 'change'">{{ t('legal.expansion.form.change') }}</UiButton>
    </template>
    <template v-if="one?.runnable && covered.length > 0" #choices>
      <UiField :label="t('legal.expansion.rulesOn')" for-id="study-rules-on">
        <UiInput id="study-rules-on" type="date" :model-value="rulesOn || (comparison?.rules_as_of ?? '')" @update:model-value="readOn" />
      </UiField>
    </template>

    <RecordState :resource="record" :title="t('legal.expansion.notHere')" :body="t('legal.expansion.notHereBody')">
      <AlertBanner v-if="!isLatest" tone="info" :title="isolateFigures(t('legal.expansion.olderVersion', { n: one.versions.find(({ is_this: here }) => here)?.version }))">
        <router-link :to="{ name: 'legal.expansionStudy', params: { study: latest.id } }">{{ t('legal.expansion.openLatest') }}</router-link>
      </AlertBanner>

      <LeadFigure :label="t('legal.expansion.coverage')" :statement="lead">
        <FactList :facts="facts" />
        <template #answer>
          <p v-if="uncovered.length > 0" class="quiet">{{ t('legal.expansion.nothingAbout', { places: names(uncovered) }) }}</p>
        </template>
      </LeadFigure>

      <PageSection v-if="one.runnable" :title="t('legal.expansion.comparison')">
        <template v-if="mayRecord && compared.length > 0" #actions>
          <UiButton variant="secondary" size="sm" @click="write()">{{ t('legal.expansion.record') }}</UiButton>
        </template>
        <ResourceState :resource="matrix" :rows="8">
          <ComparisonTable v-if="something" :comparison="comparison" :writable="writable" @correct="write" />
          <p v-else class="quiet">{{ t(compared.length === 0 ? 'legal.expansion.nothingToCompare' : 'legal.expansion.nothingLookedUp') }}</p>
          <template v-if="something">
            <ListNotes :notes="notes" />
            <p class="notice">{{ words(comparison, 'notice') }}</p>
          </template>
        </ResourceState>
      </PageSection>
      <ul v-else class="quiet">
        <li v-for="problem in one.details" :key="problem.code">{{ inLanguage(locale, problem.en, problem.ar) }}</li>
      </ul>

      <PageSection v-if="one.runnable" :title="t('legal.expansion.next.title')" :subtitle="words(advice.data.value?.meta, 'places_note')">
        <ResourceState :resource="advice" :rows="6">
          <WhatFollows
            :about="file.about_the_places"
            :company="one.legal_entity_id"
            :writable="mayRecord ? compared.map((place) => place.id) : []"
            @record="(place) => write({ place: compared.find((row) => row.id === place) })"
          />
        </ResourceState>
      </PageSection>

      <PageSection v-if="compared.length > 0" :title="t('legal.expansion.whatRulesSay')" :subtitle="isolateFigures(t('legal.expansion.whatRulesSayNote', { date: formatDate(comparison.rules_as_of, locale) }))">
        <RulesOnFile :places="compared" />
      </PageSection>

      <PageSection v-if="!one.is_about_a_prospect && file" :title="t('legal.expansion.fromTheFile')" :subtitle="t('legal.expansion.fromTheFileNote')">
        <NextSteps v-if="file.recommendations.length > 0" :remarks="file.recommendations" :company="one.legal_entity_id" />
        <p v-else class="quiet">{{ words(file, 'reason') }}</p>
        <router-link :to="{ name: 'legal.entities', query: { entity: one.legal_entity_id } }" class="file">{{ t('legal.expansion.openTheFile') }}</router-link>
      </PageSection>

      <PageSection :title="t('legal.expansion.versions')">
        <ol class="versions">
          <li v-for="version in [...one.versions].reverse()" :key="version.id">
            <p class="versions__what">
              <strong v-if="version.is_this">{{ isolateFigures(t('legal.expansion.version', { n: version.version })) }}</strong>
              <router-link v-else :to="{ name: 'legal.expansionStudy', params: { study: version.id } }">{{ isolateFigures(t('legal.expansion.version', { n: version.version })) }}</router-link>
              <span>{{ changedIn(version) }}</span>
            </p>
            <p class="versions__who"><bdi>{{ version.author }}</bdi> <bdi>{{ formatDate(version.recorded_at, locale) }}</bdi></p>
          </li>
        </ol>
      </PageSection>

      <StudyForm v-if="mayAsk" :open="doing === 'change'" :study="one" @close="doing = null" @done="revised" />
      <FindingForm
        v-if="mayRecord"
        :open="doing === 'record'"
        :places="compared"
        :currency="one.reporting_currency"
        :correcting="writing.cell ? writing : null"
        :place="writing.place?.id"
        :sees-costs="seesCosts"
        @close="doing = null"
        @done="readAgain"
      />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.quiet { margin: var(--space-2) 0 0; padding: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); list-style: none; }
.notice {
    margin: var(--space-3) 0 0;
    padding: var(--space-3) var(--space-4);
    max-width: 60rem;
    font-size: var(--type-1);
    line-height: var(--leading-read);
    color: var(--text);
    background: var(--surface);
    border-radius: var(--radius-md);
}
.file { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.versions { margin: 0; padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.versions li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-5); padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.versions li:last-child { border-block-end: 0; }
.versions p { margin: 0; }
.versions__what { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.versions__what a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.versions__who { display: flex; gap: var(--space-3); font-size: var(--type-0); line-height: var(--leading-read); color: var(--text-muted); }
</style>
