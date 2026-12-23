<script setup>
/* Who a company is: its names, its form, where it is registered and under which numbers. */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FormOfCompany from './FormOfCompany.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { placeName } from '../../../lib/legalPlaces.js';
import { saidIn } from '../../../lib/bilingual.js';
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
const facts = computed(() => {
    const it = company.value;
    const line = (key, value, more = {}) => ({ key, label: t(`legal.record.particulars.${key}`), value, ...more });

    return [
        line('name', it.name),
        line('name_ar', it.name_ar),
        line('short_name', it.short_name),
        line('jurisdiction_id', it.jurisdiction ? placeName(it.jurisdiction, locale.value) : countryName(it.country_code, locale.value),
            it.kind === 'planned' ? { label: t('legal.entities.plannedIn') } : {}),
        line('entity_form', it.entity_form),
        line('registration_number', it.registration_number),
        // Withheld is not the same as nobody having recorded one.
        it.tax_number_withheld_because
            ? line('tax_identification_number', saidIn(it.tax_number_withheld_because, locale.value), { sentence: true })
            : line('tax_identification_number', it.tax_identification_number),
        line('formation_date', it.formation_date ? formatDate(it.formation_date, locale.value) : null),
        line('dissolution_date', it.dissolution_date ? formatDate(it.dissolution_date, locale.value) : null),
        line('functional_currency', it.functional_currency),
        // Where a company is registered does not say where it is taxed as a resident.
        line('tax_residency_country', it.tax_residency_country ? countryName(it.tax_residency_country, locale.value) : null),
    ];
});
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
.who { padding: 8px 16px 12px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.who__acts { display: flex; flex-wrap: wrap; gap: 8px; }
.who__blank { margin: 8px 0 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
