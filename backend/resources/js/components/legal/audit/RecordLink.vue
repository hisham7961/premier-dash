<script setup>
/*
 * The record a finding is about, opened on its own page.
 *
 * Every record page answers for the companies chosen at the top. The books being read here may be
 * another company's, and the record would then be looked for in the wrong ones and not found, so
 * following the link chooses its company first. The address names it for a window of its own.
 */
import { computed } from 'vue';
import { knownByNumber, recordPage } from '../../../lib/legalAudit.js';
import { useFilterStore } from '../../../stores/filters.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    reference: { type: String, required: true },
    /** What the record is: `invoice`, `account`… */
    kind: { type: String, required: true },
    /** `{ type, id }`, or null where there is nothing this reader can open. */
    link: { type: Object, default: null },
    companyId: { type: Number, required: true },
});

const filters = useFilterStore();
const opens = useOpenable();
const page = computed(() => {
    const address = opens(recordPage(props.link));

    // The pages of the center find the company of a record themselves.
    return address === null || address.startsWith('/legal/') ? address : `${address}?company=${props.companyId}`;
});
const mono = computed(() => knownByNumber(props));

function choose() {
    if (!filters.companies.includes(props.companyId)) filters.setCompanies([props.companyId]);
}
</script>

<template>
  <router-link v-if="page" :to="page" class="record" :class="{ mono }" @click="choose"><bdi>{{ reference }}</bdi></router-link>
  <bdi v-else :class="{ mono }">{{ reference }}</bdi>
</template>

<style scoped>
.record { color: var(--brand-ink); text-decoration-line: underline; }
.mono { font-size: var(--type-1); }
</style>
