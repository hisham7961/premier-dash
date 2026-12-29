<script setup>
/* Who a company is, what waits to be changed about it, what it is registered for, where it works and the Odoo companies it is read from. */
import { computed, ref } from 'vue';
import CompaniesSection from './CompaniesSection.vue';
import Desk from '../Desk.vue';
import DotCount from '../../layout/DotCount.vue';
import FactSection from './FactSection.vue';
import Gripping from '../../layout/Gripping.vue';
import ParticularsSection from './ParticularsSection.vue';
import PlaceSection from './PlaceSection.vue';
import RegistrationSection from './RegistrationSection.vue';
import ReportLink from '../ReportLink.vue';
import Tile from '../../layout/Tile.vue';
import { factRow, nameOf } from '../../../lib/entityWords.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { facts, words, catalogue } = useEntityRecord();
const waiting = ref([]);
/** Where nothing waits, the address its letters go to. */
const seat = computed(() => {
    const kind = catalogue.factKinds.registered_address;
    const fact = kind && (facts.data.value?.data ?? []).find(({ fact_key: key, state, masked }) => key === 'registered_address' && state === 'in_force' && !masked);

    return fact ? factRow(fact, kind, words.value) : null;
});
const names = computed(() => [...new Set(waiting.value.map((one) => saidIn(one.operation_label, locale.value)))]);
</script>

<template>
  <Gripping form="step" :rows="[150, 150]">
    <template #lead="{ grips }"><ParticularsSection :grips="grips" /></template>
    <template v-if="waiting.length > 0 || seat" #beside="{ grips }">
      <Tile v-if="waiting.length > 0" rank="signal" :title="t('legal.approval.changes.title')" :wide="12" :grips="grips">
        <DotCount :count="waiting.length" :lines="1" />
        <p v-for="name in names" :key="name" class="waits">{{ name }}</p>
        <p class="waits__go"><a href="#waiting">{{ t('legal.approval.look') }}</a></p>
      </Tile>
      <Tile v-else-if="seat" hue="sky" :title="nameOf(catalogue.factKinds.registered_address, locale)" :wide="12" :grips="grips"><p class="seat"><bdi>{{ seat.name }}</bdi></p><p v-if="seat.about" class="seat__about">{{ seat.about }}</p></Tile>
    </template>
    <PlaceSection />
  </Gripping>
  <Desk>
    <RegistrationSection @waiting="waiting = $event" />
    <template #side>
      <CompaniesSection />
      <FactSection kind="registered_address" />
      <FactSection kind="employee_count" />
      <FactSection kind="has_none" :subtitle="t('legal.record.noneBody')" />
      <ReportLink report="legal_licences" of="company" />
    </template>
  </Desk>
</template>

<style scoped>
.waits { margin: var(--space-3) 0 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.seat { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.seat__about { margin: var(--space-2) 0 0; font-size: var(--type-1); }
.waits__go { margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); }
.waits__go a { color: inherit; }
</style>
