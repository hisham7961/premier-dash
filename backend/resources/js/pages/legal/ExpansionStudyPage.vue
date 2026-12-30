<script setup>
/*
 * One study: what each place answers in one look, what to find out first and what was asked, then the reasons subject by subject, all
 * there is to find out about each place, what their rules leave unsaid, and how the question changed.
 *
 * Nothing on this page says which place is better. A place with nothing on file is named as that and
 * is neither.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import BarField from '../../components/frame/BarField.vue';
import ComparisonTable from '../../components/legal/expansion/ComparisonTable.vue';
import FactList from '../../components/legal/FactList.vue';
import FindingForm from '../../components/legal/expansion/FindingForm.vue';
import FirstToFind from '../../components/legal/expansion/FirstToFind.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NextSteps from '../../components/legal/expansion/NextSteps.vue';
import PlacesBoard from '../../components/legal/expansion/PlacesBoard.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ResourceState from '../../components/ResourceState.vue';
import RulesOnFile from '../../components/legal/expansion/RulesOnFile.vue';
import StudyForm from '../../components/legal/expansion/StudyForm.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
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

/** The first place that leaves something open. What it asks for first is what the page asks for. */
const first = computed(() => (one.value?.runnable ? file.value?.about_the_places.places.find(({ remarks }) => remarks.length > 0) ?? null : null));
const recordsFor = (place) => mayRecord.value && compared.value.some(({ id: held }) => held === place);
const placeOf = (id) => compared.value.find((row) => row.id === id);

/** The two parts further down that the first window leads to. */
const table = ref(null);
const follows = ref(null);
const toAll = () => { follows.value?.$el.scrollIntoView({ block: 'start' }); follows.value?.$el.querySelector('button, a, summary')?.focus({ preventScroll: true }); };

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
  <LegalPage :title="isolateFigures(title)" :purpose="t('legal.expansion.subtitle')">
    <template v-if="one && !isLatest" #way>
      <span class="older">{{ isolateFigures(t('legal.expansion.olderVersion', { n: one.versions.find(({ is_this: here }) => here)?.version })) }}
        <router-link :to="{ name: 'legal.expansionStudy', params: { study: latest.id } }">{{ t('legal.expansion.openLatest') }}</router-link></span>
    </template>
    <template v-if="mayAsk && one && isLatest" #actions>
      <UiButton size="sm" @click="doing = 'change'">{{ t('legal.expansion.form.change') }}</UiButton>
    </template>
    <template v-if="one?.runnable && covered.length > 0" #choices>
      <BarField :label="t('legal.expansion.rulesOn')" for-id="study-rules-on">
        <UiInput id="study-rules-on" type="date" :model-value="rulesOn || (comparison?.rules_as_of ?? '')" @update:model-value="readOn" />
      </BarField>
    </template>

    <RecordState :resource="record" :title="t('legal.expansion.notHere')" :body="t('legal.expansion.notHereBody')">
      <Gripping :form="first ? 'step' : 'plain'" :wide="8" stacked :rows="[230, 200]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('legal.expansion.coverage')" :wide="12" :grips="grips">
            <div class="lead">
              <p class="lead__says">{{ lead }}</p>
              <p v-if="uncovered.length > 0" class="quiet">{{ t('legal.expansion.nothingAbout', { places: names(uncovered) }) }}</p>
              <ul v-if="!one.runnable" class="quiet">
                <li v-for="problem in one.details" :key="problem.code">{{ inLanguage(locale, problem.en, problem.ar) }}</li>
              </ul>
              <ResourceState v-else :resource="matrix" :rows="8">
                <PlacesBoard v-if="something" :comparison="comparison" :writable="writable" @open="({ subject, place }) => table.show(subject, place)" @record="write" />
                <template v-else>
                  <p class="quiet">{{ t(compared.length === 0 ? 'legal.expansion.nothingToCompare' : 'legal.expansion.nothingLookedUp') }}</p>
                  <UiButton v-if="mayRecord && compared.length > 0" class="begin" :variant="first && recordsFor(first.id) ? 'secondary' : 'primary'" @click="write()">{{ t('legal.expansion.record') }}</UiButton>
                </template>
              </ResourceState>
            </div>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <FirstToFind v-if="first" :place="first" :may-record="recordsFor(first.id)" :grips="grips" @all="toAll" @record="write({ place: placeOf(first.id) })" />
          <Tile v-else hue="sky" :title="t('legal.expansion.asked')" :wide="12"><FactList :facts="facts" /></Tile>
        </template>
        <Tile v-if="first" hue="sky" :title="t('legal.expansion.asked')" :wide="12"><FactList :facts="facts" /></Tile>
      </Gripping>

      <TileGrid>
        <Tile v-if="one.runnable && something" :title="t('legal.expansion.comparison')" :wide="12">
          <template v-if="mayRecord" #acts>
            <UiButton size="sm" @click="write()">{{ t('legal.expansion.record') }}</UiButton>
          </template>
          <ComparisonTable ref="table" :comparison="comparison" :writable="writable" @correct="write" />
          <ListNotes :notes="notes" />
          <p class="notice">{{ words(comparison, 'notice') }}</p>
        </Tile>

        <Tile v-if="one.runnable" ref="follows" :title="t('legal.expansion.next.title')" :wide="12">
          <p class="quiet">{{ words(advice.data.value?.meta, 'places_note') }}</p>
          <ResourceState :resource="advice" :rows="6">
            <WhatFollows
              :about="file.about_the_places"
              :company="one.legal_entity_id"
              :writable="mayRecord ? compared.map((place) => place.id) : []"
              @record="(place) => write({ place: placeOf(place) })"
            />
          </ResourceState>
        </Tile>

        <Tile v-if="!one.is_about_a_prospect && file" :title="t('legal.expansion.fromTheFile')" :wide="12">
          <p class="quiet">{{ t('legal.expansion.fromTheFileNote') }}</p>
          <NextSteps v-if="file.recommendations.length > 0" :remarks="file.recommendations" :company="one.legal_entity_id" />
          <p v-else class="quiet">{{ words(file, 'reason') }}</p>
          <router-link :to="{ name: 'legal.entities', query: { entity: one.legal_entity_id } }" class="file">{{ t('legal.expansion.openTheFile') }}</router-link>
        </Tile>

        <Tile v-if="compared.length > 0" :title="t('legal.expansion.whatRulesSay')" :wide="12">
          <p class="quiet">{{ isolateFigures(t('legal.expansion.whatRulesSayNote', { date: formatDate(comparison.rules_as_of, locale) })) }}</p>
          <RulesOnFile :places="compared" />
        </Tile>

        <Tile :title="t('legal.expansion.versions')" :wide="12">
          <ol class="versions">
            <li v-for="version in [...one.versions].reverse()" :key="version.id" :class="{ 'is-this': version.is_this }" :dir="locale === 'ar' ? 'rtl' : 'ltr'">
              <strong v-if="version.is_this">{{ isolateFigures(t('legal.expansion.version', { n: version.version })) }}</strong>
              <router-link v-else :to="{ name: 'legal.expansionStudy', params: { study: version.id } }">{{ isolateFigures(t('legal.expansion.version', { n: version.version })) }}</router-link>
              <p>{{ changedIn(version) }}</p>
              <p class="versions__who"><bdi>{{ version.author }}</bdi> <bdi>{{ formatDate(version.recorded_at, locale) }}</bdi></p>
            </li>
          </ol>
        </Tile>
      </TileGrid>

      <StudyForm v-if="mayAsk" :open="doing === 'change'" :study="one" @close="doing = null" @done="revised" />
      <FindingForm
        v-if="mayRecord"
        :open="doing === 'record'"
        :places="compared"
        :currency="one.reporting_currency"
        :correcting="writing.cell ? writing : null"
        :place="writing.place?.id"
        :subject="writing.subject"
        :study="nameIn(title)"
        :sees-costs="seesCosts"
        @close="doing = null"
        @done="readAgain"
      />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.older { font-size: var(--type-1); color: var(--text-2); }
.older a, .file, .versions a { font-weight: var(--weight-name); color: var(--text); text-underline-offset: 3px; }
.lead { display: grid; gap: var(--space-3); justify-items: start; align-content: start; }
.lead > * { min-width: 0; width: 100%; }
.lead > .begin { width: auto; }
.lead__says { margin: 0; max-width: 34rem; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.quiet { margin: 0; padding: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); list-style: none; }
.notice { margin: var(--space-3) 0 0; max-width: 60rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.file { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); }
/* The versions hang on a thread, the one that is read whole and those before it as rings. */
.versions { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.versions li { position: relative; padding-inline-start: var(--space-5); padding-block-end: var(--space-4); }
.versions li::before { content: ''; position: absolute; inset-block-start: var(--space-1); inset-inline-start: 0; width: var(--space-3); height: var(--space-3); border: 2px solid var(--graphite-hue); border-radius: var(--corner-pill); }
.versions li.is-this::before { background: var(--sky-hue); border-color: var(--sky-hue); }
@media (max-width: 899px) { .versions li:not(:last-child)::after { content: ''; position: absolute; inset-block: var(--space-5) 0; inset-inline-start: 5px; border-inline-start: 2px solid var(--border); } }
.versions p { margin: 0; }
/* Where there is room the thread lies flat and runs as time does, from left to right, in both languages: the last version at its right end. */
@media (min-width: 900px) {
    .versions { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--space-4) 0; direction: rtl; }
    .versions li { padding-block: var(--space-6) 0; padding-inline: 0 var(--space-5); }
    .versions li::before { inset-block-start: 0; }
    .versions li:is([dir='rtl']:not(:last-child), [dir='ltr']:not(:first-child))::after { content: ''; inset-block: 5px auto; inset-inline: var(--space-5) var(--space-1); position: absolute; border-block-start: 2px solid var(--border); }
}
</style>
