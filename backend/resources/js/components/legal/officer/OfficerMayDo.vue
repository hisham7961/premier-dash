<script setup>
/*
 * The one list of what the officer may do by itself and what always takes a person, as the server holds
 * it: the same list that refuses whatever is not on it. Folded under its two names where it works or did, with what holds for each said under
 * the name; open where it never worked here, for then the list is what somebody reads before they give it leave.
 */
import { computed } from 'vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import FoldedPart from '../FoldedPart.vue';
import RowList from '../RowList.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isAlone } from '../../../lib/legalOfficer.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    operations: { type: Array, required: true },
    /** What it has leave for here, or null where it has none at all. */
    allowed: { type: Array, default: null },
    /** It never worked here: the lists are the page. */
    opens: { type: Boolean, default: false },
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
  <Sheet v-if="opens">
    <SheetPart :title="t('legal.officer.may.alone')" :note="t('legal.officer.may.aloneBody')" :level="2" beside><div class="may"><RowList :rows="alone" bare /></div></SheetPart>
    <SheetPart :title="t('legal.officer.may.person')" :note="t('legal.officer.may.personBody')" :level="2" beside>
      <div class="may"><RowList :rows="person" bare /></div>
      <p class="see"><router-link :to="{ name: 'legal.outside' }">{{ t('legal.officer.may.see') }}</router-link></p>
    </SheetPart>
  </Sheet>
  <div v-else class="folded">
    <FoldedPart :label="t('legal.officer.may.alone')" :says="t('legal.officer.may.aloneBody')">
      <div class="may"><RowList :rows="alone" bare /></div>
    </FoldedPart>
    <FoldedPart :label="t('legal.officer.may.person')" :says="t('legal.officer.may.personBody')">
      <div class="may"><RowList :rows="person" bare /></div>
      <p class="see"><router-link :to="{ name: 'legal.outside' }">{{ t('legal.officer.may.see') }}</router-link></p>
    </FoldedPart>
  </div>
</template>

<style scoped>
/* Two beside each other where the sheet has the room: a list to look something up in, not one to read down. */
@media (min-width: 1240px) { .may > :deep(.rows) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: var(--space-7); } }
.folded { display: grid; gap: var(--space-2); }
.see { margin: var(--space-3) 0 0; font-size: var(--type-1); }
.see a { color: var(--text-2); }
</style>
