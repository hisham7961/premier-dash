<script setup>
/*
 * The one list of what the officer may do by itself and what always takes a person, as the server holds
 * it: the same list that refuses whatever is not on it.
 */
import { computed } from 'vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isAlone } from '../../../lib/legalOfficer.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    operations: { type: Array, required: true },
    /** What it has leave for here, or null where it has none at all. */
    allowed: { type: Array, default: null },
});

const { t, locale } = useI18n();

const line = (operation, state = null) => ({
    key: operation.key,
    name: inLocale(operation, 'label', locale.value),
    about: [inLocale(operation, 'about', locale.value)],
    state,
    tone: 'neutral',
});
const alone = computed(() => props.operations.filter(isAlone)
    .map((one) => line(one, props.allowed !== null && !props.allowed.includes(one.key) ? t('legal.officer.may.notHere') : null)));
const person = computed(() => props.operations.filter((one) => !isAlone(one))
    .map((one) => line(one, one.never_done_here ? t('legal.officer.may.never') : null)));
</script>

<template>
  <PageSection :title="t('legal.officer.may.alone')" :subtitle="t('legal.officer.may.aloneBody')">
    <RowList :rows="alone" />
  </PageSection>
  <PageSection :title="t('legal.officer.may.person')" :subtitle="t('legal.officer.may.personBody')">
    <template #actions><router-link :to="{ name: 'legal.outside' }" class="see">{{ t('legal.officer.may.see') }}</router-link></template>
    <RowList :rows="person" />
  </PageSection>
</template>

<style scoped>
.see { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
