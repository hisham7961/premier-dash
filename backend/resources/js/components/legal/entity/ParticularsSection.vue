<script setup>
/* Who a company is: its names, its form, where it is registered and under which numbers. */
import { computed } from 'vue';
import FactGrid from '../FactGrid.vue';
import FormOfCompany from './FormOfCompany.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatList } from '../../../lib/format.js';
import { particularRows } from '../../../lib/entityWords.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecordActs } from '../../../composables/useRecordActs.js';

defineProps({
    grips: { type: Object, default: undefined },
    /** It leads the record of a company. Where a page is led by something else it is a piece among others. */
    rank: { type: String, default: 'lead' },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const { company, may } = useEntityRecord();
const { dialog, blanksOf, fillIn, changeParticulars } = useRecordActs();

const blanks = computed(() => blanksOf(company.value));
/** Its country is said above, and the emirate or zone within it is asked for in the form. */
const unsaid = computed(() => blanks.value.filter(({ key }) => key !== 'jurisdiction_id').map(({ label }) => label));
const facts = computed(() => particularRows(company.value, { t, locale: locale.value }));
/** The number it is registered under tells it from any other of its name. */
const number = computed(() => facts.value.find(({ key, value }) => key === 'registration_number' && value) ?? null);
</script>

<template>
  <Tile :title="t('legal.record.particulars.title')" :rank="rank" :wide="12" :grips="grips">
    <template v-if="may.write" #acts>
      <UiButton v-if="blanks.length > 0" size="sm" :loading="dialog.opening.value === 'fill-in'" @click="fillIn(company)">{{ t('legal.record.particulars.fillIn') }}</UiButton>
      <UiButton size="sm" :loading="dialog.opening.value === 'particulars'" @click="changeParticulars(company)">{{ t('legal.record.change') }}</UiButton>
    </template>
    <div v-if="number" class="who__number"><p>{{ number.label }}</p><p class="big"><bdi>{{ number.value }}</bdi></p></div>
    <FactGrid class="who" :facts="facts.filter((fact) => fact !== number)" />
    <p v-if="unsaid.length > 0" class="who__blank">{{ t('legal.record.particulars.blank', { fields: formatList(unsaid, locale) }) }}</p>
    <!-- What the rules ask of its form is not among what an engagement opens. -->
    <template v-if="company.entity_form && !auth.isFromOutside" #foot><FormOfCompany /></template>
  </Tile>
</template>

<style scoped>
.who__number { margin-block-end: var(--space-6); }
.who__number p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.who__number .big { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); overflow-wrap: anywhere; }
.who__blank { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
