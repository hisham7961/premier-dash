<script setup>
/*
 * What the business does, one line for each activity: its first half is the licence, its second what is really carried on
 * (`ActivityLine`). What somebody has to see to stands first, and a row opens on the records behind both halves, on what each
 * country's rules say about it, and on what it brings.
 */
import DatedRecords from '../DatedRecords.vue';
import ActivityLine from './ActivityLine.vue';
import FoldedPart from '../FoldedPart.vue';
import ListNotes from '../ListNotes.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { computed } from 'vue';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';
import { useAuthStore } from '../../../stores/auth.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { COVERAGE_TONES, STANDING_TONES } from '../../../lib/legalIndustries.js';
import { legalNavigation } from '../../../lib/legalModules.js';

const props = defineProps({
    /** The answer's `activities`, `requirements` and `jurisdictions`. */
    scope: { type: Object, required: true },
    /** The subjects of law by their names, in both languages. */
    topics: { type: Object, default: () => ({}) },
    mayWrite: { type: Boolean, default: false },
});
defineEmits(['record', 'confirm', 'end']);

const { t, tn, locale } = useI18n();
const auth = useAuthStore();

const placeOf = (id) => inLocale(props.scope.jurisdictions.find((place) => place.id === id), 'name', locale.value);

/** What nobody has confirmed is read by no rule, and what has no licence may not be carried on: both before what is in order. */
const PRESSES = ['not_confirmed', 'no_licence_on_record', 'licensed_only'];
const placeIn = ({ standing }) => (PRESSES.includes(standing) ? PRESSES.indexOf(standing) : PRESSES.length);

const rows = computed(() => props.scope.activities.toSorted((a, b) => placeIn(a) - placeIn(b)).map((one) => ({
    ...one,
    key: one.code ?? one.label,
    name: inLocale(one, 'label', locale.value),
    about: !one.code
        ? t('legal.industries.onLicenceOnly')
        : one.counts.yes > 0 ? tn('legal.industries.brings', one.counts.yes) : t('legal.industries.bringsNothing'),
    state: t(`legal.industries.standing.${one.standing}`),
    tone: STANDING_TONES[one.standing],
})));

/** That no rule brings one anything is no news on its line: it is said once under the list, and heard on each. */
const bringsNothing = (row) => row.about === t('legal.industries.bringsNothing');
const usual = computed(() => (rows.value.some(bringsNothing) ? [t(rows.value.every(bringsNothing) ? 'legal.frame.everyRow' : 'legal.frame.mostRows', { state: t('legal.industries.bringsNothing') })] : []));

const said = (one) => props.scope.requirements.filter((row) => one.requirement_ids.includes(row.obligation_id) && row.applicability !== 'no');

/** Where an approved rule speaks on a subject, and where none does yet. It never says that one applies. */
function spokenOn(topic) {
    const [held, open] = [true, false].map((has) => props.scope.jurisdictions
        .filter((place) => place.topics_in_force.includes(topic) === has)
        .map((place) => inLocale(place, 'name', locale.value)));

    return [
        held.length > 0 && t('legal.industries.topicHeld', { places: formatList(held, locale.value) }),
        open.length > 0 && t('legal.industries.topicOpen', { places: formatList(open, locale.value) }),
    ].filter(Boolean).join(' ');
}

const opens = useOpenable();
const opened = computed(() => legalNavigation(opens, '').flatMap(({ pages }) => pages));
const pagesOf = (row) => opened.value.filter(({ key }) => (row.pages ?? []).includes(key));

const licence = (fact) => ({
    ...fact,
    says: [
        fact.value.label ? t('legal.industries.licensedAs', { name: asWritten(fact.value.label) }) : t('legal.industries.standing.licensed_only'),
        fact.value.authority ? t('legal.industries.issuedBy', { name: asWritten(fact.value.authority) }) : null,
    ].filter(Boolean).join('. '),
    note: fact.source_note,
});
const practice = (fact) => ({ ...fact, says: t('legal.industries.carriedOn'), note: fact.source_note });
</script>

<template>
  <div class="does">
    <p class="does__heads" aria-hidden="true"><span>{{ t('legal.industries.licences') }}</span><span>{{ t('legal.industries.practice') }}</span></p>
    <ul>
      <li v-for="row in rows" :key="row.key">
        <details>
          <summary>
            <span class="does__name"><b><bdi>{{ row.name }}</bdi></b><span :class="{ 'sr-only': bringsNothing(row) }">{{ isolateFigures(row.about) }}</span></span>
            <ActivityLine :licensed="row.licensed" :actual="row.actual" />
            <StatusChip v-if="row.tone === 'warning'" class="does__state" :tone="row.tone" :label="row.state" />
            <span v-else class="does__state">{{ row.state }}</span>
          </summary>
          <div class="within">
      <div class="parts">
        <section>
          <h4>{{ t('legal.industries.licences') }}</h4>
          <DatedRecords v-if="row.licensed.length > 0" :records="row.licensed.map(licence)" :may-write="mayWrite" @confirm="$emit('confirm', { ...$event, of: row.name })" @end="$emit('end', { ...$event, of: row.name })" />
          <p v-else class="none">{{ t('legal.industries.noLicences') }}</p>
        </section>
        <section>
          <h4>{{ t('legal.industries.practice') }}</h4>
          <DatedRecords v-if="row.actual.length > 0" :records="row.actual.map(practice)" :may-write="mayWrite" @confirm="$emit('confirm', { ...$event, of: row.name })" @end="$emit('end', { ...$event, of: row.name })" />
          <p v-else class="none">{{ t('legal.industries.noPractice') }}</p>
        </section>
        <section v-if="row.code">
          <h4>{{ t('legal.industries.whereRules') }}</h4>
          <ul class="lines">
            <li v-for="place in row.coverage" :key="place.jurisdiction_id">
              <span>{{ placeOf(place.jurisdiction_id) }}</span>
              <StatusChip :tone="COVERAGE_TONES[place.reason]" :label="t(`legal.industries.reason.${place.reason}`)" />
            </li>
          </ul>
        </section>
        <section v-if="said(row).length > 0">
          <h4>{{ t('legal.industries.requirementsOf') }}</h4>
          <ul class="lines">
            <li v-for="requirement in said(row)" :key="requirement.obligation_id">
              <bdi>{{ inLocale(requirement, 'title', locale) }}</bdi>
              <span class="none">{{ inLocale(requirement.jurisdiction, 'name', locale) }}</span>
            </li>
          </ul>
        </section>
        <FoldedPart v-if="row.topics?.length > 0" class="wide" :label="t('legal.industries.topics')">
          <p class="none">{{ t('legal.industries.topicsNote') }}</p>
          <ul class="lines topics">
            <li v-for="topic in row.topics" :key="topic">
              {{ inLocale({ name: topics[topic]?.en, name_ar: topics[topic]?.ar }, 'name', locale) }}
              <span class="none">{{ spokenOn(topic) }}</span>
            </li>
          </ul>
          <p v-if="!auth.isFromOutside && scope.jurisdictions.length > 0" class="links">
            <span class="none">{{ t('legal.industries.researchedAt') }}</span>
            <router-link v-for="place in scope.jurisdictions" :key="place.id" :to="{ name: 'legal.jurisdiction', params: { place: place.id } }"><bdi>{{ inLocale(place, 'name', locale) }}</bdi></router-link>
          </p>
        </FoldedPart>
        <section v-if="pagesOf(row).length > 0">
          <h4>{{ t('legal.industries.pages') }}</h4>
          <p class="links"><router-link v-for="page in pagesOf(row)" :key="page.key" :to="page.to">{{ t(`legal.modules.${page.key}`) }}</router-link></p>
        </section>
      </div>
      <p v-if="!row.code" class="none why">{{ t('legal.industries.notOnTheList') }}</p>
      <UiButton v-if="mayWrite && !row.code" size="sm" @click="$emit('record', { kind: 'licensed_activity', label: row.label })">{{ t('legal.industries.match') }}</UiButton>
      <UiButton v-else-if="mayWrite && (row.licensed.length === 0 || row.actual.length === 0)" size="sm" variant="ghost" @click="$emit('record', { code: row.code, kind: row.licensed.length === 0 ? 'licensed_activity' : 'actual_activity' })">
        {{ t(row.licensed.length === 0 ? 'legal.industries.recordLicence' : 'legal.industries.recordPractice') }}
      </UiButton>
          </div>
        </details>
      </li>
    </ul>
    <ListNotes v-if="usual.length > 0" :notes="usual" />
  </div>
</template>

<style scoped>
.does { container-type: inline-size; }
ul { margin: 0; padding: 0; list-style: none; }
.does__heads, summary { display: grid; grid-template-columns: 20px minmax(0, 14rem) minmax(0, 1fr) minmax(0, 11rem); align-items: center; column-gap: var(--space-3); }
.does__heads { margin: 0 0 var(--space-1); padding-inline: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.does__heads { grid-template-columns: 20px minmax(0, 14rem) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 11rem); }
.does__heads span:first-child { grid-column: 3; }
summary { min-block-size: 48px; padding: var(--space-1) var(--space-2); border-radius: var(--corner-small); cursor: pointer; }
summary:hover { background: var(--fill-b); }
.does__name b { display: block; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.does__name span { display: block; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.does__state { justify-self: end; font-size: var(--type-1); text-align: end; color: var(--text-2); }
.within { padding: var(--space-3) calc(var(--space-2) + 20px + var(--space-3)) var(--space-5); }
.parts { display: grid; gap: var(--space-4) var(--space-6); margin-block-end: var(--space-3); }
@container (min-width: 700px) {
    .parts { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .wide { grid-column: 1 / -1; }
}
h4 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.why { margin-block-end: var(--space-2); }
.lines { font-size: var(--type-1); }
.lines li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); padding-block: var(--space-1); }
.topics li { display: block; line-height: var(--leading-body); }
.topics .none { display: block; }
.links { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0 0; font-size: var(--type-1); }
.links a { font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
@container (max-width: 560px) {
    .does__heads { grid-template-columns: 20px minmax(0, 1fr) minmax(0, 1fr); }
    .does__heads span:first-child { grid-column: 2; }
    summary { grid-template-columns: 20px minmax(0, 1fr) auto; row-gap: var(--space-2); padding-block: var(--space-3); }
    .does__state { grid-area: 1 / 3; }
    summary > :deep(.halves) { grid-area: 2 / 2 / auto / span 2; }
    .within { padding-inline: var(--space-2); }
}
</style>
