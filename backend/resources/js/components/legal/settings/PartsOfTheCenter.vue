<script setup>
/*
 * Which parts of the center are on: for everybody, for a place, or for one company.
 *
 * The nearest decision holds. Turning a part off hides its page and stops what it does by itself,
 * and what was recorded in it is kept, so turning it on again brings everything back. A tax register
 * that is off is read as before, and turning one off takes a reason and shows first what stays owed.
 * It is turned off or on once somebody else who may approve tax settings agrees, and waits below until then.
 */
import FirstFew from '../../../components/FirstFew.vue';
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import WaitingChanges from '../WaitingChanges.vue';
import WhatStaysOwed from './WhatStaysOwed.vue';
import { legalParts as api } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useLegalEntityStore } from '../../../stores/legalEntities.js';
import { useLegalPartStore } from '../../../stores/legalParts.js';
import { useLegalPlaceStore } from '../../../stores/legalPlaces.js';

const { t, locale } = useI18n();
const store = useLegalPartStore();
const entities = useLegalEntityStore();
const places = useLegalPlaceStore();
store.ensure();

const named = (one) => inLocale(one, 'name', locale.value);
const exceptions = ({ decided }) => [...(decided?.places ?? []), ...(decided?.entities ?? [])];
const because = (one) => one?.reason && t('legal.switches.whyRecorded', { reason: asWritten(one.reason) });

const rows = computed(() => store.parts.filter((part) => part.may_be_turned_off).map((part) => ({
    key: part.key,
    part,
    name: named(part),
    about: [
        because(part.decided?.everywhere_because),
        ...exceptions(part).map((one) => [t(one.on ? 'legal.switches.onFor' : 'legal.switches.offFor', { name: asWritten(named(one)) }), because(one)].filter(Boolean).join('. ')),
    ],
    state: t(part.on ? 'legal.switches.on' : 'legal.switches.off'),
    tone: part.on ? 'positive' : 'neutral',
// What is off, or off for somebody, is what a reader looks for here.
})).sort((a, b) => (a.part.on && a.about.filter(Boolean).length === 0) - (b.part.on && b.about.filter(Boolean).length === 0)));
const waiting = computed(() => store.parts.flatMap((part) => part.waiting ?? []));
const always = computed(() => store.parts.filter((part) => !part.may_be_turned_off).map(named));

const changing = ref(null);

function change(part) {
    entities.ensure();
    places.ensure();
    stays.clear();
    asked = null;
    changing.value = part;
}

/* ── What stays owed, before a register that keeps records is turned off ───────────────── */

let asked = null;
const stays = useResource((signal) => api.stays(changing.value.key, JSON.parse(asked), signal));

/** Whom the decision is about, once that is said: nobody named is everybody. */
const whom = ({ where, jurisdiction_id: place, legal_entity_id: entity }) => ({ everywhere: {}, place: place && { jurisdiction_id: place }, company: entity && { legal_entity_id: entity } }[where] || null);
const turnsOff = ({ on }) => on === 'off';
const keeps = computed(() => changing.value?.keeps_its_records === true);

function look(values) {
    const about = keeps.value && turnsOff(values) ? whom(values) : null;
    const question = about && JSON.stringify(about);
    if (question === asked) return;

    asked = question;
    stays.clear();
    if (question) stays.load();
}

/** Offered only where a registration is on record as ended, or where not everybody could be listed. */
const mayStop = computed(() => {
    const { may_stop_estimates: may, not_listed: more, entities: listed } = stays.data.value?.data ?? {};

    return may === true && (more > 0 || listed.some(({ books }) => books.some(({ estimates }) => estimates.some((row) => row.may_stop))));
});

const choices = (codes, prefix) => codes.map((value) => ({ value, label: t(`${prefix}.${value}`) }));
const fields = computed(() => [
    { key: 'on', type: 'choice', label: t('legal.switches.whether'), required: true, options: choices(['on', 'off', 'left'], 'legal.switches.choose') },
    { key: 'where', type: 'choice', label: t('legal.switches.where'), required: true, start: 'everywhere', options: choices(['everywhere', 'place', 'company'], 'legal.switches.for') },
    { key: 'jurisdiction_id', type: 'choice', label: t('legal.switches.place'), required: true, when: ({ where }) => where === 'place', options: places.places.map((place) => ({ value: place.id, label: named(place) })) },
    { key: 'legal_entity_id', type: 'choice', label: t('legal.switches.company'), required: true, when: ({ where }) => where === 'company', options: entities.rows.map((entity) => ({ value: entity.id, label: named(entity) })) },
    { key: 'reason', type: 'long', label: t('legal.switches.why'), hint: keeps.value ? t('legal.switches.whyHint') : null, required: keeps.value, when: turnsOff },
    { key: 'estimates', type: 'choice', label: t('legal.switches.stopEstimates'), start: 'keep', required: true, wide: true, when: (said) => turnsOff(said) && mayStop.value, options: choices(['keep', 'stop'], 'legal.switches.estimates') },
]);
const send = ({ on, where: _, estimates, ...about }) => store.decide(changing.value.key, {
    ...about, on: { on: true, off: false, left: null }[on], ...(estimates === 'stop' ? { stops_estimates: true } : {}),
});
</script>

<template>
  <PageSection id="parts" :title="t('legal.switches.title')" :subtitle="t('legal.switches.intro')">
    <ResourceState :resource="store.resource" :rows="6">
      <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="8">
      <RowList :rows="shown">
        <template #acts="{ row }"><UiButton size="sm" variant="ghost" :aria-label="t('legal.switches.changeOf', { part: row.name })" @click="change(row.part)">{{ t('legal.switches.change') }}</UiButton></template>
      </RowList>
      </FirstFew>
      <p class="always">{{ t('legal.switches.always') }}</p>
      <ul class="names"><li v-for="name in always" :key="name">{{ name }}</li></ul>
    </ResourceState>
    <ActForm
      v-if="changing"
      open
      :title="named(changing)"
      :body="[t('legal.switches.changeBody'), keeps && t('legal.switches.waitsFor')].filter(Boolean).join(' ')"
      :action="t('app.save')"
      :said="t('app.saved')"
      :fields="fields"
      :send="send"
      size="lg"
      @typed="look"
      @close="changing = null"
    >
      <template #after><ResourceState v-if="stays.state.value !== 'idle'" :resource="stays" :rows="3"><WhatStaysOwed :answer="stays.data.value.data" /></ResourceState></template>
    </ActForm>
  </PageSection>
  <WaitingChanges :changes="waiting" @changed="store.changed()" />
</template>

<style scoped>
.always { margin: var(--space-4) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); }
.names { margin: 0; padding-inline-start: 1.2em; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
@media (min-width: 900px) { .names { columns: 2; column-gap: var(--space-6); } .names li { break-inside: avoid; } }
</style>
