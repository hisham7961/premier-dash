<script setup>
/*
 * What the business does, one row for each activity: whether a licence allows it and whether it is
 * really carried on, what each country's rules say about it, and what it brings.
 *
 * The two are kept apart to the last line, because the difference is what a person has to act on.
 */
import DatedRecords from '../DatedRecords.vue';
import OpeningRows from '../OpeningRows.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { COVERAGE_TONES, STANDING_TONES } from '../../../lib/legalIndustries.js';

const props = defineProps({
    /** The answer's `activities`, `requirements` and `jurisdictions`. */
    scope: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
});
defineEmits(['record', 'confirm', 'end']);

const { t, tn, locale } = useI18n();

const placeOf = (id) => inLocale(props.scope.jurisdictions.find((place) => place.id === id), 'name', locale.value);

const rows = computed(() => props.scope.activities.map((one) => ({
    ...one,
    key: one.code ?? one.label,
    name: inLocale(one, 'label', locale.value),
    about: !one.code
        ? t('legal.industries.onLicenceOnly')
        : one.counts.yes > 0 ? tn('legal.industries.brings', one.counts.yes) : t('legal.industries.bringsNothing'),
    state: t(`legal.industries.standing.${one.standing}`),
    tone: STANDING_TONES[one.standing],
})));

const said = (one) => props.scope.requirements.filter((row) => one.requirement_ids.includes(row.obligation_id) && row.applicability !== 'no');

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
  <OpeningRows :rows="rows">
    <template #default="{ row }">
      <div class="parts">
        <section>
          <h4>{{ t('legal.industries.licences') }}</h4>
          <DatedRecords v-if="row.licensed.length > 0" :records="row.licensed.map(licence)" :may-write="mayWrite" @confirm="$emit('confirm', $event)" @end="$emit('end', $event)" />
          <p v-else class="none">{{ t('legal.industries.noLicences') }}</p>
        </section>
        <section>
          <h4>{{ t('legal.industries.practice') }}</h4>
          <DatedRecords v-if="row.actual.length > 0" :records="row.actual.map(practice)" :may-write="mayWrite" @confirm="$emit('confirm', $event)" @end="$emit('end', $event)" />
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
      </div>
      <p v-if="!row.code" class="none why">{{ t('legal.industries.notOnTheList') }}</p>
      <UiButton v-if="mayWrite && !row.code" size="sm" @click="$emit('record', { kind: 'licensed_activity', label: row.label })">{{ t('legal.industries.match') }}</UiButton>
      <UiButton v-else-if="mayWrite && (row.licensed.length === 0 || row.actual.length === 0)" size="sm" variant="ghost" @click="$emit('record', { code: row.code, kind: row.licensed.length === 0 ? 'licensed_activity' : 'actual_activity' })">
        {{ t(row.licensed.length === 0 ? 'legal.industries.recordLicence' : 'legal.industries.recordPractice') }}
      </UiButton>
    </template>
  </OpeningRows>
</template>

<style scoped>
.parts { container-type: inline-size; display: grid; gap: 14px 32px; margin-block-end: 8px; }
@media (min-width: 1000px) { .parts { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
h4 { margin: 0 0 2px; font-size: 13px; font-weight: 600; color: var(--text-muted); }
.none { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.why { margin-block-end: 8px; }
.lines { margin: 0; padding: 0; list-style: none; font-size: 13.5px; }
.lines li { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding-block: 5px; }
</style>
