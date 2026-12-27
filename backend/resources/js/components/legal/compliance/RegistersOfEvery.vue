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
import PageSection from '../../PageSection.vue';
import RegisterSection from './RegisterSection.vue';
import RequirementsOfEvery from './RequirementsOfEvery.vue';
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
    <EachCompany v-if="registers.length > 0" :meta="answer.meta" :address="asked.address" :figures="each" />
    <RegisterSection v-for="{ kind, held } in used" :key="kind.key" :kind="kind" :held="held" :workspace="workspace" />
    <PageSection v-if="unused.length > 0" :title="t(used.length > 0 ? 'legal.compliance.otherRegisters' : 'legal.compliance.registers')">
      <ul class="unused"><li v-for="name in unused" :key="name">{{ name }}</li></ul>
    </PageSection>
    <RequirementsOfEvery :asked="asked" :workspace="workspace" />
    <ListNotes :notes="[t('legal.compliance.oneByOne')]" />
  </template>
</template>

<style scoped>
.unused { display: grid; gap: var(--space-1) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 640px) { .unused { grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); } }
</style>
