<script setup>
/* The date-range pill with a calendar glyph, placed opposite the hero metric. */
import { computed } from 'vue';
import { useFilterStore, activeConnectionName } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';
import UiIcon from './UiIcon.vue';

defineEmits(['open']);

const filters = useFilterStore();
const auth = useAuthStore();
const { t, locale } = useI18n();

const label = computed(() => {
    if (filters.range !== 'custom') return t(`range.${filters.range}`);
    if (!filters.start || !filters.end) return t('range.custom');
    return `${formatDate(filters.start, locale.value)} – ${formatDate(filters.end, locale.value)}`;
});

/*
 * Whose figures these are — V3 §7's "display company and source connection labels wherever
 * ambiguity is possible", on the one control that is on every analytics page.
 *
 * Only for a reader who holds companies in more than one connected Odoo account, and only
 * where the current selection sits inside one of them. With a single account the name would be
 * the same word on every page, and across two it would have to pick one, so in both of those
 * cases nothing is said rather than something being guessed.
 */
const connection = computed(() => activeConnectionName(auth.companies, filters.companies));
</script>

<template>
    <button type="button" class="pill" @click="$emit('open')">
        <UiIcon name="calendar" :size="16" />
        <span>{{ label }}</span>
        <template v-if="connection">
            <span aria-hidden="true" class="pill__rule" />
            <span class="pill__connection">
                <span class="sr-only">{{ t('filters.connection') }}: </span>
                <bdi>{{ connection }}</bdi>
            </span>
        </template>
        <UiIcon class="pill__caret" name="down" :size="14" />
    </button>
</template>

<style scoped>
.pill {
    display: inline-flex;
    flex: none; /* The days are short and are said whole; a long name beside them gives way. */
    align-items: center;
    gap: var(--space-2);
    padding: 0 var(--space-4);
    border-radius: var(--corner-pill);
    border: 0;
    background: var(--tile);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    cursor: pointer;
    min-height: 48px;
    white-space: nowrap;
    transition: background-color var(--time-quick) var(--spring);
}
.pill:hover {
    background: var(--up);
}
.pill__caret { color: var(--text-3); }
@media (max-width: 899px) { .pill { min-height: 44px; gap: var(--space-1); padding-inline: var(--space-3); } .pill > :first-child { display: none; } }
/* A hairline, not a middle dot: the account is a second fact about the scope rather than a
   continuation of the period. */
.pill__rule {
    inline-size: 1px;
    block-size: 14px;
    background: var(--border-strong);
}
.pill__connection {
    font-weight: var(--weight-word);
    color: var(--text-muted);
    /* A name in either script keeps its own direction inside a pill set in the other. */
    unicode-bidi: isolate;
    /* An account name can be long; the period is the pill's first duty, so the name is what
       gives way on a narrow viewport. */
    max-inline-size: 11ch;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>
