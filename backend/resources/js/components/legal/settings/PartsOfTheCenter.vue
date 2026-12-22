<script setup>
/*
 * Which parts of the center are on: for everybody, for a place, or for one company.
 *
 * The nearest decision holds. Turning a part off hides its page and stops what it does by itself,
 * and what was recorded in it is kept, so turning it on again brings everything back.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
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

const rows = computed(() => store.parts.filter((part) => part.may_be_turned_off).map((part) => ({
    key: part.key,
    part,
    name: named(part),
    about: exceptions(part).map((one) => t(one.on ? 'legal.switches.onFor' : 'legal.switches.offFor', { name: asWritten(named(one)) })),
    state: t(part.on ? 'legal.switches.on' : 'legal.switches.off'),
    tone: part.on ? 'positive' : 'neutral',
})));
const always = computed(() => store.parts.filter((part) => !part.may_be_turned_off).map(named));

const changing = ref(null);

function change(part) {
    entities.ensure();
    places.ensure();
    changing.value = part;
}

const choices = (codes, prefix) => codes.map((value) => ({ value, label: t(`${prefix}.${value}`) }));
const fields = computed(() => [
    { key: 'on', type: 'choice', label: t('legal.switches.whether'), required: true, options: choices(['on', 'off', 'left'], 'legal.switches.choose') },
    { key: 'where', type: 'choice', label: t('legal.switches.where'), required: true, start: 'everywhere', options: choices(['everywhere', 'place', 'company'], 'legal.switches.for') },
    { key: 'jurisdiction_id', type: 'choice', label: t('legal.switches.place'), required: true, when: ({ where }) => where === 'place', options: places.places.map((place) => ({ value: place.id, label: named(place) })) },
    { key: 'legal_entity_id', type: 'choice', label: t('legal.switches.company'), required: true, when: ({ where }) => where === 'company', options: entities.rows.map((entity) => ({ value: entity.id, label: named(entity) })) },
]);
const send = ({ on, where: _, ...about }) => store.decide(changing.value.key, { ...about, on: { on: true, off: false, left: null }[on] });
</script>

<template>
  <PageSection id="parts" :title="t('legal.switches.title')" :subtitle="t('legal.switches.intro')">
    <ResourceState :resource="store.resource" :rows="6">
      <RowList :rows="rows">
        <template #acts="{ row }"><UiButton size="sm" variant="ghost" :aria-label="t('legal.switches.changeOf', { part: row.name })" @click="change(row.part)">{{ t('legal.switches.change') }}</UiButton></template>
      </RowList>
      <p class="always">{{ t('legal.switches.always') }}</p>
      <ul class="names"><li v-for="name in always" :key="name">{{ name }}</li></ul>
    </ResourceState>
    <ActForm
      v-if="changing"
      open
      :title="named(changing)"
      :body="t('legal.switches.changeBody')"
      :action="t('app.save')"
      :said="t('app.saved')"
      :fields="fields"
      :send="send"
      @close="changing = null"
    />
  </PageSection>
</template>

<style scoped>
.always { margin: 16px 0 4px; font-size: 13.5px; font-weight: 600; line-height: 1.7; }
.names { margin: 0; padding-inline-start: 1.2em; font-size: 14px; line-height: 1.8; color: var(--text-muted); }
@media (min-width: 900px) { .names { columns: 2; column-gap: 32px; } .names li { break-inside: avoid; } }
</style>
