<script setup>
/*
 * The record a finding is about, opened on its own page.
 *
 * Every record page answers for the companies chosen at the top. The books being read here may be
 * another company's, and the record would then be looked for in the wrong ones and not found, so
 * following the link chooses its company first.
 */
import { computed } from 'vue';
import { recordPage } from '../../../lib/legalAudit.js';
import { useFilterStore } from '../../../stores/filters.js';

const props = defineProps({
    reference: { type: String, required: true },
    /** `{ type, id }`, or null where there is nothing this reader can open. */
    link: { type: Object, default: null },
    companyId: { type: Number, required: true },
});

const filters = useFilterStore();
const page = computed(() => recordPage(props.link));

function choose() {
    if (!filters.companies.includes(props.companyId)) filters.setCompanies([props.companyId]);
}
</script>

<template>
  <router-link v-if="page" :to="page" class="record mono" @click="choose"><bdi>{{ reference }}</bdi></router-link>
  <bdi v-else class="mono">{{ reference }}</bdi>
</template>

<style scoped>
.record { color: var(--brand-ink); }
.mono { font-size: 13px; }
</style>
