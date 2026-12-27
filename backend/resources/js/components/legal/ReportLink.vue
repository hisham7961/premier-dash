<script setup>
/*
 * The way from a register to its own report, which the report centre keeps, saves as a file and
 * delivers regularly.
 *
 * The report centre reads the companies chosen for the whole dashboard, and this centre keeps a
 * choice of its own. Whoever is read here comes into view there first, so that the report is about
 * them. A company with no Odoo company behind it is in every such report, and nothing has to move.
 */
import { computed } from 'vue';
import { useAuthStore } from '../../stores/auth.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    /** What the report centre calls it, such as `legal_cases`. */
    report: { type: String, required: true },
    /** Whose register it stands under: `company`, the one being read, or `every` one the reader may open. */
    of: { type: String, default: null },
});

const { t } = useI18n();
const auth = useAuthStore();
const filters = useFilterStore();
// The rules are nobody's own, so on their page there is no company to ask about.
const read = props.of === null ? null : useEntityBooks();
const opens = useOpenable();

/** A company that is only planned has nothing in any register, and the report would be about the others. */
const isPlanned = computed(() => props.of === 'company' && read.entity.value?.kind === 'planned');
const address = computed(() => (isPlanned.value ? null : opens({ name: 'reports', query: { report: props.report } })));

function bringIntoView() {
    if (props.of === 'every') filters.setCompanies(auth.companies.map(({ id }) => id));
    if (props.of === 'company') filters.bringIntoView(read.books.value.map(({ id }) => id));
}
</script>

<template>
  <p v-if="address" class="report">
    <router-link :to="address" @click="bringIntoView">{{ t('legal.frame.report.open', { name: t(`legal.frame.report.${report}`) }) }}</router-link>
    <span v-if="auth.can('reports.export')">{{ t('legal.frame.report.there') }}</span>
  </p>
</template>

<style scoped>
.report {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-1) var(--space-3);
    margin: var(--space-2) var(--space-1) 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.report a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.report span { font-size: var(--type-1); color: var(--text-muted); }
</style>
