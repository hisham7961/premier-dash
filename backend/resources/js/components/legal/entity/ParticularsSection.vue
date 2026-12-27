<script setup>
/* Who a company is: its names, its form, where it is registered and under which numbers. */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FormOfCompany from './FormOfCompany.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { formatList } from '../../../lib/format.js';
import { particularRows } from '../../../lib/entityWords.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecordActs } from '../../../composables/useRecordActs.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const { company, may } = useEntityRecord();
const { dialog, blanksOf, fillIn, changeParticulars } = useRecordActs();

const blanks = computed(() => blanksOf(company.value));
/** Its country is said above, and the emirate or zone within it is asked for in the form. */
const unsaid = computed(() => blanks.value.filter(({ key }) => key !== 'jurisdiction_id').map(({ label }) => label));
const facts = computed(() => particularRows(company.value, { t, locale: locale.value }));
</script>

<template>
  <PageSection :title="t('legal.record.particulars.title')">
    <template v-if="may.write" #actions>
      <div class="who__acts">
        <UiButton v-if="blanks.length > 0" size="sm" :loading="dialog.opening.value === 'fill-in'" @click="fillIn(company)">{{ t('legal.record.particulars.fillIn') }}</UiButton>
        <UiButton size="sm" :loading="dialog.opening.value === 'particulars'" @click="changeParticulars(company)">{{ t('legal.record.change') }}</UiButton>
      </div>
    </template>
    <div class="who">
      <FactList :facts="facts" />
      <p v-if="unsaid.length > 0" class="who__blank">{{ t('legal.record.particulars.blank', { fields: formatList(unsaid, locale) }) }}</p>
      <!-- What the rules ask of its form is not among what an engagement opens. -->
      <FormOfCompany v-if="company.entity_form && !auth.isFromOutside" />
    </div>
  </PageSection>
</template>

<style scoped>
.who { padding: var(--space-2) var(--space-4) var(--space-3); background: var(--surface); border-radius: var(--radius-lg); }
.who__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.who__blank { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
