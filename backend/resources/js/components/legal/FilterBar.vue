<script setup>
/*
 * The filters of one list: the ones used every day in a row, and the rest behind a disclosure that
 * says how many of them are set, so that a list narrowed out of sight never looks like all of it.
 */
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** How many of the filters in the disclosure narrow the list now. */
    hidden: { type: Number, default: 0 },
});

const { t, locale } = useI18n();
</script>

<template>
  <div class="filters">
    <div class="filters__row"><slot /></div>
    <details v-if="$slots.more" class="filters__more" :open="hidden > 0">
      <summary>
        {{ t('legal.frame.moreFilters') }}
        <span v-if="hidden > 0" class="filters__set num">{{ formatNumber(hidden, { locale }) }}</span>
      </summary>
      <div class="filters__row filters__row--more"><slot name="more" /></div>
    </details>
  </div>
</template>

<style scoped>
.filters { display: grid; gap: var(--space-2); }
.filters__row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr));
    gap: var(--space-3);
}
/* What is typed wants more room than what is chosen. */
.filters__row > :first-child:not(:has(select)) { grid-column: span 2; }
/* One alone is no wider for that. */
.filters__row > :only-child { max-width: 420px; }
.filters__row--more { padding-block: var(--space-1) var(--space-2); }
.filters__row--more > :first-child { grid-column: auto; }
.filters__more { font-size: var(--type-1); }
.filters__more summary {
    width: fit-content;
    padding-block: var(--space-2);
    font-weight: 500;
    color: var(--text-muted);
    cursor: pointer;
}
.filters__more summary:hover { color: var(--text); }
.filters__set {
    display: inline-block;
    min-width: 20px;
    margin-inline-start: var(--space-1);
    padding: 0 var(--space-2);
    font-size: var(--type-0);
    text-align: center;
    color: var(--brand-ink);
    background: var(--brand-50);
    border-radius: var(--corner-pill);
}
/* On a phone the choices stand two by two, so that the list they narrow begins in the first screenful.
   What is typed keeps the width, and so does whatever is no single choice. */
@media (max-width: 480px) {
    .filters__row { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: end; }
    .filters__row > :deep(*) { grid-column: 1 / -1; }
    .filters__row > :deep(.field:has(select)) { grid-column: auto; }
}
@media (max-width: 340px) {
    .filters__row { grid-template-columns: minmax(0, 1fr); }
}
</style>
