<script setup>
/* Who a company is, the Odoo companies its figures are read from, where it works and what it is registered for. */
import CompaniesSection from './CompaniesSection.vue';
import FactSection from './FactSection.vue';
import ParticularsSection from './ParticularsSection.vue';
import PlaceSection from './PlaceSection.vue';
import RegistrationSection from './RegistrationSection.vue';
import ReportLink from '../ReportLink.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
</script>

<template>
  <ParticularsSection />
  <FactSection kind="registered_address" />
  <CompaniesSection />
  <RegistrationSection />
  <ReportLink report="legal_licences" of="company" />
  <PlaceSection />
  <FactSection kind="has_none" :subtitle="t('legal.record.noneBody')" />
  <FactSection kind="employee_count" />
</template>
