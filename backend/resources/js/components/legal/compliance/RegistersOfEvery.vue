<script setup>
/*
 * One duty of the business over every company the reader may open: what each has on its registers
 * and what is asked of each, company by company and then as lists that name the company in each line.
 *
 * Whether the duty applies, what falls due and the parts beside the registers are worked out for one
 * company at a time, so they stay on the page of one and are named here as being there.
 */
import { computed } from 'vue';
import EachCompany from '../EachCompany.vue';
import ListNotes from '../ListNotes.vue';
import RegisterSection from './RegisterSection.vue';
import RequirementsOfEvery from './RequirementsOfEvery.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import StateBlock from '../../StateBlock.vue';
import { isTool, said } from '../../../lib/compliance.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What came of asking for this module's registers over every company. */
    answer: { type: Object, required: true },
    /** The page's list of what is asked. */
    asked: { type: Object, required: true },
    workspace: { type: String, required: true },
});

const { t, locale } = useI18n();

const registers = computed(() => {
    const { registers: declared, companies } = props.answer.meta;

    return declared.map((kind) => ({ kind, held: companies.reduce((all, { counts }) => all + (counts.on_file[kind.key] ?? 0), 0) }));
});
const used = computed(() => registers.value.filter(({ held }) => held > 0));
const unused = computed(() => registers.value.filter(({ held }) => held === 0).map(({ kind }) => said(kind, locale.value, 'plural')));

const each = computed(() => [
    { key: 'live', label: t('legal.compliance.entriesInUse') },
    { key: 'expired', label: t('legal.compliance.entriesExpired'), tone: 'danger' },
    { key: 'ended', label: t('legal.compliance.entriesEnded') },
]);
</script>

<template>
  <!-- A way to work keeps nothing of its own to list. -->
  <StateBlock v-if="isTool(answer.meta.module)" state="empty" :body="t('legal.frame.chooseOne')" />
  <template v-else>
    <EachCompany v-if="registers.length > 0" leads :meta="answer.meta" :address="asked.address" :figures="each" />
    <Sheet v-if="registers.length > 0" :title="t('legal.compliance.registers')">
      <RegisterSection v-for="{ kind, held } in used" :key="kind.key" :kind="kind" :held="held" :workspace="workspace" />
      <SheetPart v-if="unused.length > 0" :title="used.length > 0 ? t('legal.compliance.otherRegisters') : null">
        <p class="unused"><span v-for="name in unused" :key="name">{{ name }}</span></p>
      </SheetPart>
    </Sheet>
    <RequirementsOfEvery :leads="registers.length === 0" :asked="asked" :workspace="workspace" />
    <ListNotes :notes="[t('legal.compliance.oneByOne')]" />
  </template>
</template>

<style scoped>
.unused { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
</style>
