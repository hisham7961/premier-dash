<script setup>
/*
 * Why a figure or a whole report cannot be there yet, one reason a line, each with the page where it
 * is settled where this reader can open that page.
 */
import { computed } from 'vue';
import { isolateFigures } from '../figureText.js';
import { said, settledOn } from '../../lib/consolidation.js';
import { useAuthStore } from '../../stores/auth.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `[{ code, en, ar }]` */
    reasons: { type: Array, required: true },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const { group, may } = useGroup();

const opens = (page) => (['entries', 'matches'].includes(page) ? may.value.see_figures : true) && (page === 'matches' || group.value.holds_all);

function pageOf(reason) {
    // The end of a company's financial year is on the legal record, which has its own key.
    if (reason.code === 'year_end_not_known') {
        return auth.can('legal.view') ? { to: { name: 'legal.entities' }, label: t('consolidation.toEntities') } : null;
    }

    const { page, list } = settledOn(reason) ?? {};

    return page && opens(page)
        ? { to: { path: `/finance/consolidation/${group.value.id}/${page}`, query: list ? { state: list } : {} }, label: t(`consolidation.tabs.${page}`) }
        : null;
}

/** Two companies can lack the same thing, and it is said once. */
const rows = computed(() => [...new Map(props.reasons.map((reason) => [reason.en, reason])).values()]
    .map((reason, key) => ({ key, words: said(reason, locale.value), page: pageOf(reason) })));
</script>

<template>
  <ul class="reasons">
    <li v-for="row in rows" :key="row.key">
      {{ isolateFigures(row.words) }}
      <router-link v-if="row.page" :to="row.page.to" class="reasons__page">{{ row.page.label }}</router-link>
    </li>
  </ul>
</template>

<style scoped>
.reasons {
    display: grid;
    gap: var(--space-2);
    max-width: 46rem;
    margin: 0;
    padding-inline-start: var(--space-4);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.reasons li::marker { color: var(--text-subtle); }
.reasons__page { margin-inline-start: var(--space-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; white-space: nowrap; }
</style>
