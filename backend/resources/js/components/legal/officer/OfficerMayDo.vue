<script setup>
/*
 * The one list of what the officer may do by itself and what always takes a person, as the server holds
 * it: the same list that refuses whatever is not on it.
 */
import { computed } from 'vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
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
  <Sheet>
    <SheetPart :title="t('legal.officer.may.alone')" :note="t('legal.officer.may.aloneBody')" :level="2" beside><RowList :rows="alone" bare /></SheetPart>
    <SheetPart :title="t('legal.officer.may.person')" :note="t('legal.officer.may.personBody')" :level="2" beside>
      <RowList :rows="person" bare />
      <p class="see"><router-link :to="{ name: 'legal.outside' }">{{ t('legal.officer.may.see') }}</router-link></p>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.see { margin: var(--space-3) 0 0; font-size: var(--type-1); }
.see a { color: var(--text-2); }
</style>
