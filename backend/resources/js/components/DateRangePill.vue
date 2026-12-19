<script setup>
/* The date-range pill with a calendar glyph, placed opposite the hero metric. */
import { computed } from 'vue';
import { useFilterStore, activeConnectionName } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';

defineProps({ onDark: { type: Boolean, default: false } });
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
    <button type="button" class="pill" :class="{ 'pill--dark': onDark }" @click="$emit('open')">
        <span aria-hidden="true" class="pill__glyph">&#128197;</span>
        <span>{{ label }}</span>
        <template v-if="connection">
            <span aria-hidden="true" class="pill__rule" />
            <span class="pill__connection">
                <span class="sr-only">{{ t('filters.connection') }}: </span>
                <bdi>{{ connection }}</bdi>
            </span>
        </template>
        <span aria-hidden="true" class="pill__caret">&#9662;</span>
    </button>
</template>

<style scoped>
.pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 14px;
    border-radius: 999px;
    border: 1px solid var(--border-strong);
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    min-height: 36px;
}
.pill--dark {
    background: var(--surface-on-brand);
    border-color: var(--border-on-brand);
    color: var(--text-on-brand);
}
.pill:hover {
    border-color: var(--brand-500);
}
.pill--dark:hover {
    background: var(--surface-on-brand-hover);
    border-color: var(--border-on-brand-hover);
}
.pill__glyph { font-size: 14px; }
.pill__caret { font-size: 10px; opacity: 0.8; }
/* A hairline, not a middle dot: the account is a second fact about the scope rather than a
   continuation of the period. */
.pill__rule {
    inline-size: 1px;
    block-size: 14px;
    background: var(--border-strong);
}
.pill--dark .pill__rule { background: var(--border-on-brand); }
.pill__connection {
    font-weight: 600;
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
.pill--dark .pill__connection { color: var(--text-on-brand); opacity: 0.82; }
</style>
